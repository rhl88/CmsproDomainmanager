# CmsPro-子域名管理-使用指南

> 版本：1.1.0 | 更新日期：2026-10-19
> 应用版本：1.3.0 | 应用 ID：cmspro.domainmanager

---

## 一、环境要求

| 项目 | 要求 |
|------|------|
| PHP | >= 8.3 |
| CmsPro | >= 5.0.0 |
| 数据库 | MySQL（应用表前缀 `app_cmspro_domainmanager_`） |
| 依赖应用 | `finance`（财务，可选，用于申请扣费） |
| DNS 服务商 | DNSPod（腾讯云 API 密钥）/ deSEC（API Token），可按主域名分别指定 |

---

## 二、安装

### 2.1 安装应用

在 CmsPro 后台「应用管理」中安装本应用，或通过 Artisan 命令：

```bash
cd /path/to/cmspro/code
php artisan app:install cmspro.domainmanager
```

安装过程自动执行迁移，创建以下数据表：

| 表名 | 说明 |
|------|------|
| `app_cmspro_domainmanager_domains` | 主域名表 |
| `app_cmspro_domainmanager_subdomains` | 子域名表 |
| `app_cmspro_domainmanager_dns_records` | DNS 解析记录表 |
| `app_cmspro_domainmanager_blacklist` | 子域名黑名单表 |
| `app_cmspro_domainmanager_price_rules` | 溢价域名定价规则表 |
| `app_cmspro_domainmanager_word_libraries` | 词库表 |

> 应用依赖 `finance` 应用（可选支付集成）。若 `finance` 未安装，申请扣费功能自动降级为免费申请。

### 2.2 启用应用

在后台「应用 → 已装应用」中找到「子域名管理」，点击「启用」。

### 2.3 权限配置

应用声明以下权限，需在角色管理中分配给管理员：

| 权限码 | 名称 |
|--------|------|
| `cmspro.domainmanager.manage` | 域名管理 |
| `cmspro.domainmanager.domain.create` | 添加主域名 |
| `cmspro.domainmanager.domain.edit` | 编辑主域名 |
| `cmspro.domainmanager.domain.delete` | 删除主域名 |
| `cmspro.domainmanager.subdomain.manage` | 子域名管理 |
| `cmspro.domainmanager.subdomain.recycle` | 回收子域名 |
| `cmspro.domainmanager.blacklist.manage` | 黑名单管理 |
| `cmspro.domainmanager.price.manage` | 定价管理 |

---

## 三、功能验证

### 3.1 后台功能验证

后台菜单入口「域名管理」，含以下子模块：

| 菜单 | 路径 | 验证要点 |
|------|------|----------|
| 主域名管理 | `/admin/cmspro/domainmanager` | 主域名增删改查、DNS 校验/同步 |
| 子域名管理 | `/admin/cmspro/domainmanager/subdomains` | 子域名审核/回收/状态切换/DNS 同步 |
| 黑名单管理 | `/admin/cmspro/domainmanager/blacklist` | 黑名单 CRUD/批量添加 |
| 定价规则 | `/admin/cmspro/domainmanager/price-rules` | 定价规则 CRUD/批量添加（含词库联动） |
| 应用设置 | `/admin/cmspro/domainmanager/settings` | 访问模式、DNS 服务商、申请设置、到期回收设置 |

### 3.2 配置步骤

1. **配置 DNS 服务商**：在「应用设置」中填写 DNSPod SecretId / SecretKey 与 deSEC API Token（两套凭据可同时配置并存），分别点击「测试连接」验证凭证。
2. **添加主域名**：在「主域名管理」中添加主域名并指定其 DNS 服务商（DNSPod 或 deSEC），系统自动同步到对应服务商。
3. **配置访问模式**：在「应用设置」中选择「路径前缀」（默认 `/domain`）或「子域名绑定」。
4. **配置申请设置**：设置是否需要审核、默认价格、每用户最大子域名数等。

### 3.3 用户端功能验证

用户登录后在用户中心可查看「我的域名」，支持申请子域名、DNS 记录管理、续期等操作。

- 路径：`/user/cmspro/domainmanager`
- deSEC 子域名的 DNS 管理页额外提供「API Token」卡片，可用于 NAS / 路由器 / 脚本的 DDNS 自动更新；令牌仅能修改该子域名自身的解析记录。

> **前置条件**：应用设置中的 deSEC Token（`desec_token`）必须带 `perm_manage_tokens` 权限，否则令牌无法自动签发。可在设置页点击「测试连接」自检。

### 3.4 前端功能验证

前端域名查询页（默认 `/domain`），支持域名可用性查询、Whois 查询、子域名申请。

### 3.5 到期回收

应用提供 `domainmanager:expire-check` 命令（每日 02:00 自动执行），处理到期提醒、到期暂停、宽限回收。

---

## 四、卸载验证

1. 在后台「应用 → 已装应用」中找到「子域名管理」，点击「卸载」。
2. 系统自动回滚数据表（6 张表）、清理菜单/配置/权限。
3. 卸载后验证：后台菜单消失、`/domain` 与 `/api/domain/*` 返回 404、相关数据表已删除。

> 卸载会删除所有域名、子域名、DNS 记录、黑名单、定价规则、词库数据，如需保留请先备份数据库。

---

## 五、目录结构

```
CmsproDomainmanager/
├── Config/domainmanager.php       # 应用配置
├── Controllers/
│   ├── Admin/                     # 后台页面控制器
│   ├── AdminApi/                  # 后台 API 控制器
│   ├── User/                      # 用户端页面控制器
│   ├── UserApi/                   # 用户端 API 控制器
│   ├── Home/                      # 前端页面控制器
│   └── HomeApi/                   # 前端 API 控制器
├── Commands/ExpireCheckCommand.php # 到期检查命令
├── Migrations/                    # 数据库迁移
├── Models/                        # Domain、Subdomain、DnsRecord、Blacklist、PriceRule、WordLibrary
├── Routes/                        # admin / admin_api / user / user_api / home / home_api
├── Services/                      # DomainManagerService、DnsProviderFactory、DnspodProvider、DesecProvider 等
├── Views/                         # Admin/ User/ Home/ 视图
├── Hooks.php                      # 钩子注册
├── Install.php                    # 安装/卸载/升级
├── ServiceProvider.php            # 服务提供者
├── helpers.php                    # 辅助函数
└── manifest.json                  # 应用清单
```

---

## 六、常见问题

### Q1：DNS 同步失败？

- 确认「应用设置」中已配置正确对应服务商的凭证（DNSPod SecretId / SecretKey 或 deSEC API Token）
- 点击「测试连接」验证凭证有效性
- 主域名添加后，需到域名注册商处将 NS 修改为所选服务商提供的 NS 服务器地址（DNSPod 或 deSEC 的 ns1.desec.io / ns2.desec.io）

### Q2：子域名申请提示不可用？

- 检查子域名是否已被注册、是否命中黑名单、是否达到数量上限
- 检查主域名是否启用

### Q3：申请子域名未扣费？

- 确认 `finance` 应用已安装并启用
- 若 `finance` 未安装，申请自动降级为免费

### Q4：子域名到期未回收？

- 确认 `domainmanager:expire-check` 命令已执行（每日 02:00 自动执行，或手动运行）
- 检查 `expire_grace_days` 配置

### Q5：子域名模式访问不生效？

- 确认「应用设置」中 `access_mode` 为 `domain` 且 `access_domain` 已填写
- 确认 DNS 解析、Web 服务器虚拟主机、`SESSION_DOMAIN` 已配置
- 修改配置后执行 `php artisan route:clear && php artisan config:clear`

### Q6：为什么子域名没有「API Token」区块？

- 该功能仅支持 **deSEC** 服务商；DNSPod 无等价细粒度策略能力，故不提供。
- deSEC 子域名若处于「暂停/待审核/已回收」状态，不会签发令牌；恢复「已开通」后自动重新签发。
- 若设置页「测试连接」提示缺少 `perm_manage_tokens`，请到 deSEC 后台为该 Token 勾选「管理令牌」权限后重试。

---

## 七、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-08-13 | 初始版本，基于应用 v1.2.2 编写 |
| 1.1.0 | 2026-10-19 | 同步应用 v1.3.0：DNS 服务商新增 deSEC 支持，支持多服务商按主域名分别指定、凭据并存 |
| 1.2.0 | 2026-10-19 | 同步应用 v1.4.0：新增用户自助受限 API Token（仅 deSEC）使用说明与常见问题 |

---

## 八、通知中心接入

### 8.1 功能说明

应用已接入后台「通知中心」的聚合待办：存在状态为「待审核」（`status = 0`；开启 `apply_need_review` 审核开关时，用户申请子域名由 `DomainManagerService::applySubdomain` 写入该状态）的子域名时，通知中心下拉面板实时显示一条「子域名申请待审核」待办，点击直达子域名管理页审核处理。历史遗留的待审核记录不受 `apply_need_review` 开关影响，处理完毕（数量归零）待办自动消失，无已读概念。

### 8.2 注册代码

注册点为应用 `Hooks.php`（由 `ServiceProvider::registerHooks()` 加载）：

```php
// 通知中心：子域名管理待办（申请审核）
$hooks->registerFilter('admin.notifications.todos', function ($todos) {
    $todos[] = [
        'key'   => 'cmspro.domainmanager.subdomains.pending',
        'title' => '子域名申请待审核',
        // 0-待审核，见迁移枚举，模型无常量
        'count' => Subdomain::where('status', 0)->count(),
        'link'  => '/admin/cmspro/domainmanager/subdomains',
        'permission_code' => 'cmspro.domainmanager.subdomain.manage',
    ];
    return $todos;
}, 10, 'cmspro.domainmanager');
```

### 8.3 生命周期

- **注册**：应用启用后 `ServiceProvider::boot()` 触发 `Hooks::register()`，向框架 `HookManager` 注册 `admin.notifications.todos` Filter（挂载 appId 为 `cmspro.domainmanager`）；
- **展示**：管理员打开后台任意页面时，通知中心聚合调用该 Filter 实时统计待审核数量；`permission_code` 限定仅持有 `cmspro.domainmanager.subdomain.manage`（子域名管理）权限的管理员（或超管）可见；
- **摘除**：应用被禁用或卸载后，框架按挂载的 appId 自动移除该待办条目，无需人工清理。

### 8.4 验证方式

1. 在「应用设置」中开启申请审核后，由用户端（或前端域名查询页）提交一次子域名申请；或测试环境直接在 `app_cmspro_domainmanager_subdomains` 表写入一条 `status = 0` 记录；
2. 以持有 `cmspro.domainmanager.subdomain.manage` 权限的管理员登录后台，顶栏通知中心下拉应出现「子域名申请待审核」且数量与待审核子域名数一致；
3. 在子域名管理页完成审核（置为已开通/已禁用/已回收）后刷新，待办数量随之减少，归零后待办消失。

自动化验证：`php artisan test app/Apps/CmsproDomainmanager/Tests/Feature/NotificationTodoTest.php`
