# CmsPro-子域名管理-特性清单

> 版本：1.3.0 | 更新日期：2026-10-19
> 应用版本：1.4.0 | 应用 ID：cmspro.domainmanager

---

## 一、应用体系架构

| 特性 | 说明 | 实现位置 |
|------|------|----------|
| 目录隔离 | 应用文件全部位于 `app/Apps/CmsproDomainmanager/` | `app/Apps/CmsproDomainmanager/` |
| 命名空间隔离 | 使用 `App\Apps\CmsproDomainmanager\` 命名空间 | 各 PHP 文件顶部 |
| 数据库隔离 | 应用表使用 `app_cmspro_domainmanager_` 前缀 | `Migrations/` |
| 配置隔离 | 配置键 `apps.cmspro.domainmanager`，数据库 code 前缀 `app_cmspro_domainmanager_` | `Config/domainmanager.php`、`manifest.json` |
| 视图隔离 | 视图命名空间 `domainmanager` / `CmsproDomainmanager` | `ServiceProvider::loadViews()` |
| 钩子系统 | 注册 `content.*` 系列钩子 | `Hooks.php` |
| 安装卸载 | `Install.php` 处理安装/卸载/升级 | `Install.php` |
| 应用依赖 | 依赖 `finance` 应用（可选支付集成） | `manifest.json` `dependencies` |
| 三终端 | 后台（admin）、用户端（user）、前端（home） | `ServiceProvider::registerRoutes()` |
| 定时任务 | 子域名到期检查（每日 02:00） | `ServiceProvider::registerSchedule()`、`Commands/ExpireCheckCommand.php` |
| 辅助函数 | 加载应用级辅助函数 | `ServiceProvider::register()`、`helpers.php` |

---

## 二、三终端全覆盖

| 终端 | 路由前缀 | 中间件 | 说明 |
|------|----------|--------|------|
| 后台管理 | `/admin/cmspro/domainmanager` | `web`, `auth:admin` | 主域名、子域名、黑名单、定价、设置 |
| 后台 API | `/api/admin/cmspro/domainmanager` | `web`, `auth:admin` | 后台管理接口 |
| 用户端 | `/user/cmspro/domainmanager` | `web`, `auth:web` | 我的域名、DNS 管理 |
| 用户端 API | `/api/user/cmspro/domainmanager` | `web`, `auth:web` | 用户端接口 |
| 前端页面 | `/domain`（path 模式）或子域名 | `web` | 域名查询页 |
| 前端 API | `/api/domain` | `web`, `throttle:60,1` | 域名查询、Whois、申请 |

**实现位置**：`ServiceProvider::registerRoutes()` / `registerHomeRoutes()`

> 前端路由支持「路径前缀」与「子域名绑定」双模式，通过 `access_mode` 配置动态切换。

---

## 三、路由系统

| 路由文件 | 说明 |
|----------|------|
| `Routes/admin.php` | 后台页面路由 |
| `Routes/admin_api.php` | 后台 API 路由 |
| `Routes/user.php` | 用户端页面路由 |
| `Routes/user_api.php` | 用户端 API 路由 |
| `Routes/home.php` | 前端页面路由 |
| `Routes/home_api.php` | 前端 API 路由 |

**实现位置**：`Routes/` 目录

---

## 四、数据层

| 表名 | 说明 |
|------|------|
| `app_cmspro_domainmanager_domains` | 主域名表 |
| `app_cmspro_domainmanager_subdomains` | 子域名表 |
| `app_cmspro_domainmanager_dns_records` | DNS 解析记录表 |
| `app_cmspro_domainmanager_blacklist` | 子域名黑名单表 |
| `app_cmspro_domainmanager_price_rules` | 溢价域名定价规则表 |
| `app_cmspro_domainmanager_word_libraries` | 词库表 |
| `app_cmspro_domainmanager_api_tokens` | 子域名受限 API 令牌表（每子域名一条） |

**模型**：`Models/Domain.php`、`Models/Subdomain.php`、`Models/DnsRecord.php`、`Models/Blacklist.php`、`Models/PriceRule.php`、`Models/WordLibrary.php`、`Models/ApiToken.php`

**实现位置**：`Migrations/`、`Models/`

---

## 五、钩子系统

| 钩子点 | 类型 | 参数 | 说明 |
|--------|------|------|------|
| `content.after_create` | Action | $content | 内容创建后触发（当前空实现） |
| `content.list.query` | Filter | $query | 内容列表查询过滤（当前直接返回原查询） |

**实现位置**：`Hooks.php`

---

## 六、配置系统

配置组（manifest.json `config_groups`），数据库 code 前缀 `app_cmspro_domainmanager_`：

| 配置组 | 配置项 | 说明 |
|--------|--------|------|
| `access_settings` | `access_mode` / `access_domain` / `access_path` | 访问模式（path/domain） |
| `dns_provider` | `dns_provider_type` / `dnspod_secret_id` / `dnspod_secret_key` / `desec_token` | DNS 服务商配置（DNSPod / deSEC，支持多服务商按主域名并存） |
| `domain_settings` | `apply_need_review` / `default_price` / `apply_max_domains` / `free_max_years` / `free_renew_max_years` | 域名申请设置 |
| `expire_settings` | `expire_grace_days` / `expire_remind_days` | 到期回收设置 |

**实现位置**：`manifest.json`、`Config/domainmanager.php`、`Controllers/Admin/SettingsController.php`

---

## 七、权限系统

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

**实现位置**：`manifest.json` `permissions`

---

## 八、安装卸载升级

| 操作 | 行为 |
|------|------|
| 安装 | 执行迁移（创建 6 张表）、注册菜单/配置/权限 |
| 卸载 | 回滚迁移、清理菜单/配置/权限 |
| 升级 | 执行增量迁移 |

**实现位置**：`Install.php`

---

## 九、视图规范

| 视图 | 路径 | 说明 |
|------|------|------|
| 后台主域名 | `Views/Admin/domain/index.blade.php`、`form.blade.php` | 独立完整 HTML 页面 |
| 后台子域名 | `Views/Admin/subdomain/index.blade.php`、`detail.blade.php` | 独立完整 HTML 页面 |
| 后台黑名单 | `Views/Admin/blacklist/index.blade.php`、`form.blade.php` | 独立完整 HTML 页面 |
| 后台定价 | `Views/Admin/price_rule/index.blade.php`、`form.blade.php` | 独立完整 HTML 页面 |
| 后台设置 | `Views/Admin/settings/index.blade.php` | 独立完整 HTML 页面 |
| 后台词库 | `Views/Admin/word_library/index.blade.php` | 独立完整 HTML 页面 |
| 用户端域名 | `Views/User/subdomain/index.blade.php`、`dns.blade.php` | 独立完整 HTML 页面 |
| 前端域名查询 | `Views/Home/domain/index.blade.php` | 前端页面 |

**实现位置**：`Views/` 目录

---

## 十、菜单系统

| 终端 | 菜单 | 路径 |
|------|------|------|
| 后台 | 域名管理（父） | - |
| 后台 | ├ 主域名管理 | `/admin/cmspro/domainmanager` |
| 后台 | ├ 子域名管理 | `/admin/cmspro/domainmanager/subdomains` |
| 后台 | ├ 黑名单管理 | `/admin/cmspro/domainmanager/blacklist` |
| 后台 | ├ 定价规则 | `/admin/cmspro/domainmanager/price-rules` |
| 后台 | └ 应用设置 | `/admin/cmspro/domainmanager/settings` |
| 用户端 | 我的域名（父） | - |
| 用户端 | └ 域名列表 | `/user/cmspro/domainmanager` |
| 前端 | 域名查询 | `/domain` |

**实现位置**：`manifest.json` `menus` / `user_menus` / `home_menus`

---

## 十一、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-08-13 | 初始版本，基于应用 v1.2.2 编写 |
| 1.1.0 | 2026-10-19 | 同步应用 v1.3.0：DNS 服务商新增 deSEC 支持，支持多服务商按主域名分别指定、凭据并存 |
| 1.2.0 | 2026-10-19 | 新增配置项去重迁移 `2026_10_19_000002_fix_duplicate_app_config_items.php`：升级时自动清理 config_items 中本应用配置项的跨组重复记录，修复因唯一键 (group_id, code) 冲突导致的升级失败 |
| 1.2.1 | 2026-10-19 | 修正后台父菜单「域名管理」的 `path`（原误写为不存在的 `/admin/cmspro/domainmanagers`），置空为纯分组，修复点击该菜单报 404 的问题 |
| 1.3.0 | 2026-10-19 | 同步应用 v1.4.0：新增用户自助受限 API Token（仅 deSEC）——审核通过自动签发、非开通自动吊销、用户端查看/重新生成、后台查看/重置/吊销；新增 `app_cmspro_domainmanager_api_tokens` 表；修正 deSEC 记录定位模型（单 zone + subname） |
