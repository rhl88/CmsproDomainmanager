# CmsPro 子域名管理应用扩展指南

> 版本：1.3.0 | 更新日期：2026-10-19
> 适用应用：CmsproDomainmanager v1.0.0+

---

## 一、概述

本文档面向 CmsPro 应用开发者，介绍子域名管理（CmsproDomainmanager）应用的扩展接口、集成方式和二次开发要点。

子域名管理应用提供主域名管理、子域名申请与审核、DNS 解析记录管理、黑名单过滤、溢价/保留定价规则等完整业务流程，并通过 DNS 服务商适配层（当前支持 DNSPod、deSEC）实现 DNS 记录的自动同步，且支持按主域名分别指定服务商。

**核心特性：**

- 完整的子域名生命周期管理：申请 → 审核 → 开通 → 禁用 → 回收
- DNS 服务商抽象层：通过 `DnsProviderInterface` 适配，当前支持 DNSPod、deSEC，可扩展其他服务商；每个主域名可独立选择服务商，多套凭据可同时并存
- 灵活定价体系：通配符前缀匹配规则 + 默认价格，支持溢价（premium）和保留（reserved）两种类型
- 内置词库服务：6 个预置分类 + 用户自定义分类，辅助批量生成定价规则
- 可选支付集成：通过延迟加载的 `FinanceAccountService` 实现申请扣费，财务应用未安装时自动降级

---

## 二、服务层扩展接口

### 2.1 DomainManagerService

子域名管理核心业务服务，处理申请、审核、回收、DNS 同步、定价计算等关键业务逻辑。

```php
use App\Apps\CmsproDomainmanager\Services\DomainManagerService;
```

#### checkSubdomainAvailability() — 查询子域名可申请性

检查指定完整子域名是否可申请，包含主域名存在性、已有记录、黑名单（精确 + 通配符）、数量上限、价格计算等全套校验。

```php
public function checkSubdomainAvailability(string $fullSubdomain): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$fullSubdomain` | string | 是 | 完整子域名，如 `blog.bang.fan` |

**返回值：**

```php
// 可申请
['available' => true, 'domain_id' => 1, 'prefix' => 'blog', 'price' => 10.00, 'is_premium' => false]

// 不可申请
['available' => false, 'reason' => '该子域名已被注册', 'domain_id' => 1, 'prefix' => 'blog']
```

**行为说明：**

- 解析输入域名为 `prefix` + `主域名`，匹配系统中的启用主域名
- 检查子域名是否已存在（状态 0/1/2 均视为不可申请，3 已回收可重新申请）
- 黑名单匹配支持精确匹配和通配符匹配（如 `vip-*` 匹配 `vip-abc`）
- 检查主域名的子域名数量是否达到上限（`max_subdomains > 0` 时限制）
- 价格按优先级匹配：reserved > premium > 默认价格

#### calculatePrice() — 计算子域名价格

```php
public function calculatePrice(int $domainId, string $prefix): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$domainId` | int | 是 | 主域名 ID |
| `$prefix` | string | 是 | 子域名前缀 |

**返回值：**

```php
['price' => 10.00, 'price_type' => 'premium', 'is_premium' => true]
// 或
['price' => 0.00, 'price_type' => 'default', 'is_premium' => false]
```

#### calculatePriceByDomain() — 根据主域名计算价格（供前端调用）

```php
public function calculatePriceByDomain(string $mainDomain, string $prefix): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$mainDomain` | string | 是 | 主域名，如 `bang.fan` |
| `$prefix` | string | 是 | 子域名前缀 |

**返回值同 `calculatePrice()`**，内部先查询主域名再调用 `calculatePrice()`。

#### applySubdomain() — 申请子域名

```php
public function applySubdomain(array $data): Subdomain
```

| 参数（$data 键名） | 类型 | 必填 | 说明 |
|------|------|------|------|
| `domain_id` | int | 是 | 主域名 ID |
| `prefix` | string | 是 | 子域名前缀 |
| `user_id` | int | 是 | 申请用户 ID |
| `price` | float | 否 | 注册费用，默认取计算结果 |

**行为说明：**

- 内部调用 `checkSubdomainAvailability()` 进行可用性校验
- 根据系统设置判断是否需要审核：`apply_need_review` 为 true 时状态设为 0（待审核），否则直接设为 1（已开通）
- 已开通时自动调用 `syncSubdomainToProviderWithNs()` 同步 DNS
- 自动更新主域名的 `apply_count` 计数

#### applySubdomainWithPayment() — 申请子域名（含支付）

```php
public function applySubdomainWithPayment(string $fullDomain, int $userId, int $years): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$fullDomain` | string | 是 | 完整子域名，如 `blog.bang.fan` |
| `$userId` | int | 是 | 申请用户 ID |
| `$years` | int | 是 | 购买年限，1-10 |

**返回值：**

```php
['success' => true, 'subdomain' => $subdomain, 'order_no' => 'DM20260718xxx']
// 或
['success' => false, 'message' => '余额不足']
```

**行为说明：**

- 可用性校验 → 价格计算（年 × 单价）→ Finance 扣费 → 审核判断 → 创建记录（含 `expired_at`）→ 同步 DNS
- `FinanceAccountService` 为延迟加载，财务应用未安装时 `financeService` 为 null，扣费步骤跳过
- 扣费失败时抛出异常，事务回滚

#### approveSubdomain() — 审核通过子域名

```php
public function approveSubdomain(int $subdomainId): Subdomain
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomainId` | int | 是 | 子域名 ID |

**行为说明：**

- 更新子域名状态为 1（已开通）
- 自动调用 `syncSubdomainToProviderWithNs()` 同步 DNS

#### recycleSubdomain() — 回收子域名

```php
public function recycleSubdomain(int $subdomainId): bool
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomainId` | int | 是 | 子域名 ID |

**行为说明：**

- 清空该子域名下的本地 DNS 记录（`app_cmspro_domainmanager_dns_records`），**不删除 DNS 服务商侧记录**
- 更新子域名状态为 3（已回收），清空 `user_id`
- 主域名 `apply_count` 递减
- 吊销该子域名令牌（内部容错，不影响主流程）

> 说明：DNS 服务商侧记录在子域名「删除释放」时统一清理——`SubdomainApiController::destroy()` 调用 `deleteDnsProviderDomain()`；deSEC 单 zone 模型下会一并清除主 zone 内该子域名前缀及其下级的全部记录（如 `blog`、`www.blog`）。

#### syncSubdomainToProvider() — 同步子域名到 DNS 服务商（A 记录模式）

```php
public function syncSubdomainToProvider(Subdomain $subdomain): bool
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomain` | Subdomain | 是 | 子域名模型实例 |

**行为说明：**

- 确保主域名已同步到服务商
- 在主域名下添加默认 A 记录（`127.0.0.1`），主机记录为子域名前缀

#### syncSubdomainToProviderWithNs() — 同步子域名到 DNS 服务商（NS + 独立域名模式）

```php
public function syncSubdomainToProviderWithNs(Subdomain $subdomain): bool
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomain` | Subdomain | 是 | 子域名模型实例 |

**行为说明：**

- 确保主域名已同步到服务商
- 在主域名下添加 2 条 NS 记录指向所选 DNS 服务商的服务器（DNSPod / deSEC）
- 将子域名作为独立域名添加到所选 DNS 服务商
- 检查域名状态，若为 `PAUSE` 则自动修复为 `ENABLE`
- 将 `dns_provider_domain_id` 和 `dns_provider_status` 回写子域名记录

#### syncDnsRecordsToProvider() — 同步 DNS 记录到服务商

```php
public function syncDnsRecordsToProvider(Subdomain $subdomain): bool
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomain` | Subdomain | 是 | 子域名模型实例 |

（返回 `true`；单条记录同步失败时记录日志并跳过该条记录，不中断整体同步。）

**行为说明：**

- 非 deSEC：优先使用子域名自身的 `dns_provider_domain_id` 作为操作目标
- deSEC：统一在主域名（zone）下操作，记录名按子域名前缀换算（见 `resolveRecordZoneName()` / `resolveRecordName()`）
- 遍历子域名下的 `DnsRecord`，逐条与服务商同步（有 `dns_provider_record_id` 则更新，否则新增）；deSEC 为 RRset 聚合模型，更新时按服务商侧现有值做值级替换

#### SubdomainTokenService — 子域名受限令牌服务

仅 deSEC 支持。为每个已开通的 deSEC 子域名签发一枚只能读写自身 `subname` 的受限令牌。

```php
public function supports(Subdomain $subdomain): bool
public function issue(Subdomain $subdomain): array   // ['token' => 明文密钥, 'name' => 令牌名称]
public function revoke(Subdomain $subdomain): bool   // 幂等
public function get(Subdomain $subdomain): array     // ['status','token_id','token_name','secret','last_issued_at','created_at']
```

依赖 `DesecProvider` 以下新增方法（父级 Token 必须带 `perm_manage_tokens`）：

```php
public function createToken(string $name): array      // POST auth/tokens/ → ['id','token']
public function createTokenPolicy(string $tokenId, ?string $domain, ?string $subname, ?string $type, bool $permWrite): void
public function deleteToken(string $tokenId): bool    // DELETE auth/tokens/{id}/（204/404 均视为成功）
public function hasTokenManagePermission(): bool      // GET auth/tokens/ 返回 200 即具备
```

**签发顺序（强约束）**：建令牌 → 建默认策略（全 null、不可写）→ 建具体策略（本 zone + 本 subname、可写）；任一步失败即尽力回收已建令牌。

#### getSubdomainWhois() — 获取子域名 Whois 信息

```php
public function getSubdomainWhois(string $fullDomain): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$fullDomain` | string | 是 | 完整子域名 |

**返回值：**

```php
['domain' => 'blog.bang.fan', 'status' => '已开通', 'dns_records' => [...], 'created_at' => '2026-07-16 10:00:00', 'expired_at' => '2027-07-16 10:00:00']
```

#### changeNameServer() — 修改 DNS 服务器

```php
public function changeNameServer(Subdomain $subdomain, array $nameServers): bool
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$subdomain` | Subdomain | 是 | 子域名模型实例 |
| `$nameServers` | array | 是 | DNS 服务器列表 |

**注意：** DNSPod API v3 与 deSEC API 均不支持直接修改 NS 记录，需到域名注册商处操作。

---

### 2.2 DomainWordLibraryService

域名定价词库服务，提供内置词库数据和分类管理，辅助管理员批量生成定价规则。

```php
use App\Apps\CmsproDomainmanager\Services\DomainWordLibraryService;
```

所有方法均为**静态方法**，无需实例化。

#### getBuiltinWords() — 获取全部内置词库

```php
public static function getBuiltinWords(): array
```

**返回值：** 以分类名为键的关联数组，每个分类包含词列表。

```php
[
    'single_pinyin' => ['li', 'wang', 'zhang', ...],     // 单拼（约 100 词）
    'double_pinyin' => ['zhongguo', 'renmin', ...],      // 双拼（约 80 词）
    'english_digits' => ['top', 'best', 'vip', ...],     // 英文数字（约 100 词）
    'meaningful_combos' => ['aixing', 'longteng', ...],  // 寓意组合（约 180 词）
    'high_frequency' => ['blog', 'shop', 'api', ...],    // 高频词汇（约 110 词）
    'industry_words' => ['tech', 'ai', 'finance', ...],  // 行业词（约 80 词）
]
```

#### getCategories() — 获取所有分类

```php
public static function getCategories(): array
```

**返回值：** 内置分类 + 数据库自定义分类（前缀 `custom_`）的合并列表。

```php
[
    ['id' => 'single_pinyin', 'name' => '单拼', 'count' => 100, 'builtin' => true],
    ['id' => 'custom_mywords', 'name' => 'mywords', 'count' => 15, 'builtin' => false],
    ...
]
```

#### getWordsByCategory() — 按分类获取词列表

```php
public static function getWordsByCategory(string $category): array
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `$category` | string | 是 | 分类名，如 `single_pinyin` 或 `custom_mywords` |

**行为说明：**

- 内置分类通过 `match` 映射到对应的静态方法
- 自定义分类（`custom_` 前缀）从 `WordLibrary` 模型查询

---

## 三、DNS 服务商扩展机制

本应用通过 `DnsProviderInterface` + `DnsProviderFactory` 实现策略模式，支持扩展新的 DNS 服务商。

### 3.1 DnsProviderInterface

所有 DNS 服务商适配器必须实现此接口：

```php
use App\Apps\CmsproDomainmanager\Services\DnsProviderInterface;
```

| 方法 | 参数 | 返回值 | 说明 |
|------|------|--------|------|
| `addDomain(string $domain)` | 域名 | `array ['domain_id', 'ns_servers']` | 在服务商侧添加域名 |
| `getDomainByName(string $domain)` | 域名 | `?string` 域名 ID | 按域名查询服务商侧 ID |
| `deleteDomain(string $domain)` | 域名 | `bool` | 从服务商侧删除域名 |
| `getRecords(string $domain, ?string $subdomain)` | 域名, 可选子域名 | `array ['records' => [...]]` | 获取 DNS 记录列表 |
| `addRecord(string $domain, string $subdomain, string $type, string $value, int $ttl, ?int $priority)` | 域名/子域名/类型/值/TTL/优先级 | `array ['record_id']` | 添加 DNS 记录 |
| `updateRecord(string $domain, string $recordId, string $subdomain, string $type, string $value, int $ttl, ?int $priority)` | 域名/记录 ID/子域名/类型/值/TTL/优先级 | `bool` | 更新 DNS 记录 |
| `deleteRecord(string $domain, string $recordId)` | 域名/记录 ID | `bool` | 删除 DNS 记录 |
| `changeNameServers(string $domainId, array $nameServers)` | 域名 ID/NS 列表 | `bool` | 修改 DNS 服务器 |
| `getDomainStatus(string $domain)` | 域名 | `string` 状态值 | 获取域名在服务商侧的状态 |
| `setDomainStatus(string $domain, string $status)` | 域名/状态 | `bool` | 设置域名在服务商侧的状态 |
| `validateCredentials()` | 无 | `bool` | 验证 API 凭证是否有效 |

### 3.2 DnsProviderFactory

DNS 服务商工厂，根据配置或指定名称创建实例。

```php
use App\Apps\CmsproDomainmanager\Services\DnsProviderFactory;

// 从系统配置自动创建
$provider = DnsProviderFactory::create();

// 指定名称创建
$provider = DnsProviderFactory::createByName('dnspod');
```

### 3.3 新增 DNS 服务商步骤

以添加 Cloudflare 支持为例：

**第一步：** 创建适配器类，实现 `DnsProviderInterface`

```php
<?php

namespace App\Apps\CmsproDomainmanager\Services;

class CloudflareProvider implements DnsProviderInterface
{
    private string $apiToken;
    private string $apiBase = 'https://api.cloudflare.com/client/v4';

    public function __construct(string $apiToken)
    {
        $this->apiToken = $apiToken;
    }

    public function addDomain(string $domain): array
    {
        // 调用 Cloudflare API 添加域名
        // ...
        return ['domain_id' => $zoneId, 'ns_servers' => $nsList];
    }

    // ... 实现其他接口方法
}
```

**第二步：** 在 `DnsProviderFactory` 中注册

```php
// DnsProviderFactory::createByName() 的 match 中添加分支
public static function createByName(string $provider): DnsProviderInterface
{
    return match ($provider) {
        'dnspod' => static::createDnspod(),
        'cloudflare' => static::createCloudflare(),  // 新增
        default => throw new InvalidArgumentException("不支持的 DNS 服务商: {$provider}"),
    };
}

// 新增工厂方法
private static function createCloudflare(): CloudflareProvider
{
    $apiToken = ConfigItem::where('code', 'app_cmspro_domainmanager_cloudflare_api_token')
        ->value('value');

    if (empty($apiToken)) {
        throw new InvalidArgumentException('Cloudflare API Token 未配置');
    }

    return new CloudflareProvider($apiToken);
}
```

**第三步：** 在 `manifest.json` 的 `dns_provider` 配置组中添加选项

```json
{
    "code": "dns_provider_type",
    "type": "select",
    "options": "dnspod=DNSPod|cloudflare=Cloudflare",
    "default": "dnspod"
}
```

**第四步：** 在后台设置页添加对应配置项（如 `cloudflare_api_token`），并在 `SettingsApiController` 中添加读写逻辑。

---

## 四、模型层直接查询

适用于前台只读展示场景，避免 Service 包装开销。以下为常用查询示例：

### 4.1 获取所有可申请的主域名

```php
use App\Apps\CmsproDomainmanager\Models\Domain;

$domains = Domain::where('status', 1)
    ->select(['id', 'domain', 'description', 'default_price'])
    ->get();
```

### 4.2 获取用户已开通的子域名

```php
use App\Apps\CmsproDomainmanager\Models\Subdomain;

$subdomains = Subdomain::where('user_id', $userId)
    ->where('status', 1)
    ->with('domain:id,domain')
    ->get();
```

### 4.3 获取子域名的 DNS 解析记录

```php
use App\Apps\CmsproDomainmanager\Models\DnsRecord;

$records = DnsRecord::where('subdomain_id', $subdomainId)
    ->where('status', 1)
    ->get();
```

### 4.4 检查前缀是否在黑名单中

```php
use App\Apps\CmsproDomainmanager\Models\Blacklist;

// 精确匹配
$blocked = Blacklist::where('domain_id', $domainId)
    ->where('prefix', $prefix)
    ->where('status', 1)
    ->exists();

// 通配符匹配（需在应用层遍历）
$wildcards = Blacklist::where('domain_id', $domainId)
    ->where('prefix', 'like', '%*%')
    ->where('status', 1)
    ->get();
```

### 4.5 查询溢价/保留定价规则

```php
use App\Apps\CmsproDomainmanager\Models\PriceRule;

$rules = PriceRule::where('domain_id', $domainId)
    ->where('status', 1)
    ->orderByRaw("FIELD(price_type, 'reserved', 'premium')")
    ->get();
```

### 4.6 获取词库分类统计

```php
use App\Apps\CmsproDomainmanager\Models\WordLibrary;

$categories = WordLibrary::selectRaw('category, count(*) as word_count')
    ->where('status', 1)
    ->groupBy('category')
    ->get();
```

---

## 五、调用示例

### 5.1 构造函数注入（推荐）

```php
<?php

namespace App\Apps\YourApp\Services;

use App\Apps\CmsproDomainmanager\Services\DomainManagerService;

class YourService
{
    private DomainManagerService $domainManager;

    public function __construct(DomainManagerService $domainManager)
    {
        $this->domainManager = $domainManager;
    }

    public function checkDomain(string $domain): array
    {
        return $this->domainManager->checkSubdomainAvailability($domain);
    }
}
```

### 5.2 容器调用

```php
$availability = app(DomainManagerService::class)->checkSubdomainAvailability('blog.bang.fan');
```

### 5.3 Blade 视图中查询可用域名

```blade
@php
use App\Apps\CmsproDomainmanager\Models\Domain;
$domains = Domain::where('status', 1)->select(['id', 'domain', 'description'])->get();
@endphp

<div class="domain-list">
    @foreach($domains as $domain)
        <span class="domain-tag">{{ $domain->domain }}</span>
    @endforeach
</div>
```

### 5.4 在其他应用中集成子域名申请

```php
<?php

namespace App\Apps\YourApp\Controllers;

use App\Apps\CmsproDomainmanager\Services\DomainManagerService;

class IntegrationController extends Controller
{
    public function applyDomain(Request $request)
    {
        $domainManager = app(DomainManagerService::class);

        // 1. 检查可用性
        $result = $domainManager->checkSubdomainAvailability($request->input('domain'));

        if (!$result['available']) {
            return response()->json(['code' => 1, 'message' => $result['reason']]);
        }

        // 2. 申请子域名
        $subdomain = $domainManager->applySubdomain([
            'domain_id' => $result['domain_id'],
            'prefix'    => $result['prefix'],
            'user_id'   => auth('web')->id(),
            'price'     => $result['price'],
        ]);

        return response()->json(['code' => 0, 'message' => '申请成功', 'data' => $subdomain]);
    }
}
```

### 5.5 使用词库服务辅助批量操作

```php
use App\Apps\CmsproDomainmanager\Services\DomainWordLibraryService;

// 获取内置词库分类列表
$categories = DomainWordLibraryService::getCategories();

// 获取某个分类的词列表
$words = DomainWordLibraryService::getWordsByCategory('single_pinyin');
// 结果: ['li', 'wang', 'zhang', ...]
```

---

## 六、配置项说明

配置文件路径：`app/Apps/CmsproDomainmanager/Config/domainmanager.php`

运行时配置通过 `ConfigItem` 模型管理，前缀为 `app_cmspro_domainmanager_`。

### 6.1 DNS 服务商配置

| 配置项 | 配置代码 | 类型 | 默认值 | 说明 |
|--------|---------|------|--------|------|
| 默认 DNS 服务商 | `dns_provider_type` | select | `dnspod` | 系统默认服务商，支持 `dnspod` / `desec`；每个主域名可单独指定 |
| DNSPod SecretId | `dnspod_secret_id` | password | 空 | 腾讯云 API 3.0 密钥 ID |
| DNSPod SecretKey | `dnspod_secret_key` | password | 空 | 腾讯云 API 3.0 密钥 Key |
| deSEC API Token | `desec_token` | password | 空 | deSEC API Token（在 https://desec.io/tokens 创建，建议仅授予对应域名权限） |

### 6.1.1 访问设置

| 配置项 | 配置代码 | 类型 | 默认值 | 说明 |
|--------|---------|------|--------|------|
| 访问模式 | `access_mode` | select | `path` | `path` 路径前缀模式 / `domain` 子域名绑定模式 |
| 绑定域名 | `access_domain` | text | 空 | 子域名模式下生效，支持多域名逗号分隔 |
| 路径前缀 | `access_path` | text | `domain` | 路径前缀模式下生效，即通过 `/domain/` 访问 |

### 6.2 域名申请设置

| 配置项 | 配置代码 | 类型 | 默认值 | 说明 |
|--------|---------|------|--------|------|
| 申请需审核 | `apply_need_review` | switch | 关闭 | 开启后子域名申请需管理员审核 |
| 默认价格 | `default_price` | number | `0` | 子域名默认注册费用，0 为免费 |
| 每用户最大域名数 | `apply_max_domains` | number | `50` | 单个用户可申请的子域名数量上限 |
| 免费注册年限 | `free_max_years` | number | `10` | 免费域名注册时可选的最大年限 |
| 免费续期年限 | `free_renew_max_years` | number | `10` | 免费域名续期时可选的最大年限 |

### 6.2.1 到期回收设置

| 配置项 | 配置代码 | 类型 | 默认值 | 说明 |
|--------|---------|------|--------|------|
| 回收宽限期 | `expire_grace_days` | number | `30` | 域名到期暂停后，超过宽限期天数将自动回收并释放，0 表示到期即回收 |
| 到期提醒天数 | `expire_remind_days` | number | `7` | 域名到期前多少天开始提醒用户续期 |

### 6.3 读取配置

```php
// 从 ConfigItem 模型读取运行时配置
use App\Models\ConfigItem;

$needReview = ConfigItem::where('code', 'app_cmspro_domainmanager_apply_need_review')->value('value');
$maxDomains = ConfigItem::where('code', 'app_cmspro_domainmanager_apply_max_domains')->value('value') ?? 50;

// 从 Laravel config 读取默认配置
$provider = config('apps.cmspro.domainmanager.dns_provider_type', 'dnspod');
```

---

## 七、钩子系统

应用在 `Hooks.php` 中注册了以下钩子，当前为占位实现，可在后续版本中扩展业务逻辑。

| 钩子类型 | 钩子点 | 标识 | 当前行为 | 扩展用途 |
|----------|--------|------|----------|----------|
| Action | `content.after_create` | `cmspro.domainmanager` | 空实现 | 内容创建后自动关联子域名 |
| Filter | `content.list.query` | `cmspro.domainmanager` | 直接返回原查询 | 过滤内容列表中的域名相关内容 |

### 自定义钩子注册示例

在其他应用的 `ServiceProvider::boot()` 中监听子域名相关事件：

```php
use App\Services\HookManager;

public function boot()
{
    // 监听子域名申请成功事件（需应用方在 DomainManagerService 中触发）
    HookManager::addAction('subdomain.after_apply', function ($subdomain) {
        // 在你的应用中处理子域名申请成功后的逻辑
        // 例如：自动创建站点配置、发送通知等
    }, 10, 'your_app_hook');
}
```

---

## 八、路由参考

### 8.1 前台公开路由

无需登录，适合前台展示和查询功能。

| 方法 | 路径 | 认证 | 说明 |
|------|------|------|------|
| GET | `/domain` | 无 | 域名查询页面 |
| GET | `/api/domain/query` | 无 | 域名可用性查询 |
| GET | `/api/domain/batch-query` | 无 | 批量域名可用性查询 |
| GET | `/api/domain/whois` | 无 | Whois 查询 |
| GET | `/api/domain/domains` | 无 | 获取可申请主域名列表 |
| GET | `/api/domain/settings` | 无 | 获取前台查询所需的应用设置 |
| GET | `/api/domain/suggestions` | 无 | 域名推荐建议（词库推荐） |
| GET | `/api/domain/recommendations` | 无 | 推荐域名列表 |
| POST | `/api/domain/apply` | 需登录 | 申请子域名 |
| POST | `/api/domain/calculate-price` | 需登录 | 计算子域名价格 |

### 8.2 用户端路由

需用户登录，用于子域名和 DNS 管理。

| 方法 | 路径 | 认证 | 说明 |
|------|------|------|------|
| GET | `/user/cmspro/domainmanager` | auth:web | 我的子域名列表页 |
| GET | `/user/cmspro/domainmanager/{id}/dns` | auth:web | DNS 记录管理页 |
| GET | `/api/user/cmspro/domainmanager/subdomains` | auth:web | 我的子域名列表 |
| POST | `/api/user/cmspro/domainmanager/subdomains/apply` | auth:web | 申请子域名 |
| GET | `/api/user/cmspro/domainmanager/subdomains/{id}` | auth:web | 子域名详情 |
| POST | `/api/user/cmspro/domainmanager/subdomains/{id}/renew` | auth:web | 续期子域名（免费/付费） |
| GET | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/dns-records` | auth:web | DNS 记录列表 |
| POST | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/dns-records` | auth:web | 创建 DNS 记录 |
| PUT | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/dns-records/{id}` | auth:web | 更新 DNS 记录 |
| DELETE | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/dns-records/{id}` | auth:web | 删除 DNS 记录 |
| PUT | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/sync-dns` | auth:web | 同步 DNS 到服务商 |
| PUT | `/api/user/cmspro/domainmanager/subdomains/{subdomainId}/change-ns` | auth:web | 修改 NameServer |

### 8.3 后台管理路由

需管理员登录，用于后台管理。

| 方法 | 路径 | 认证 | 说明 |
|------|------|------|------|
| GET | `/admin/cmspro/domainmanager` | auth:admin | 主域名列表页 |
| GET | `/admin/cmspro/domainmanager/create` | auth:admin | 添加主域名页 |
| GET | `/admin/cmspro/domainmanager/{id}/edit` | auth:admin | 编辑主域名页 |
| GET | `/admin/cmspro/domainmanager/subdomains` | auth:admin | 子域名列表页 |
| GET | `/admin/cmspro/domainmanager/subdomains/{id}` | auth:admin | 子域名详情页 |
| GET | `/admin/cmspro/domainmanager/blacklist` | auth:admin | 黑名单列表页 |
| GET | `/admin/cmspro/domainmanager/blacklist/create` | auth:admin | 添加黑名单页 |
| GET | `/admin/cmspro/domainmanager/blacklist/{id}/edit` | auth:admin | 编辑黑名单页 |
| GET | `/admin/cmspro/domainmanager/price-rules` | auth:admin | 定价规则列表页 |
| GET | `/admin/cmspro/domainmanager/price-rules/create` | auth:admin | 添加定价规则页 |
| GET | `/admin/cmspro/domainmanager/price-rules/{id}/edit` | auth:admin | 编辑定价规则页 |
| GET | `/admin/cmspro/domainmanager/settings` | auth:admin | 应用设置页 |
| GET | `/admin/cmspro/domainmanager/word-library` | auth:admin | 词库管理页 |

后台 API 路由前缀 `/api/admin/cmspro/domainmanager`，包含主域名 CRUD（含 `remark` 备注更新、DNS 校验/同步）、子域名审核/回收/状态切换/DNS 同步（含批量同步未同步记录、DNS 状态同步）、黑名单 CRUD/批量添加、定价规则 CRUD/批量添加（含词库联动）、设置读写/测试连接/到期检查任务推送、词库 CRUD/预置等接口。

### 8.4 到期回收与续期

应用提供子域名到期管理能力（`Commands/ExpireCheckCommand.php`，命令名 `domainmanager:expire-check`）：

| 阶段 | 行为 | 配置项 |
|------|------|--------|
| 到期提醒 | 到期前 N 天记录即将到期子域名（日志输出） | `expire_remind_days`（默认 7） |
| 到期暂停 | 到期子域名状态改为已禁用（2），并在 DNS 服务商侧暂停解析 | — |
| 宽限回收 | 已禁用超过宽限期的子域名自动回收（状态 3，释放域名） | `expire_grace_days`（默认 30，0 表示到期即回收） |

- 该命令推荐每日执行一次，可推送至「任务管理」应用（后台设置页「推送到期检查任务」）
- 用户端可在「我的子域名」中对已开通（1）/已禁用（2）状态的子域名发起续期（`POST /subdomains/{id}/renew`），免费域名续期年限受 `free_renew_max_years`（默认 10）限制，付费域名续期自动通过 Finance 扣费；到期暂停的子域名续期后自动恢复为已开通并恢复 DNS 解析

---

## 九、注意事项

### 9.1 前置检查

在其他应用中调用本应用服务前，务必确认应用已安装并启用：

```php
use App\Models\AppModel;

$isInstalled = AppModel::where('app_id', 'cmspro.domainmanager')
    ->where('status', 1)
    ->exists();

if (!$isInstalled) {
    // 子域名管理应用未启用，降级处理
}
```

### 9.2 DNS 服务商配置

- 使用前必须在后台「应用设置」中配置 DNS 服务商 API 凭证，否则所有涉及 DNS 同步的操作将失败
- 可通过「测试连接」按钮验证凭证有效性
- DNSPod 使用腾讯云 API 3.0 签名（TC3-HMAC-SHA256），需 SecretId + SecretKey；deSEC 使用 Token 认证（请求头 `Authorization: Token {token}`），需 API Token
- 主域名添加后，需到域名注册商处将 NS 修改为所选服务商提供的 NS 服务器地址（DNSPod 或 deSEC 的 ns1.desec.io / ns2.desec.io），DNS 解析才能生效

### 9.3 安全性

- 子域名申请接口已做归属校验：用户端 API 通过 `auth('web')->id()` 限定数据归属，防止越权
- 黑名单通配符匹配仅支持 `*` 在前缀末尾（如 `vip-*`），不允许多重通配符
- DNS 记录操作先执行服务商侧变更，成功后再删除本地记录，避免数据不一致
- 密码类配置项（`dnspod_secret_id` / `dnspod_secret_key` / `desec_token`）在后台设置页以 password 类型展示，API 返回时自动脱敏

### 9.4 性能优化

- 子域名列表查询已使用 `with('domain')` 预加载，避免 N+1 问题
- 高频查询场景建议使用缓存：

```php
use Illuminate\Support\Facades\Cache;

$domains = Cache::remember('domainmanager:active_domains', 3600, function () {
    return Domain::where('status', 1)->get();
});
```

- DNS 服务商 API 调用有网络延迟，建议异步处理批量操作
- 前台推荐域名接口（`recommendations`）使用后端内存分页，数据量大时需优化为数据库分页

### 9.5 错误处理

| 异常场景 | 处理建议 |
|----------|----------|
| DNS 服务商 API 凭证无效 | 先调用 `testConnection` 验证，提示用户检查配置 |
| 主域名在服务商侧已存在 | `DomainApiController::store` 已处理此情况，会复用已有域名 |
| 子域名 DNS 同步失败 | 系统仅记录日志不中断主流程，可通过后台「同步 DNS 状态」手动修复 |
| 财务应用未安装 | `applySubdomainWithPayment` 自动降级为免费申请，跳过扣费步骤 |
| 黑名单批量添加部分失败 | 接口返回 `inserted/skipped/failed` 统计，前端可展示部分成功提示 |

### 9.6 子域名状态流转

```
申请 → [0] 待审核 → 审核通过 → [1] 已开通 → 禁用 → [2] 已禁用 → 启用 → [1] 已开通
                                              ↓
                                           回收 → [3] 已回收 → 删除释放 → 可重新申请
```

若系统设置 `apply_need_review` 关闭，申请直接进入 `[1] 已开通` 状态。

---

## 十、数据表参考

### 10.1 表名总览

| 表名 | 说明 |
|------|------|
| `app_cmspro_domainmanager_domains` | 主域名表 |
| `app_cmspro_domainmanager_subdomains` | 子域名表 |
| `app_cmspro_domainmanager_dns_records` | DNS 解析记录表 |
| `app_cmspro_domainmanager_blacklist` | 子域名黑名单表 |
| `app_cmspro_domainmanager_price_rules` | 溢价域名定价规则表 |
| `app_cmspro_domainmanager_word_libraries` | 词库表 |

### 10.2 主域名表（app_cmspro_domainmanager_domains）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `domain` | varchar(255) UNIQUE | 主域名，如 `bang.fan` |
| `description` | varchar(500) NULL | 域名描述/备注 |
| `remark` | text NULL | 域名维护备注（对内）：记录购买渠道、续费提醒、负责人等维护信息 |
| `status` | tinyint UNSIGNED DEFAULT 1 | 状态：0-禁用 1-启用 |
| `dns_provider` | varchar(50) DEFAULT 'dnspod' | DNS 服务商（`dnspod` / `desec`） |
| `dns_provider_domain_id` | varchar(100) NULL | DNS 服务商侧的域名 ID |
| `ns_servers` | varchar(1000) NULL | 默认 DNS 服务器，逗号分隔 |
| `apply_count` | bigint UNSIGNED DEFAULT 0 | 已申请子域名数量 |
| `max_subdomains` | bigint UNSIGNED DEFAULT 0 | 最大子域名数，0 为不限制 |
| `default_price` | decimal(10,2) DEFAULT 0.00 | 默认注册费用 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `domain`(UNIQUE)、`status`

### 10.3 子域名表（app_cmspro_domainmanager_subdomains）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `domain_id` | bigint UNSIGNED | 所属主域名 ID |
| `prefix` | varchar(255) | 子域名前缀，如 `blog` |
| `full_domain` | varchar(255) UNIQUE | 完整子域名，如 `blog.bang.fan` |
| `user_id` | bigint UNSIGNED NULL | 所属用户 ID |
| `price` | decimal(10,2) DEFAULT 0.00 | 注册费用 |
| `status` | tinyint UNSIGNED DEFAULT 0 | 状态：0-待审核 1-已开通 2-已禁用 3-已回收 |
| `is_premium` | tinyint UNSIGNED DEFAULT 0 | 是否溢价域名 |
| `dns_provider_subdomain_id` | varchar(100) NULL | DNS 服务商侧的子域名/记录 ID |
| `dns_provider_domain_id` | varchar(100) NULL | DNS 服务商侧的域名 ID（用于 DNS 管理） |
| `dns_provider_status` | varchar(20) DEFAULT 'ENABLE' | DNS 服务商侧状态：ENABLE/DISABLE/PAUSE |
| `expired_at` | timestamp NULL | 过期时间 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `full_domain`(UNIQUE)、`domain_id`、`user_id`、`status`、`[domain_id, prefix]`

### 10.4 DNS 解析记录表（app_cmspro_domainmanager_dns_records）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `subdomain_id` | bigint UNSIGNED | 所属子域名 ID |
| `record_type` | varchar(10) | 记录类型：A/AAAA/CNAME/MX/TXT/NS/SRV/CAA 等 |
| `name` | varchar(255) DEFAULT '@' | 主机记录 |
| `value` | varchar(1000) | 记录值 |
| `ttl` | int UNSIGNED DEFAULT 600 | TTL 值（秒） |
| `priority` | smallint UNSIGNED NULL DEFAULT 0 | 优先级，MX/SRV 使用 |
| `dns_provider_record_id` | varchar(255) NULL | DNS 服务商侧的记录 ID（deSEC 为 `subname/type` 形式，故为字符串） |
| `status` | tinyint UNSIGNED DEFAULT 1 | 状态：0-禁用 1-启用 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `subdomain_id`(dm_dns_subdomain_idx)、`[subdomain_id, record_type]`(dm_dns_subdomain_type_idx)

### 10.5 子域名黑名单表（app_cmspro_domainmanager_blacklist）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `domain_id` | bigint UNSIGNED | 所属主域名 ID |
| `prefix` | varchar(255) | 禁止申请的子域名前缀（支持 `*` 通配） |
| `reason` | varchar(500) NULL | 禁止原因 |
| `status` | tinyint UNSIGNED DEFAULT 1 | 状态：0-禁用 1-启用 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `[domain_id, prefix]`(UNIQUE)、`domain_id`

### 10.6 溢价域名定价规则表（app_cmspro_domainmanager_price_rules）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `domain_id` | bigint UNSIGNED | 所属主域名 ID |
| `prefix_pattern` | varchar(255) | 前缀匹配模式（支持 `*` 通配符） |
| `name` | varchar(255) NULL | 定价名称 |
| `price` | decimal(10,2) DEFAULT 0.00 | 价格 |
| `price_type` | varchar(20) DEFAULT 'premium' | 价格类型：premium-溢价 reserved-保留 |
| `status` | tinyint UNSIGNED DEFAULT 1 | 状态：0-禁用 1-启用 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `domain_id`、`price_type`

### 10.7 词库表（app_cmspro_domainmanager_word_libraries）

| 字段 | 类型 | 说明 |
|------|------|------|
| `id` | bigint UNSIGNED AUTO_INCREMENT | 主键 ID |
| `category` | varchar(100) | 词库分类（单拼/双拼/自定义等） |
| `word` | varchar(100) | 词 |
| `status` | tinyint UNSIGNED DEFAULT 1 | 状态：0-禁用 1-启用 |
| `create_time` | timestamp NULL | 创建时间 |
| `update_time` | timestamp NULL | 更新时间 |

**索引：** `[category, word]`(UNIQUE)、`category`

---

## 十一、典型应用场景

### 11.1 与站点建设应用集成

用户申请子域名后，自动在站点建设应用中创建对应站点配置：

```php
// 监听子域名开通事件
HookManager::addAction('subdomain.after_approve', function ($subdomain) {
    $siteService = app(SiteBuilderService::class);
    $siteService->createSite([
        'domain'   => $subdomain->full_domain,
        'user_id'  => $subdomain->user_id,
        'template' => 'default',
    ]);
}, 10, 'your_app');
```

### 11.2 与财务积分应用集成

申请子域名时自动扣费，开通后自动发放积分奖励：

```php
$domainManager = app(DomainManagerService::class);

// 含支付的申请（内部已集成 FinanceAccountService）
$result = $domainManager->applySubdomainWithPayment('blog.bang.fan', $userId, 1);
```

### 11.3 批量导入溢价定价规则

通过词库服务批量生成定价规则，实现热门前缀自动溢价：

```php
use App\Apps\CmsproDomainmanager\Models\PriceRule;
use App\Apps\CmsproDomainmanager\Services\DomainWordLibraryService;

$words = DomainWordLibraryService::getWordsByCategory('single_pinyin');

foreach ($words as $word) {
    PriceRule::firstOrCreate(
        ['domain_id' => $domainId, 'prefix_pattern' => $word],
        ['price' => 50.00, 'price_type' => 'premium', 'name' => "单拼溢价-{$word}"]
    );
}
```

### 11.4 前台展示域名查询组件

在其他应用的视图中嵌入域名查询功能：

```blade
@php
use App\Apps\CmsproDomainmanager\Models\Domain;
$activeDomains = Domain::where('status', 1)->select(['id', 'domain'])->get();
@endphp

<div class="domain-query-widget">
    <input type="text" id="domain-input" placeholder="输入想要的域名前缀">
    <select id="domain-select">
        @foreach($activeDomains as $d)
            <option value="{{ $d->domain }}">.{{ $d->domain }}</option>
        @endforeach
    </select>
    <button onclick="queryDomain()">查询</button>
</div>

<script>
function queryDomain() {
    var prefix = document.getElementById('domain-input').value;
    var domain = document.getElementById('domain-select').value;
    fetch('/api/domain/query?domain=' + encodeURIComponent(prefix + '.' + domain))
        .then(r => r.json())
        .then(data => {
            // 处理查询结果
        });
}
</script>
```

---

## 十二、权限参考

应用定义了以下权限，可在角色管理中分配：

| 权限代码 | 说明 |
|----------|------|
| `cmspro.domainmanager.manage` | 域名管理（总权限） |
| `cmspro.domainmanager.domain.create` | 添加主域名 |
| `cmspro.domainmanager.domain.edit` | 编辑主域名 |
| `cmspro.domainmanager.domain.delete` | 删除主域名 |
| `cmspro.domainmanager.subdomain.manage` | 子域名管理 |
| `cmspro.domainmanager.subdomain.recycle` | 回收子域名 |
| `cmspro.domainmanager.blacklist.manage` | 黑名单管理 |
| `cmspro.domainmanager.price.manage` | 定价管理 |

---

## 十三、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-07-16 | 初始版本：主域名管理、子域名申请/审核/回收、DNS 解析记录管理、黑名单过滤、溢价/保留定价规则、词库服务、DNSPod 适配器 |
| 1.2.0 | 2026-08-12 | 文档审查更新：补充访问设置、到期回收设置、免费注册/续期年限等配置项；补充子域名续期接口、到期暂停/宽限回收机制；主域名表补充 `remark` 字段；前台公开路由补充 batch-query/settings/suggestions 接口；新增「版本与更新日志」说明 |
| 1.3.0 | 2026-10-19 | 同步应用 v1.3.0：DNS 服务商新增 deSEC（Token 认证、RRset 聚合模型），支持多服务商按主域名并存；新增 `desec_token` 配置项；`dns_records.dns_provider_record_id` 改为字符串类型以兼容 deSEC 记录标识 |
| 1.4.0 | 2026-10-19 | 新增 SubdomainTokenService 与 DesecProvider 令牌方法说明；修正 syncDnsRecordsToProvider() 返回类型与 dns_provider_record_id 字段类型 |