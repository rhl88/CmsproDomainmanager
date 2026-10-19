# CmsPro 子域名管理 — 用户自助 deSEC 受限 API Token 设计方案

> 版本：1.0.0 | 日期：2026-10-19 | 应用：cmspro.domainmanager（当前版本 1.3.0）

## 一、背景与目标

自助子域名平台中，用户除在站内管理解析外，常需用 DDNS 客户端（NAS、路由器、脚本）直接更新自己子域名的记录。若把平台的管理员级 DNS 凭据交给用户，用户即可篡改任意子域名，存在越权风险。

deSEC 原生支持 **Token Scoping Policies（令牌作用域策略）**：可为每个 API Token 配置 `domain` / `subname` / `type` / `perm_write`，把 Token 的写入能力限制在指定子域名上。本方案据此为每个已开通子域名自动签发一个**仅能写自己 subname** 的受限 Token，实现权限最小化。

**目标**：用户拿到 Token 后，只能管理自己的子域名解析（如 `b.a.com`），无法读写他人的子域名（如 `c.a.com`）。

## 二、技术依据（deSEC 官方机制）

依据官方文档 <https://desec.readthedocs.io/en/latest/auth/tokens.html>：

1. **创建令牌**：`POST https://desec.io/api/v1/auth/tokens/`，体 `{"name": "..."}`，返回 `201` 及 `{id, token, ...}`。密钥**仅在创建时返回一次**。
2. **默认策略强约束**：令牌默认对整个账户具备 DNS 写权限。要限制范围，**必须先创建默认策略**（`{"domain": null, "subname": null, "type": null}`，`perm_write` 默认 `false`），之后才能创建更具体的策略。未匹配到具体策略的 RRset 会落到默认策略。
3. **具体策略**：`POST https://desec.io/api/v1/auth/tokens/{id}/policies/rrsets/`，体 `{"domain": "a.com", "subname": "b", "type": null, "perm_write": true}`。策略匹配为「最长前缀」。策略管理接口要求调用方令牌具备 `perm_manage_tokens`。
4. **`perm_manage_tokens` 警告**：受限令牌若同时拥有 `perm_manage_tokens`，可自行解除限制。因此**新签发的受限令牌必须不带该权限**。
5. **删除令牌**：`DELETE https://desec.io/api/v1/auth/tokens/{id}/`，返回 `204`（即使未找到也返回 204，天然幂等）。
6. **不可恢复**：令牌密钥不可找回，重置即「删旧建新」。

**由此得出的硬约束**：平台设置页中的 `desec_token`（`app_cmspro_domainmanager_desec_token`）必须是一个**带 `perm_manage_tokens` 权限**的令牌，否则签发接口返回 `403 Forbidden`。这是 deSEC 侧限制，无法绕过，需在设置页与文档中明确提示。

## 三、现状与差距

| 项 | 现状 | 差距 |
|---|---|---|
| 权限模型 | 仅全局 `desec_token`，后台代所有用户调用 | 缺少 per-子域名受限 Token |
| 数据模型 | `subdomains` 表无 Token 相关字段 | 缺少 Token 存储 |
| deSEC 同步模型 | `syncSubdomainToProvider()` 已是「主 zone + subname」；但 `syncDnsRecordsToProvider()` 在子域名无 `dns_provider_domain_id` 时会走 `syncSubdomainToProviderWithNs()`（DNSPod 专用的「子域名独立 zone + NS 委派」） | deSEC 子域名会被误建为独立 zone，与 Token 策略模型（domain=主域名）不匹配，需修正 |

## 四、设计方案

### 4.1 数据模型

新增表 `app_cmspro_domainmanager_api_tokens`，**一个子域名一行**（`subdomain_id` 唯一）：

| 字段 | 类型 | 说明 |
|---|---|---|
| id | bigIncrements | 主键 |
| subdomain_id | unsignedBigInteger，unique | 关联子域名 |
| user_id | unsignedBigInteger，index | 冗余用户ID，便于按用户查询 |
| provider | string(32) | 服务商，当前固定 `desec` |
| domain | string(255) | 主域名，如 `a.com` |
| subname | string(255) | deSEC subname，如 `b`（apex 存空串） |
| token_id | string(64) | deSEC 令牌 UUID，仅用于吊销 |
| token_name | string(178) | 便于在 deSEC 后台识别 |
| token_secret | text | `Crypt` 可逆加密后的密钥 |
| status | unsignedTinyInteger | 1=有效 0=已吊销 |
| last_issued_at | timestamp，null | 最近签发时间 |
| create_time / update_time | timestamp，null | 创建/更新时间 |

索引：`subdomain_id`（唯一）、`user_id`、`status`。

### 4.2 Provider 层扩展（`DesecProvider`）

新增 public 方法（复用现有私有 `request()`）：

- `createToken(string $name): array` — `POST auth/tokens/`，返回 `['id' => ..., 'token' => ...]`。创建体**不包含** `perm_manage_tokens`（默认 false），也不开启 `perm_create_domain` / `perm_delete_domain`。
- `createTokenPolicy(string $tokenId, ?string $domain, ?string $subname, ?string $type, bool $permWrite): void` — `POST auth/tokens/{id}/policies/rrsets/`。
- `deleteToken(string $tokenId): bool` — `DELETE auth/tokens/{id}/`，`204` 视为成功（幂等）。
- `hasTokenManagePermission(): bool` — `GET auth/tokens/` 返回 `200` 即视为具备权限，供设置页校验与签发前预检。

**签发顺序（强约束）**：建令牌 → 建默认策略（deny-by-default）→ 建具体策略。任一步失败即 best-effort 删除已建令牌并抛异常，确保**绝不遗留「未受限」令牌**。

**同步模型修正**：`syncDnsRecordsToProvider()` 中，当 `provider = desec` 时：
- 不调用 `syncSubdomainToProviderWithNs()`；
- 域名一律取主域名 `$domain->domain`，记录名取子域名前缀（subname），不因 `dns_provider_domain_id` 而改用 `full_domain`。

### 4.3 服务层

新增 `Services/SubdomainTokenService.php`，职责单一：

| 方法 | 职责 |
|---|---|
| `supports(Subdomain $subdomain): bool` | 判断该子域名是否支持签发（`provider = desec`） |
| `issue(Subdomain $subdomain): array` | 校验 provider=desec → 吊销旧令牌 → 建令牌 → 建默认策略 → 建具体策略 → 加密入库（按 `subdomain_id` upsert）；返回 `['token' => 明文密钥, 'name' => 令牌名称]` |
| `revoke(Subdomain $subdomain): bool` | 幂等删除 deSEC 令牌 + 本地 `status=0`；无本地记录则静默返回 `true` |
| `get(Subdomain $subdomain): array` | 读取本地记录（含解密后的密钥）；返回 `['status','token_id','token_name','secret','last_issued_at','created_at']`，解密失败时 `secret` 为 `null` 并记日志 |

「重新生成」即再次调用 `issue()`（内部先吊销旧令牌，同一行更新）。令牌命名：`cmspro-{subdomain_id}-{full_domain}`，超长截断至 178 字符（deSEC 令牌名长度上限）。并发重复签发由 DB 事务 + `subdomain_id` 唯一约束兜底。

### 4.4 集成点

- **签发**：`DomainManagerService::approveSubdomain()` 成功开通后，若 `provider = desec` 则调用 `issue()`；`try/catch` 记日志，**不阻断子域名开通**（签发失败时用户端提供重试入口）。
- **吊销**：子域名状态离开「已开通」的所有流转点统一调用 `revoke()`：
  `suspendExpiredSubdomains()`、`recycleSubdomain()`、`recycleExpiredSubdomains()`、`suspendDnsProviderDomain()`、`recycleSubdomainWithDns()`、`deleteDnsProviderDomain()`
  以及后台子域名的禁用操作。`revoke()` 幂等，保证不遗漏、不报错。
- **恢复**：子域名重新启用（回到「已开通」）时需重新签发令牌，并提示用户更新 DDNS 配置。

### 4.5 用户端 UI

`provider = desec` 的子域名详情页新增「API Token」区块：

- 密钥：默认掩码，提供「显示 / 复制」。
- 元信息：域名（`b.a.com`）、签发时间、状态。
- 操作：「重新生成」（二次确认，明确提示旧令牌立即失效、需更新 DDNS 配置）。
- 使用说明：deSEC DDNS 更新地址 `https://update.dedyn.io/`，给出 curl 示例，并链接官方文档；提示该令牌仅能修改本子域名解析。

非 deSEC 子域名不渲染该区块。

### 4.6 后台 UI

后台子域名详情页展示令牌状态、`token_id`、签发时间，并提供运维级「重新签发」「吊销」按钮。

### 4.7 边界与错误处理

- `desec_token` 缺少 `perm_manage_tokens`：用 `hasTokenManagePermission()` 预检，设置页与用户端给出明确提示文案（而非直接 403 报错）。
- 密钥解密失败（如 APP_KEY 变更）：捕获并提示「令牌不可读取，请重置」，不抛 500。
- 签发失败：不阻断开通，仅记录日志；用户端显示「未生成，可重试」。
- 吊销失败（deSEC 不可达）：记录日志并保留本地 `status=1` 待重试，避免误标失效。

### 4.8 文档与测试

- 更新 `doc/` 三份文档：特性清单（版本与条目）、使用指南（用户侧 Token 与 DDNS 用法）、扩展指南（Provider 接口说明）。
- 新增 `Tests/Feature` 用例：签发成功、权限不足、吊销幂等、非 deSEC 跳过。

## 五、影响范围与风险

- **改动范围**：全部位于 `app/Apps/CmsproDomainmanager/`（白名单内）：1 张新表迁移、1 个新 Service、`DesecProvider` 扩展、`DomainManagerService` 集成点、用户端/后台视图、文档、测试。
- **框架零改动**。
- **数据风险**：同步模型修正会改变 deSEC 子域名的记录写入位置（由「独立 zone」改为主 zone + subname）。对已按旧逻辑创建过独立 zone 的子域名，需在升级后重新同步一次。
- **运维风险**：`desec_token` 权限不足时签发全量失败，需在设置页显著提示。

## 六、非目标（YAGNI）

- 不为 DNSPod 或其他服务商提供自动签发（其 API 无等价细粒度策略能力）。
- 不提供令牌使用审计、调用统计。
- 不提供多令牌并存/历史版本（一子域名一令牌，重置即覆盖）。