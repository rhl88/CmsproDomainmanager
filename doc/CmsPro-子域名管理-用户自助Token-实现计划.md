# 用户自助受限 API Token 实现计划

> **面向 AI 代理的工作者：** 必需子技能：使用 superpowers:subagent-driven-development（推荐）或 superpowers:executing-plans 逐任务实现此计划。步骤使用复选框（`- [ ]`）语法来跟踪进度。

**目标：** 为 deSEC 服务商下的每个子域名自动签发一枚「受限 API Token」——该 Token 只能读写本子域名（`subname`）下的解析记录，不能操作同一主域名下的其他子域名；申请开通时自动签发，非开通状态时自动吊销，用户可在用户端查看/重新生成，管理员可在后台查看/重置/吊销。

**架构：** 新增独立 `SubdomainTokenService` 负责令牌全生命周期（调用 `DesecProvider` 新增的令牌 API），令牌密钥经 Laravel `Crypt` 加密后落库到新表 `app_cmspro_domainmanager_api_tokens`（每子域名一条）；`DomainManagerService` 收敛并统一「记录归属 zone 定位」逻辑（deSEC 走主 zone + `subname` 模型），并在开通/回收/续期等状态流转点集成签发与吊销。

**技术栈：** PHP 8.1+ / Laravel（CMSPRO v5 应用框架） / deSEC REST API v1 / Laravel Crypt（AES-256-CBC） / PHPUnit

**规格依据：** `app/Apps/CmsproDomainmanager/doc/CmsPro-子域名管理-用户自助Token-设计方案.md`（版本 1.0.0，已批准）

**关键前置约束（硬约束，来自 deSEC 官方文档）：**

1. 受限 Token **必须先创建一条默认策略**（`{"domain":null,"subname":null,"type":null,"perm_write":false}`，返回 201）后，才能创建具体策略（`{"domain":"a.com","subname":"b","type":null,"perm_write":true}`）。
2. 新签发的受限 Token **不得包含 `perm_manage_tokens`**（否则用户可自我解限），因此本功能通过「设置页保存的父级 Token」签发子 Token，父级 Token 必须带 `perm_manage_tokens`。
3. `DELETE auth/tokens/{id}/` 返回 204（不存在也返回 204），天然幂等。
4. `GET auth/tokens/` 返回 200 即视为父级 Token 具备 `perm_manage_tokens`。

**工作区硬约束：** 仅允许改动 `app/Apps/CmsproDomainmanager/`（含 `doc/`、`Tests/`）；本计划**不涉及**任何框架文件（`ServiceProvider.php`、`Install.php`、`routes/`、`config/` 均不改动）；不自动执行 `git commit` / `git push`。

---

## 范围说明（相对设计文档的必要扩展）

设计文档 §4.2 仅提出修正 `DomainManagerService::syncDnsRecordsToProvider()` 一处。经源码复核，「DNSPod 独立 zone 定位逻辑」实际内联在 **6 处**：

| 位置 | 文件 | 行 |
| --- | --- | --- |
| store 同步 | `Controllers/UserApi/DnsRecordApiController.php` | 60-67 |
| update 同步 | `Controllers/UserApi/DnsRecordApiController.php` | 118-153 区间 |
| destroy 同步 | `Controllers/UserApi/DnsRecordApiController.php` | 172-185 区间 |
| syncDnsRecordsToProvider | `Services/DomainManagerService.php` | 299-311 |
| suspend/delete 中的 zone 操作 | `Services/DomainManagerService.php` | 569-571、597-599、656-660 |

同时发现隐患：`suspendDnsProviderDomain()` 在 deSEC 下若调用 `setDomainStatus($subdomain->full_domain, 'DISABLE')` 会定位到不存在的主 zone（静默失败），而 `DesecProvider::setDomainStatus('DISABLE')` 的实现会**清空整个主 zone 的非 NS 记录**，一旦传入主域名将误删同 zone 下其他子域名的记录。因此本计划必须一并修正上述位置（详见任务 6、7）。

除此之外，本计划额外包含：`manifest.json` 版本号升级（1.3.0 → 1.4.0）与三份 `doc/` 文档同步（详见任务 13）。

---

## 文件结构

### 新建（6 个）

| 文件 | 职责 |
| --- | --- |
| `Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php` | 建表 `app_cmspro_domainmanager_api_tokens` |
| `Models/ApiToken.php` | 令牌数据模型（`ApiToken`） |
| `Services/SubdomainTokenService.php` | 令牌全生命周期服务（签发/吊销/查询） |
| `Controllers/UserApi/SubdomainTokenApiController.php` | 用户端令牌查询/生成 API |
| `Controllers/AdminApi/SubdomainTokenApiController.php` | 后台令牌查询/重置/吊销 API |
| `Tests/Feature/SubdomainTokenServiceTest.php` | 令牌服务单元/功能测试 |

### 修改（12 个）

| 文件 | 改动点 |
| --- | --- |
| `Services/DesecProvider.php` | 新增 4 个令牌方法 |
| `Services/DnsProviderFactory.php` | `createDesec()` 由 private 改 public |
| `Services/DomainManagerService.php` | 新增 deSEC 判定/定位/换算/清理方法；修正 `syncDnsRecordsToProvider()`、`suspend/resume/deleteDnsProviderDomain()`；集成签发/吊销 |
| `Controllers/UserApi/DnsRecordApiController.php` | 3 处内联定位逻辑替换为统一方法 |
| `Controllers/AdminApi/SubdomainApiController.php` | `updateStatus()` 增加 1→2 吊销、2→1 重签；`destroy()` 增加吊销兜底 |
| `Controllers/AdminApi/SettingsApiController.php` | `testConnection()` 增加 `perm_manage_tokens` 预检提示 |
| `Routes/user_api.php` | 新增 2 条令牌路由 |
| `Routes/admin_api.php` | 新增 3 条令牌路由 |
| `Views/User/subdomain/dns.blade.php` | 新增「API Token」卡片与交互 |
| `Views/Admin/subdomain/detail.blade.php` | 新增「API Token」区块与交互 |
| `manifest.json` | 版本号 1.3.0 → 1.4.0 |
| `doc/`（使用指南 + 特性清单 + 扩展指南） | 同步文档（含修正 2 处类型不一致） |

### 不改动

`ServiceProvider.php`、`Install.php`、`Migrations/` 下已有文件、`manifest.json` 的菜单/权限/配置项。

---

## 任务 1：创建 api_tokens 数据表迁移

**文件：**
- 创建：`app/Apps/CmsproDomainmanager/Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php`

- [ ] **步骤 1.1：写入迁移文件**

迁移风格对齐既有迁移（`->comment()` 逐列注释 + `timestamp` 时间列 + 末尾 `DB::statement` 表注释 + `down()` 用 `dropIfExists`）。该应用 `Install::runMigrations()` 使用 `glob(__DIR__.'/Migrations/*.php')` 遍历执行，新增文件放入目录即被自动执行，**无需注册**。

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 执行迁移：创建子域名受限 API 令牌表
     */
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_api_tokens')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_api_tokens', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('subdomain_id')->comment('所属子域名ID');
            $table->unsignedBigInteger('user_id')->nullable()->comment('令牌归属用户ID');
            $table->string('provider', 32)->default('desec')->comment('DNS服务商标识');
            $table->string('domain', 255)->comment('主域名（deSEC zone）');
            $table->string('subname', 255)->default('')->comment('子域名前缀（deSEC subname）');
            $table->string('token_id', 64)->nullable()->comment('服务商侧令牌ID');
            $table->string('token_name', 178)->nullable()->comment('服务商侧令牌名称');
            $table->text('token_secret')->nullable()->comment('加密后的令牌密钥');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0=已吊销 1=有效');
            $table->timestamp('last_issued_at')->nullable()->comment('最近签发时间');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('subdomain_id');
            $table->index('user_id');
            $table->index('status');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_api_tokens` COMMENT '子域名受限API令牌表'");
    }

    /**
     * 回滚迁移：删除令牌表
     */
    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_api_tokens');
    }
};
```

- [ ] **步骤 1.2：语法校验**

运行（工作目录 `e:\wwwroot\cmspro\code`）：

```
php -l app/Apps/CmsproDomainmanager/Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php`

---

## 任务 2：创建 ApiToken 模型

**文件：**
- 创建：`app/Apps/CmsproDomainmanager/Models/ApiToken.php`

- [ ] **步骤 2.1：写入模型文件**

时间戳策略与 `Subdomain`/`Domain` 保持一致（`create_time`/`update_time`）。

```php
<?php

namespace App\Apps\CmsproDomainmanager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 子域名受限 API 令牌
 */
class ApiToken extends Model
{
    /** 状态：已吊销 */
    public const STATUS_REVOKED = 0;

    /** 状态：有效 */
    public const STATUS_ACTIVE = 1;

    protected $table = 'app_cmspro_domainmanager_api_tokens';

    protected $primaryKey = 'id';

    public $timestamps = true;

    public const CREATED_AT = 'create_time';
    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'subdomain_id',
        'user_id',
        'provider',
        'domain',
        'subname',
        'token_id',
        'token_name',
        'token_secret',
        'status',
        'last_issued_at',
    ];

    protected $casts = [
        'subdomain_id' => 'integer',
        'user_id' => 'integer',
        'status' => 'integer',
        'last_issued_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * 所属子域名
     */
    public function subdomain(): BelongsTo
    {
        return $this->belongsTo(Subdomain::class, 'subdomain_id');
    }
}
```

- [ ] **步骤 2.2：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Models/ApiToken.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Models/ApiToken.php`

---

## 任务 3：DesecProvider 新增 4 个令牌方法

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Services/DesecProvider.php`

**说明：** 新增方法一律复用已有私有方法 `request(string $method, string $path, ?array $body = null): array`（返回 `[HTTP状态码, 解码数组]`）与 `extractDetail(array $body): string`（注意：`extractDetail` **只接收响应体数组**，不接收状态码）。

- [ ] **步骤 3.1：在 `validateCredentials()` 方法之后插入 4 个方法**

定位锚点：`validateCredentials()` 方法体结束的 `}`（当前文件第 367 行）与其后的 `/ ** 发送 deSEC API 请求 */` 注释块之间。将下面的代码块插入到该位置。

```php
    /**
     * 创建受限令牌（仅返回令牌主体，密钥仅本次返回）
     *
     * @param string $name 令牌名称（最长 178 字符）
     * @return array{id: string, token: string} [令牌ID, 令牌密钥]
     * @throws RuntimeException 创建失败时抛出
     */
    public function createToken(string $name): array
    {
        [$httpCode, $decoded] = $this->request('POST', 'auth/tokens/', ['name' => $name]);

        if ($httpCode !== 201) {
            throw new RuntimeException('deSEC 创建令牌失败：' . $this->extractDetail($decoded));
        }

        $tokenId = (string) ($decoded['id'] ?? '');
        $secret = (string) ($decoded['token'] ?? '');

        if ($tokenId === '' || $secret === '') {
            throw new RuntimeException('deSEC 创建令牌响应缺少 id 或 token 字段');
        }

        return ['id' => $tokenId, 'token' => $secret];
    }

    /**
     * 为令牌创建 RRset 访问策略
     *
     * 注意：deSEC 要求先创建一条默认策略（全部传 null）后，才能创建具体策略。
     *
     * @param string $tokenId 令牌ID
     * @param string|null $domain 主域名（null 表示不限定）
     * @param string|null $subname 子域名前缀（null 表示不限定）
     * @param string|null $type 记录类型（null 表示不限定）
     * @param bool $permWrite 是否允许写操作
     * @throws RuntimeException 创建失败时抛出
     */
    public function createTokenPolicy(
        string $tokenId,
        ?string $domain,
        ?string $subname,
        ?string $type,
        bool $permWrite
    ): void {
        $body = [
            'domain' => $domain,
            'subname' => $subname,
            'type' => $type,
            'perm_write' => $permWrite,
        ];

        [$httpCode, $decoded] = $this->request('POST', 'auth/tokens/' . $tokenId . '/policies/rrsets/', $body);

        if ($httpCode !== 201) {
            throw new RuntimeException('deSEC 创建令牌策略失败：' . $this->extractDetail($decoded));
        }
    }

    /**
     * 删除令牌（幂等：204 或 404 均视为成功）
     *
     * @param string $tokenId 令牌ID
     * @return bool 是否成功
     */
    public function deleteToken(string $tokenId): bool
    {
        try {
            [$httpCode] = $this->request('DELETE', 'auth/tokens/' . $tokenId . '/');

            return $httpCode === 204 || $httpCode === 404;
        } catch (\Throwable $e) {
            Log::warning('deSEC 删除令牌失败', [
                'token_id' => $tokenId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 校验当前 Token 是否具备令牌管理权限（perm_manage_tokens）
     *
     * @return bool 是否具备
     */
    public function hasTokenManagePermission(): bool
    {
        try {
            [$httpCode] = $this->request('GET', 'auth/tokens/');

            return $httpCode === 200;
        } catch (\Throwable) {
            return false;
        }
    }
```

- [ ] **步骤 3.2：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/DesecProvider.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Services/DesecProvider.php`

---

## 任务 4：DnsProviderFactory::createDesec() 改为 public

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Services/DnsProviderFactory.php`

**说明：** `SubdomainTokenService` 默认需要按配置创建 `DesecProvider`（读取设置 `app_cmspro_domainmanager_desec_token`），当前 `createDesec()` 为 `private static`，需改为 `public static`。

- [ ] **步骤 4.1：修改方法可见性**

原代码：

```php
    private static function createDesec(): DesecProvider
```

改为：

```php
    public static function createDesec(): DesecProvider
```

（方法体保持不变。）

- [ ] **步骤 4.2：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/DnsProviderFactory.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Services/DnsProviderFactory.php`

---

## 任务 5：SubdomainTokenService 与测试（TDD）

**文件：**
- 创建：`app/Apps/CmsproDomainmanager/Tests/Feature/SubdomainTokenServiceTest.php`
- 创建：`app/Apps/CmsproDomainmanager/Services/SubdomainTokenService.php`

**说明：** 采用 TDD。`SubdomainTokenService` 构造函数签名为 `__construct(?DesecProvider $provider = null)`——有默认值的参数在 `app(SubdomainTokenService::class)` 解析不到绑定时会回退默认值 `null`，因此线上可正常容器解析，测试可注入 Fake 替身。

- [ ] **步骤 5.1：先写测试文件（此时应因服务类不存在而失败）**

```php
<?php

namespace App\Apps\CmsproDomainmanager\Tests\Feature;

use App\Apps\CmsproDomainmanager\Models\ApiToken;
use App\Apps\CmsproDomainmanager\Models\Domain;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\ServiceProvider;
use App\Apps\CmsproDomainmanager\Services\DesecProvider;
use App\Apps\CmsproDomainmanager\Services\SubdomainTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase as BaseTestCase;

/**
 * 子域名受限 API 令牌服务测试
 *
 * 通过 FakeDesecProvider 替身隔离外部 HTTP 调用；沿用 NotificationTodoTest 的内联引导模式
 * （手动执行应用迁移 + 手动注册 ServiceProvider）。
 */
class SubdomainTokenServiceTest extends BaseTestCase
{
    use RefreshDatabase;

    protected function afterRefreshingDatabase(): void
    {
        $files = glob(__DIR__ . '/../../Migrations/*.php') ?: [];
        sort($files);

        $lastException = null;
        foreach ($files as $file) {
            $migration = require $file;
            if (is_object($migration) && method_exists($migration, 'up')) {
                try {
                    $migration->up();
                } catch (\Throwable $e) {
                    // sqlite 不支持 MySQL 专用语句（ALTER TABLE ... COMMENT 等），容错记录
                    $lastException = $e;
                }
            }
        }

        // 核心表缺失说明真实建表失败，不能静默通过
        $tables = [
            'app_cmspro_domainmanager_domains',
            'app_cmspro_domainmanager_subdomains',
            'app_cmspro_domainmanager_api_tokens',
        ];
        $missing = array_values(array_filter($tables, fn ($t) => ! Schema::hasTable($t)));
        if (! empty($missing)) {
            throw new \RuntimeException(
                'Domainmanager 应用迁移未成功建表，缺失：'.implode(', ', $missing),
                0,
                $lastException
            );
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        // 令牌密钥经 Crypt 加密，phpunit.xml 未配置 APP_KEY，此处注入并重建 encrypter
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');

        if (! $this->app->providerIsLoaded(ServiceProvider::class)) {
            $this->app->register(ServiceProvider::class);
        }
    }

    public function test_issue_creates_token_with_policies(): void
    {
        $provider = new FakeDesecProvider();
        $service = new SubdomainTokenService($provider);
        $subdomain = $this->makeSubdomain();

        $result = $service->issue($subdomain);

        $this->assertSame('secret-1', $result['token']);
        $this->assertSame('cmspro-' . $subdomain->id . '-blog.example.com', $provider->createdNames[0]);

        // 必须先默认策略（全 null、不可写），再具体策略（本 zone + 本 subname、可写）
        $this->assertSame([
            [null, null, null, false],
            ['example.com', 'blog', null, true],
        ], $provider->policies);

        $token = ApiToken::where('subdomain_id', $subdomain->id)->firstOrFail();
        $this->assertSame(ApiToken::STATUS_ACTIVE, $token->status);
        $this->assertSame('tok-1', $token->token_id);
        $this->assertSame('example.com', $token->domain);
        $this->assertSame('blog', $token->subname);
        $this->assertNotSame('secret-1', $token->token_secret);
        $this->assertSame('secret-1', Crypt::decryptString($token->token_secret));
    }

    public function test_issue_rejects_non_desec_provider(): void
    {
        $service = new SubdomainTokenService(new FakeDesecProvider());
        $subdomain = $this->makeSubdomain('blog', 'dnspod');

        $this->expectException(\RuntimeException::class);

        $service->issue($subdomain);
    }

    public function test_issue_cleans_up_token_when_policy_fails(): void
    {
        $provider = new FakeDesecProvider();
        $provider->failPolicy = true;
        $service = new SubdomainTokenService($provider);
        $subdomain = $this->makeSubdomain();

        try {
            $service->issue($subdomain);
            $this->fail('策略创建失败时应抛出异常');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('策略', $e->getMessage());
        }

        // 令牌已尽力回收，且本地不落库
        $this->assertSame(['tok-1'], $provider->deleted);
        $this->assertSame(0, ApiToken::where('subdomain_id', $subdomain->id)->count());
    }

    public function test_issue_revokes_existing_token_before_reissue(): void
    {
        $provider = new FakeDesecProvider();
        $service = new SubdomainTokenService($provider);
        $subdomain = $this->makeSubdomain();

        $service->issue($subdomain);
        $second = $service->issue($subdomain);

        $this->assertSame('secret-2', $second['token']);
        // 旧令牌被吊销，本地仍只有一条记录
        $this->assertSame(['tok-1'], $provider->deleted);
        $this->assertSame(1, ApiToken::where('subdomain_id', $subdomain->id)->count());

        $token = ApiToken::where('subdomain_id', $subdomain->id)->firstOrFail();
        $this->assertSame('tok-2', $token->token_id);
        $this->assertSame('secret-2', Crypt::decryptString($token->token_secret));
    }

    public function test_revoke_marks_token_revoked_and_is_idempotent(): void
    {
        $provider = new FakeDesecProvider();
        $service = new SubdomainTokenService($provider);
        $subdomain = $this->makeSubdomain();

        $service->issue($subdomain);

        $this->assertTrue($service->revoke($subdomain));
        $this->assertTrue($service->revoke($subdomain));

        $token = ApiToken::where('subdomain_id', $subdomain->id)->firstOrFail();
        $this->assertSame(ApiToken::STATUS_REVOKED, $token->status);
        $this->assertNull($token->token_secret);
        // deleteToken 幂等，两次均调用
        $this->assertSame(['tok-1', 'tok-1'], $provider->deleted);
    }

    public function test_get_returns_empty_when_not_issued(): void
    {
        $service = new SubdomainTokenService(new FakeDesecProvider());
        $subdomain = $this->makeSubdomain();

        $info = $service->get($subdomain);

        $this->assertSame(ApiToken::STATUS_REVOKED, $info['status']);
        $this->assertNull($info['secret']);
    }

    /**
     * 构造 deSEC 子域名（含主域名）
     */
    private function makeSubdomain(string $prefix = 'blog', string $provider = 'desec'): Subdomain
    {
        $domain = Domain::create([
            'domain' => 'example.com',
            'status' => 1,
            'dns_provider' => $provider,
        ]);

        return Subdomain::create([
            'domain_id' => $domain->id,
            'prefix' => $prefix,
            'full_domain' => $prefix . '.example.com',
            'user_id' => 1,
            'status' => 1,
        ]);
    }
}

/**
 * deSEC Provider 测试替身：记录调用并可按需模拟失败
 */
class FakeDesecProvider extends DesecProvider
{
    /** @var string[] 创建过的令牌名称 */
    public array $createdNames = [];

    /** @var array<int, array> 创建过的策略 [domain, subname, type, perm_write] */
    public array $policies = [];

    /** @var string[] 删除过的令牌ID */
    public array $deleted = [];

    public bool $hasManagePermission = true;

    public bool $failPolicy = false;

    private int $sequence = 0;

    public function __construct()
    {
        parent::__construct('fake-parent-token');
    }

    public function createToken(string $name): array
    {
        $this->createdNames[] = $name;
        $this->sequence++;

        return ['id' => 'tok-' . $this->sequence, 'token' => 'secret-' . $this->sequence];
    }

    public function createTokenPolicy(
        string $tokenId,
        ?string $domain,
        ?string $subname,
        ?string $type,
        bool $permWrite
    ): void {
        if ($this->failPolicy) {
            throw new \RuntimeException('deSEC 创建令牌策略失败：模拟失败');
        }

        $this->policies[] = [$domain, $subname, $type, $permWrite];
    }

    public function deleteToken(string $tokenId): bool
    {
        $this->deleted[] = $tokenId;

        return true;
    }

    public function hasTokenManagePermission(): bool
    {
        return $this->hasManagePermission;
    }
}
```

- [ ] **步骤 5.2：运行测试确认失败（红）**

```
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/SubdomainTokenServiceTest.php
```

预期输出：出现 `Error: Class "App\Apps\CmsproDomainmanager\Services\SubdomainTokenService" not found`（或 `Failed asserting`），测试未通过。

- [ ] **步骤 5.3：实现 SubdomainTokenService**

创建 `app/Apps/CmsproDomainmanager/Services/SubdomainTokenService.php`：

```php
<?php

namespace App\Apps\CmsproDomainmanager\Services;

use App\Apps\CmsproDomainmanager\Models\ApiToken;
use App\Apps\CmsproDomainmanager\Models\Subdomain;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 子域名受限 API 令牌服务
 *
 * 仅支持 deSEC：为子域名签发只能读写自身 subname 的受限令牌，
 * 父级 Token 取自设置项 app_cmspro_domainmanager_desec_token（必须带 perm_manage_tokens）。
 */
class SubdomainTokenService
{
    /** deSEC 令牌名称最大长度 */
    private const TOKEN_NAME_MAX_LENGTH = 178;

    /** deSEC 服务商标识 */
    private const PROVIDER_DESEC = 'desec';

    /** 可注入的 Provider（测试替身注入点；为 null 时按配置创建） */
    private ?DesecProvider $provider;

    public function __construct(?DesecProvider $provider = null)
    {
        $this->provider = $provider;
    }

    /**
     * 判断子域名是否支持签发受限令牌
     */
    public function supports(Subdomain $subdomain): bool
    {
        $domain = $subdomain->domain;

        return $domain !== null && $domain->dns_provider === self::PROVIDER_DESEC;
    }

    /**
     * 为子域名签发受限令牌（重复签发时先吊销旧令牌）
     *
     * @return array{token: string, name: string} [令牌密钥明文, 令牌名称]
     * @throws RuntimeException 签发失败时抛出
     */
    public function issue(Subdomain $subdomain): array
    {
        if (! $this->supports($subdomain)) {
            throw new RuntimeException('当前子域名不支持自助 API 令牌（仅 deSEC）');
        }

        // 先吊销可能存在的旧令牌，避免残留有效凭证
        if (! $this->revoke($subdomain)) {
            throw new RuntimeException('原令牌吊销失败，无法重新签发');
        }

        $provider = $this->provider();
        $zone = $subdomain->domain->domain;
        $subname = $subdomain->prefix;
        $tokenName = $this->buildTokenName($subdomain);

        // 1. 创建令牌主体（密钥仅本次返回）
        $created = $provider->createToken($tokenName);
        $tokenId = $created['id'];
        $secret = $created['token'];

        try {
            // 2. 必须先创建默认策略（不授权），再创建具体策略（本 zone + 本 subname + 可写）
            $provider->createTokenPolicy($tokenId, null, null, null, false);
            $provider->createTokenPolicy($tokenId, $zone, $subname, null, true);
        } catch (\Throwable $e) {
            // 策略创建失败时尽力回收已创建的令牌，避免残留
            $provider->deleteToken($tokenId);

            throw $e;
        }

        // 3. 加密存储（每子域名一条，重复签发则覆盖）
        DB::transaction(function () use ($subdomain, $zone, $subname, $tokenId, $tokenName, $secret) {
            ApiToken::updateOrCreate(
                ['subdomain_id' => $subdomain->id],
                [
                    'user_id' => $subdomain->user_id,
                    'provider' => self::PROVIDER_DESEC,
                    'domain' => $zone,
                    'subname' => $subname,
                    'token_id' => $tokenId,
                    'token_name' => $tokenName,
                    'token_secret' => Crypt::encryptString($secret),
                    'status' => ApiToken::STATUS_ACTIVE,
                    'last_issued_at' => date('Y-m-d H:i:s'),
                ]
            );
        });

        return ['token' => $secret, 'name' => $tokenName];
    }

    /**
     * 吊销子域名令牌（幂等：无记录时直接成功）
     *
     * @return bool 是否成功
     */
    public function revoke(Subdomain $subdomain): bool
    {
        $token = ApiToken::where('subdomain_id', $subdomain->id)->first();

        if (! $token) {
            return true;
        }

        if ($token->token_id && ! $this->provider()->deleteToken($token->token_id)) {
            Log::warning('deSEC 令牌吊销失败', [
                'subdomain_id' => $subdomain->id,
                'token_id' => $token->token_id,
            ]);

            return false;
        }

        $token->update([
            'status' => ApiToken::STATUS_REVOKED,
            'token_secret' => null,
        ]);

        return true;
    }

    /**
     * 获取子域名令牌展示信息
     *
     * @return array{status: int, token_id: string|null, token_name: string|null, secret: string|null, last_issued_at: string|null, created_at: string|null}
     */
    public function get(Subdomain $subdomain): array
    {
        $token = ApiToken::where('subdomain_id', $subdomain->id)->first();

        if (! $token) {
            return [
                'status' => ApiToken::STATUS_REVOKED,
                'token_id' => null,
                'token_name' => null,
                'secret' => null,
                'last_issued_at' => null,
                'created_at' => null,
            ];
        }

        $secret = null;
        if ($token->token_secret) {
            try {
                $secret = Crypt::decryptString($token->token_secret);
            } catch (\Throwable $e) {
                Log::warning('令牌密钥解密失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'status' => $token->status,
            'token_id' => $token->token_id,
            'token_name' => $token->token_name,
            'secret' => $secret,
            'last_issued_at' => $token->last_issued_at?->format('Y-m-d H:i:s'),
            'created_at' => $token->create_time?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * 获取 deSEC Provider（未注入时按设置项创建）
     */
    private function provider(): DesecProvider
    {
        return $this->provider ?? DnsProviderFactory::createDesec();
    }

    /**
     * 构造 deSEC 令牌名称（截断至长度上限）
     */
    private function buildTokenName(Subdomain $subdomain): string
    {
        return mb_substr('cmspro-' . $subdomain->id . '-' . $subdomain->full_domain, 0, self::TOKEN_NAME_MAX_LENGTH);
    }
}
```

- [ ] **步骤 5.4：运行测试确认通过（绿）**

```
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/SubdomainTokenServiceTest.php
```

预期输出：`OK (6 tests, ...)`（或 `Tests: 6, Assertions: ..., Failures: 0`）。

- [ ] **步骤 5.5：回归既有测试，确认未破坏**

```
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/NotificationTodoTest.php
```

预期输出：`OK (1 test, ...)`。

---

## 任务 6：DomainManagerService 统一 deSEC 记录定位模型

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Services/DomainManagerService.php`

**说明：** 本任务只做「定位模型统一」，不涉及签发/吊销集成（后者在任务 8）。改动 4 处：

1. 新增 6 个方法（`isDesec`、`resolveRecordZoneName`、`resolveRecordName`、`ensureSubdomainSynced`、`purgeSubdomainRecordsInMainZone`、`belongsToSubdomain`）与 2 个令牌集成方法（`issueSubdomainToken`、`revokeSubdomainToken`）。
2. `syncSubdomainToProviderWithNs()` 开头加 deSEC 分支（一处改动即让所有开通路径自动正确）。
3. `syncDnsRecordsToProvider()` 修正 zone 与记录名。
4. `suspendDnsProviderDomain()` / `resumeDnsProviderDomain()` / `deleteDnsProviderDomain()` 各加 deSEC 分支。

- [ ] **步骤 6.1：新增方法（插入到 `syncSubdomainToProvider()` 方法结束的 `}` 之后、`syncDnsRecordsToProvider()` 注释块之前）**

```php
    /**
     * 判断子域名是否使用 deSEC 服务商
     */
    public function isDesec(Subdomain $subdomain): bool
    {
        return $subdomain->domain !== null && $subdomain->domain->dns_provider === 'desec';
    }

    /**
     * 解析 DNS 记录所属的 zone 名称
     * deSEC 为单 zone 模型（主域名），其余服务商为子域名独立域名或主域名
     */
    public function resolveRecordZoneName(Subdomain $subdomain): string
    {
        if ($this->isDesec($subdomain)) {
            return $subdomain->domain->domain;
        }

        return $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
    }

    /**
     * 将用户输入的记录名换算为服务商侧记录名
     * deSEC 单 zone 模型下，子域名记录需带前缀（如用户输入 www → www.blog；@ 或空 → blog）
     */
    public function resolveRecordName(Subdomain $subdomain, string $name): string
    {
        if (! $this->isDesec($subdomain)) {
            return $name;
        }

        $prefix = $subdomain->prefix;
        if ($name === '' || $name === '@') {
            return $prefix;
        }

        return $name . '.' . $prefix;
    }

    /**
     * 确保子域名已在 DNS 服务商侧就绪，返回刷新后的实例
     */
    public function ensureSubdomainSynced(Subdomain $subdomain): Subdomain
    {
        if ($this->isDesec($subdomain)) {
            $this->syncSubdomainToProvider($subdomain);

            return $subdomain->fresh();
        }

        if (! $subdomain->dns_provider_domain_id) {
            $this->syncSubdomainToProviderWithNs($subdomain);

            return $subdomain->fresh();
        }

        return $subdomain;
    }

    /**
     * deSEC 单 zone 模型下，清除子域名在主 zone 内的全部记录
     */
    private function purgeSubdomainRecordsInMainZone(Subdomain $subdomain): void
    {
        $domain = $subdomain->domain;
        if (! $domain) {
            return;
        }

        $provider = DnsProviderFactory::createByName($domain->dns_provider);
        $rrsets = $provider->getRecords($domain->domain);
        $prefix = $subdomain->prefix;

        foreach ($rrsets['records'] ?? [] as $record) {
            if (! $this->belongsToSubdomain($record['name'] ?? '', $prefix)) {
                continue;
            }

            try {
                $provider->deleteRecord(
                    $domain->domain,
                    $record['record_id'],
                    $record['value'] ?? null,
                    $record['priority'] ?? null
                );
            } catch (\Throwable $e) {
                Log::warning('deSEC 清除子域名记录失败', [
                    'subdomain_id' => $subdomain->id,
                    'record_id' => $record['record_id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 判断 deSEC 记录名是否属于指定子域名前缀（含默认记录与前缀下的子记录）
     */
    private function belongsToSubdomain(string $recordName, string $prefix): bool
    {
        if ($recordName === '' || $recordName === '@') {
            return false;
        }

        return $recordName === $prefix || str_ends_with($recordName, '.' . $prefix);
    }

    /**
     * 签发子域名受限令牌（失败仅记日志，不影响主流程）
     */
    public function issueSubdomainToken(Subdomain $subdomain): void
    {
        if (! $this->isDesec($subdomain)) {
            return;
        }

        try {
            app(SubdomainTokenService::class)->issue($subdomain);
        } catch (\Throwable $e) {
            Log::error('签发子域名 API 令牌失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 吊销子域名受限令牌（失败仅记日志，不影响主流程）
     */
    public function revokeSubdomainToken(Subdomain $subdomain): void
    {
        try {
            app(SubdomainTokenService::class)->revoke($subdomain);
        } catch (\Throwable $e) {
            Log::error('吊销子域名 API 令牌失败', [
                'subdomain_id' => $subdomain->id,
                'full_domain' => $subdomain->full_domain,
                'error' => $e->getMessage(),
            ]);
        }
    }
```

- [ ] **步骤 6.2：`syncSubdomainToProviderWithNs()` 开头加 deSEC 分支**

在 `public function syncSubdomainToProviderWithNs(Subdomain $subdomain): void` 的 `{` 之后插入：

```php
        // deSEC 采用单 zone 模型（子域名为主 zone 下的记录），不走 NS 委派 + 独立域名流程
        if ($this->isDesec($subdomain)) {
            $this->syncSubdomainToProvider($subdomain);

            return;
        }

```

- [ ] **步骤 6.3：修正 `syncDnsRecordsToProvider()`**

将方法体中的「同步判断 + zone 解析」部分：

```php
        // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
        if (!$subdomain->dns_provider_domain_id) {
            $this->syncSubdomainToProviderWithNs($subdomain);
            $subdomain = $subdomain->fresh();
        }

        // 确定域名：子域名作为独立域名添加则用 full_domain，否则用主域名
        $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $domain->domain;
```

替换为：

```php
        $isDesec = $this->isDesec($subdomain);

        // 非 deSEC：子域名尚未作为独立域名添加时先同步（deSEC 走单 zone 模型，无需独立域名）
        if (! $isDesec && ! $subdomain->dns_provider_domain_id) {
            $this->syncSubdomainToProviderWithNs($subdomain);
            $subdomain = $subdomain->fresh();
            $domain = $subdomain->domain;
        }

        // 确定 zone：deSEC 为主域名，其余服务商在子域名独立域名添加后用 full_domain
        $domainName = $this->resolveRecordZoneName($subdomain);
```

再将循环内的记录名改为换算后的名字：在 `foreach ($records as $record) {` 之后、`try {` 之前插入：

```php
            $recordName = $this->resolveRecordName($subdomain, $record->name);
```

并将 `updateRecord(...)` 的第 3 个实参 `$record->name` 与 `addRecord(...)` 的第 2 个实参 `$record->name` 均改为 `$recordName`。

- [ ] **步骤 6.4：修正 `suspendDnsProviderDomain()`**

将：

```php
            // 如果子域名在DNS服务商侧作为独立域名存在，暂停该域名
            if ($subdomain->dns_provider_domain_id) {
                $provider->setDomainStatus($subdomain->full_domain, 'DISABLE');
            }
```

替换为：

```php
            if ($this->isDesec($subdomain)) {
                // deSEC 单 zone 模型：仅清除本子域名记录，避免 setDomainStatus 清空整个主 zone
                $this->purgeSubdomainRecordsInMainZone($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，暂停该域名
                $provider->setDomainStatus($subdomain->full_domain, 'DISABLE');
            }
```

并在同一 `try` 块内 `$subdomain->update(['dns_provider_status' => 'DISABLE']);` 之后插入：

```php
            // 非开通状态：吊销子域名令牌
            $this->revokeSubdomainToken($subdomain);
```

- [ ] **步骤 6.5：修正 `resumeDnsProviderDomain()`**

将：

```php
            // 如果子域名在DNS服务商侧作为独立域名存在，恢复该域名
            if ($subdomain->dns_provider_domain_id) {
                $provider->setDomainStatus($subdomain->full_domain, 'ENABLE');
            }
```

替换为：

```php
            if ($this->isDesec($subdomain)) {
                // deSEC：重写子域名默认记录（解析记录在下方统一同步）
                $this->syncSubdomainToProvider($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，恢复该域名
                $provider->setDomainStatus($subdomain->full_domain, 'ENABLE');
            }
```

- [ ] **步骤 6.6：修正 `deleteDnsProviderDomain()`**

将：

```php
            // 如果子域名在DNS服务商侧作为独立域名存在，删除它
            if ($subdomain->dns_provider_domain_id) {
                $provider->deleteDomain($subdomain->full_domain);
            } elseif ($subdomain->dns_provider_subdomain_id) {
                // 如果子域名只是主域名下的一条记录，删除该记录
                $provider->deleteRecord($domain->domain, $subdomain->dns_provider_subdomain_id);
            }
```

替换为：

```php
            if ($this->isDesec($subdomain)) {
                // deSEC 单 zone 模型：清除本子域名在主 zone 内的全部记录
                $this->purgeSubdomainRecordsInMainZone($subdomain);
            } elseif ($subdomain->dns_provider_domain_id) {
                // 如果子域名在DNS服务商侧作为独立域名存在，删除它
                $provider->deleteDomain($subdomain->full_domain);
            } elseif ($subdomain->dns_provider_subdomain_id) {
                // 如果子域名只是主域名下的一条记录，删除该记录
                $provider->deleteRecord($domain->domain, $subdomain->dns_provider_subdomain_id);
            }
```

- [ ] **步骤 6.7：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/DomainManagerService.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Services/DomainManagerService.php`

---

## 任务 7：DnsRecordApiController 复用统一方法

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Controllers/UserApi/DnsRecordApiController.php`

**说明：** 文件中 3 处内联的「DNSPod 独立 zone 定位」逻辑统一替换为任务 6 的方法；`deSEC` 记录名同时做 `subname` 换算。

- [ ] **步骤 7.1：替换 `store()` 中的同步块**

将（第 60-81 行区间）：

```php
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh(); // 重新加载以获取 dns_provider_domain_id
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                $result = $provider->addRecord(
                    $domainName,
                    $record->name,
                    $record->record_type,
                    $record->value,
                    $record->ttl,
                    $record->priority
                );
```

替换为：

```php
            // 确保子域名已就绪，并解析记录归属 zone 与记录名（deSEC 单 zone 模型由服务层统一处理）
            $subdomain = $this->domainManager->ensureSubdomainSynced($subdomain);
            $domainName = $this->domainManager->resolveRecordZoneName($subdomain);
            $recordName = $this->domainManager->resolveRecordName($subdomain, $record->name);
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                $result = $provider->addRecord(
                    $domainName,
                    $recordName,
                    $record->record_type,
                    $record->value,
                    $record->ttl,
                    $record->priority
                );
```

- [ ] **步骤 7.2：替换 `update()` 中的同步块**

将（第 119-148 行区间）：

```php
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh();
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                if ($record->dns_provider_record_id) {
                    $provider->updateRecord(
                        $domainName,
                        $record->dns_provider_record_id,
                        $record->name,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority,
                        $originalValue,
                        $originalPriority
                    );
                } else {
                    $result = $provider->addRecord(
                        $domainName,
                        $record->name,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority
                    );
```

替换为：

```php
            // 确保子域名已就绪，并解析记录归属 zone 与记录名
            $subdomain = $this->domainManager->ensureSubdomainSynced($subdomain);
            $domainName = $this->domainManager->resolveRecordZoneName($subdomain);
            $recordName = $this->domainManager->resolveRecordName($subdomain, $record->name);
            if ($domainName) {
                $provider = \App\Apps\CmsproDomainmanager\Services\DnsProviderFactory::createByName($subdomain->domain->dns_provider);
                if ($record->dns_provider_record_id) {
                    $provider->updateRecord(
                        $domainName,
                        $record->dns_provider_record_id,
                        $recordName,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority,
                        $originalValue,
                        $originalPriority
                    );
                } else {
                    $result = $provider->addRecord(
                        $domainName,
                        $recordName,
                        $record->record_type,
                        $record->value,
                        $record->ttl,
                        $record->priority
                    );
```

- [ ] **步骤 7.3：替换 `destroy()` 中的同步块**

将（第 174-180 行区间）：

```php
            // 如果子域名尚未在 DNSPod 中作为独立域名添加，先同步
            if (!$subdomain->dns_provider_domain_id) {
                $this->domainManager->syncSubdomainToProviderWithNs($subdomain);
                $subdomain = $subdomain->fresh();
            }

            $domainName = $subdomain->dns_provider_domain_id ? $subdomain->full_domain : $subdomain->domain->domain;
```

替换为：

```php
            // 确保子域名已就绪，并解析记录归属 zone（删除按 record_id 定位，无需记录名换算）
            $subdomain = $this->domainManager->ensureSubdomainSynced($subdomain);
            $domainName = $this->domainManager->resolveRecordZoneName($subdomain);
```

- [ ] **步骤 7.4：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Controllers/UserApi/DnsRecordApiController.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Controllers/UserApi/DnsRecordApiController.php`

---

## 任务 8：集成签发/吊销时机

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Services/DomainManagerService.php`
- 修改：`app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainApiController.php`

- [ ] **步骤 8.1：`applySubdomain()` 开通后签发**

将（第 182-191 行）：

```php
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
```

替换为：

```php
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // 开通后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain);
        }
```

- [ ] **步骤 8.2：`approveSubdomain()` 通过后签发**

将：

```php
        try {
            $this->syncSubdomainToProviderWithNs($subdomain);
        } catch (\Throwable $e) {
            Log::error('同步子域名到DNS服务商失败', [
                'subdomain_id' => $subdomain->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $subdomain;
```

替换为：

```php
        try {
            $this->syncSubdomainToProviderWithNs($subdomain);
        } catch (\Throwable $e) {
            Log::error('同步子域名到DNS服务商失败', [
                'subdomain_id' => $subdomain->id,
                'error' => $e->getMessage(),
            ]);
        }

        // 审核通过后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
        $this->issueSubdomainToken($subdomain->fresh());

        return $subdomain;
```

- [ ] **步骤 8.3：`applySubdomainWithPayment()` 开通后签发**

将（第 793-803 行）：

```php
        // 自动开通：同步到 DNS 服务商
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
```

替换为：

```php
        // 自动开通：同步到 DNS 服务商
        if ($status === 1) {
            try {
                $this->syncSubdomainToProviderWithNs($subdomain);
            } catch (\Throwable $e) {
                Log::error('同步子域名到DNS服务商失败', [
                    'subdomain_id' => $subdomain->id,
                    'error' => $e->getMessage(),
                ]);
            }

            // 开通后自动签发受限 API 令牌（仅 deSEC，内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain);
        }
```

- [ ] **步骤 8.4：`recycleSubdomain()` 回收后吊销**

将：

```php
        // 更新状态为已回收
        $subdomain->update([
            'status' => 3,
            'user_id' => null,
        ]);

        // 更新主域名计数
        Domain::where('id', $subdomain->domain_id)->decrement('apply_count');

        return true;
```

替换为：

```php
        // 更新状态为已回收
        $subdomain->update([
            'status' => 3,
            'user_id' => null,
        ]);

        // 更新主域名计数
        Domain::where('id', $subdomain->domain_id)->decrement('apply_count');

        // 非开通状态：吊销子域名令牌（内部容错不影响主流程）
        $this->revokeSubdomainToken($subdomain);

        return true;
```

- [ ] **步骤 8.5：`recycleSubdomainWithDns()` 事务外吊销**

将：

```php
        DB::transaction(function () use ($subdomain) {
            // 清空本地 DNS 记录
            DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 在DNS服务商侧删除子域名（作为独立域名）
            $this->deleteDnsProviderDomain($subdomain);

            // 更新状态为已回收
            $subdomain->update([
                'status' => 3,
                'user_id' => null,
                'dns_provider_subdomain_id' => null,
                'dns_provider_domain_id' => null,
                'dns_provider_status' => null,
            ]);

            // 更新主域名计数
            Domain::where('id', $subdomain->domain_id)->decrement('apply_count');
        });
    }
```

替换为：

```php
        DB::transaction(function () use ($subdomain) {
            // 清空本地 DNS 记录
            DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 在DNS服务商侧删除子域名（作为独立域名）
            $this->deleteDnsProviderDomain($subdomain);

            // 更新状态为已回收
            $subdomain->update([
                'status' => 3,
                'user_id' => null,
                'dns_provider_subdomain_id' => null,
                'dns_provider_domain_id' => null,
                'dns_provider_status' => null,
            ]);

            // 更新主域名计数
            Domain::where('id', $subdomain->domain_id)->decrement('apply_count');
        });

        // 事务提交后吊销令牌（涉及外部 HTTP 调用，避免长事务）
        $this->revokeSubdomainToken($subdomain);
    }
```

- [ ] **步骤 8.6：后台 `updateStatus()` 增加 1→2 吊销、2→1 重签**

将（`app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainApiController.php` 第 61-70 行）：

```php
        $subdomain = Subdomain::findOrFail($id);
        $oldStatus = $subdomain->status;
        $subdomain->update(['status' => $request->status]);

        // 如果是审核通过（从待审核到已开通）
        if ($oldStatus === 0 && $request->status == 1) {
            $this->domainManager->approveSubdomain($id);
        }

        return ApiResponse::success($subdomain, '状态更新成功');
```

替换为：

```php
        $subdomain = Subdomain::findOrFail($id);
        $oldStatus = $subdomain->status;
        $subdomain->update(['status' => $request->status]);

        // 如果是审核通过（从待审核到已开通）
        if ($oldStatus === 0 && $request->status == 1) {
            $this->domainManager->approveSubdomain($id);
        } elseif ($oldStatus === 1 && $request->status == 2) {
            // 从已开通改为已禁用：吊销子域名令牌
            $this->domainManager->revokeSubdomainToken($subdomain);
        } elseif ($oldStatus === 2 && $request->status == 1) {
            // 从已禁用恢复为已开通：重新签发子域名令牌（DNS 解析恢复沿用续期流程）
            $this->domainManager->issueSubdomainToken($subdomain->fresh());
        }

        return ApiResponse::success($subdomain, '状态更新成功');
```

- [ ] **步骤 8.7：后台 `destroy()` 增加吊销兜底**

将（第 152-156 行）：

```php
            // 删除关联的本地 DNS 记录
            \App\Apps\CmsproDomainmanager\Models\DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 删除子域名记录
            $subdomain->delete();
```

替换为：

```php
            // 吊销子域名令牌（幂等兜底；已由回收流程吊销的此处无副作用）
            $this->domainManager->revokeSubdomainToken($subdomain);

            // 删除关联的本地 DNS 记录
            \App\Apps\CmsproDomainmanager\Models\DnsRecord::where('subdomain_id', $subdomain->id)->delete();

            // 删除子域名记录
            $subdomain->delete();
```

- [ ] **步骤 8.8：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/DomainManagerService.php
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainApiController.php
```

预期输出：两条均 `No syntax errors detected in ...`

- [ ] **步骤 8.9：回归令牌服务测试**

```
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/SubdomainTokenServiceTest.php
```

预期输出：`OK (6 tests, ...)`。

---

## 任务 9：renewSubdomain 恢复后重新签发

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Services/DomainManagerService.php`

- [ ] **步骤 9.1：恢复解析后签发令牌**

将（第 886-896 行）：

```php
        if ($wasSuspended) {
            try {
                $this->resumeDnsProviderDomain($subdomain->fresh());
            } catch (\Throwable $e) {
                Log::warning('续期后恢复DNS解析失败', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
            }
        }
```

替换为：

```php
        if ($wasSuspended) {
            try {
                $this->resumeDnsProviderDomain($subdomain->fresh());
            } catch (\Throwable $e) {
                Log::warning('续期后恢复DNS解析失败', [
                    'subdomain_id' => $subdomain->id,
                    'full_domain' => $subdomain->full_domain,
                    'error' => $e->getMessage(),
                ]);
            }

            // 恢复开通后重新签发受限 API 令牌（内部容错不影响主流程）
            $this->issueSubdomainToken($subdomain->fresh());
        }
```

- [ ] **步骤 9.2：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/DomainManagerService.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Services/DomainManagerService.php`

---

## 任务 10：设置页 testConnection 增加 perm_manage_tokens 预检

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/Controllers/AdminApi/SettingsApiController.php`

**说明：** 父级 deSEC Token 必须带 `perm_manage_tokens` 才能创建令牌与策略，否则签发接口返回 `403`。设置页「测试连接」在凭据校验通过后追加该权限预检，把 deSEC 侧的 403 前置为可读提示（设计文档 §4.7）。

- [ ] **步骤 10.1：补充 use 引入**

在文件顶部 use 区（第 5 行 `use App\Apps\CmsproDomainmanager\Services\DnsProviderFactory;` 之后）新增一行：

```php
use App\Apps\CmsproDomainmanager\Services\DesecProvider;
```

- [ ] **步骤 10.2：改造 testConnection()**

将（第 135-149 行）：

```php
    public function testConnection(Request $request)
    {
        $providerType = $request->input('dns_provider_type', 'dnspod');

        try {
            $provider = DnsProviderFactory::createByName($providerType);
            $result = $provider->validateCredentials();
            if ($result) {
                return ApiResponse::success(null, '连接成功');
            }
            return ApiResponse::error(400, '连接失败，请检查 API 密钥配置');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '连接失败: ' . $e->getMessage());
        }
    }
```

替换为：

```php
    public function testConnection(Request $request)
    {
        $providerType = $request->input('dns_provider_type', 'dnspod');

        try {
            $provider = DnsProviderFactory::createByName($providerType);
            $result = $provider->validateCredentials();
            if (! $result) {
                return ApiResponse::error(400, '连接失败，请检查 API 密钥配置');
            }

            // deSEC 附加预检：父级 Token 必须带 perm_manage_tokens，否则用户自助 Token 无法签发
            if ($provider instanceof DesecProvider && ! $provider->hasTokenManagePermission()) {
                return ApiResponse::error(400, '连接成功，但当前 Token 缺少令牌管理权限（perm_manage_tokens），用户自助 Token 将无法自动签发');
            }

            return ApiResponse::success(null, '连接成功');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '连接失败: ' . $e->getMessage());
        }
    }
```

- [ ] **步骤 10.3：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SettingsApiController.php
```

预期输出：`No syntax errors detected in app/Apps/CmsproDomainmanager/Controllers/AdminApi/SettingsApiController.php`

---

## 任务 11：用户端令牌 API 与视图

**文件：**
- 创建：`app/Apps/CmsproDomainmanager/Controllers/UserApi/SubdomainTokenApiController.php`
- 修改：`app/Apps/CmsproDomainmanager/Routes/user_api.php`
- 修改：`app/Apps/CmsproDomainmanager/Views/User/subdomain/dns.blade.php`

**说明：** 提供用户端「查询令牌」与「生成/重新生成令牌」两个接口。视图侧新增 `#apiTokenCard` 卡片，默认隐藏；页面加载时调用查询接口，仅当返回成功（即该子域名为 deSEC）时才显示，从而「非 deSEC 子域名不渲染该区块」（设计文档 §4.5）。视图渲染控制器 [`DnsRecordController`](file:///e:/wwwroot/cmspro/code/app/Apps/CmsproDomainmanager/Controllers/User/DnsRecordController.php) **无需改动**。

- [ ] **步骤 11.1：创建用户端令牌控制器**

创建 `app/Apps/CmsproDomainmanager/Controllers/UserApi/SubdomainTokenApiController.php`：

```php
<?php

namespace App\Apps\CmsproDomainmanager\Controllers\UserApi;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\SubdomainTokenService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;

/**
 * 用户端子域名受限 API 令牌接口
 *
 * 仅 deSEC 子域名可用；令牌只能读写自身 subname，供 DDNS 客户端使用。
 */
class SubdomainTokenApiController extends Controller
{
    private SubdomainTokenService $tokenService;

    public function __construct(SubdomainTokenService $tokenService)
    {
        $this->tokenService = $tokenService;
    }

    /**
     * 查询当前用户某子域名的令牌信息
     */
    public function show($subdomainId)
    {
        $subdomain = $this->findOwnedSubdomain($subdomainId);
        if (! $subdomain) {
            return ApiResponse::error(404, '子域名不存在');
        }

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        return ApiResponse::success($this->tokenService->get($subdomain));
    }

    /**
     * 生成（或重新生成）当前用户某子域名的令牌
     */
    public function generate($subdomainId)
    {
        $subdomain = $this->findOwnedSubdomain($subdomainId);
        if (! $subdomain) {
            return ApiResponse::error(404, '子域名不存在');
        }

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        if ((int) $subdomain->status !== 1) {
            return ApiResponse::error(400, '仅已开通的子域名可生成 API 令牌');
        }

        try {
            $result = $this->tokenService->issue($subdomain);

            return ApiResponse::success([
                'secret' => $result['token'],
                'token_name' => $result['name'],
            ], '令牌生成成功，请立即妥善保存');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌生成失败：' . $e->getMessage());
        }
    }

    /**
     * 查询当前用户名下的指定子域名（含主域名）
     */
    private function findOwnedSubdomain($subdomainId): ?Subdomain
    {
        return Subdomain::with('domain')
            ->where('user_id', auth('web')->id())
            ->find($subdomainId);
    }
}
```

- [ ] **步骤 11.2：注册用户端路由**

将 `app/Apps/CmsproDomainmanager/Routes/user_api.php` 顶部 use 区：

```php
use App\Apps\CmsproDomainmanager\Controllers\UserApi\SubdomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\UserApi\DnsRecordApiController;
use Illuminate\Support\Facades\Route;
```

改为（新增一行 use）：

```php
use App\Apps\CmsproDomainmanager\Controllers\UserApi\SubdomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\UserApi\DnsRecordApiController;
use App\Apps\CmsproDomainmanager\Controllers\UserApi\SubdomainTokenApiController;
use Illuminate\Support\Facades\Route;
```

并在文件末尾追加 2 条路由：

```php
// API Token（受限令牌，仅 deSEC）
Route::get('/subdomains/{subdomainId}/api-token', [SubdomainTokenApiController::class, 'show']);
Route::post('/subdomains/{subdomainId}/api-token', [SubdomainTokenApiController::class, 'generate']);
```

- [ ] **步骤 11.3：视图新增「API Token」卡片**

在 `app/Apps/CmsproDomainmanager/Views/User/subdomain/dns.blade.php` 中，将（第 42-49 行）：

```
    {{-- DNS 记录表格卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="dns-table" lay-filter="dns-table"></table>
        </div>
    </div>

    @verbatim
```

替换为（在 DNS 记录卡与 `@verbatim` 之间插入令牌卡）：

```
    {{-- DNS 记录表格卡 --}}
    <div class="layui-card">
        <div class="layui-card-body">
            <table id="dns-table" lay-filter="dns-table"></table>
        </div>
    </div>

    {{-- API Token 卡片（仅 deSEC 子域名显示，默认隐藏） --}}
    <div class="layui-card" id="apiTokenCard" style="display:none;">
        <div class="layui-card-header" style="font-weight:600;">API Token（DDNS 客户端专用）</div>
        <div class="layui-card-body">
            <div style="font-size:12px;color:#999;line-height:20px;margin-bottom:10px;">
                该令牌仅能修改本子域名 <b>{{ $subdomain->full_domain }}</b> 的解析记录，无法访问同一主域名下的其他子域名。
                可直接用于支持 deSEC / dedyn.io 的 DDNS 客户端。
            </div>
            <div id="apiTokenEmpty" style="display:none;padding:10px 0;color:#999;">
                暂未生成令牌。
                <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="apiTokenGenerateBtn">立即生成</button>
            </div>
            <div id="apiTokenBody" style="display:none;">
                <div style="display:flex;align-items:center;">
                    <label style="width:60px;color:#999;">令牌</label>
                    <input type="text" id="apiTokenSecret" class="layui-input" readonly value="" style="width:420px;">
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="apiTokenToggleBtn" style="margin-left:8px;">显示</button>
                    <button type="button" class="layui-btn layui-btn-sm" id="apiTokenCopyBtn" style="margin-left:8px;">复制</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="apiTokenRegenerateBtn" style="margin-left:8px;">重新生成</button>
                </div>
                <div style="font-size:12px;color:#999;margin-top:10px;">
                    签发时间：<span id="apiTokenIssuedAt">-</span>
                </div>
                <div style="font-size:12px;color:#999;margin-top:10px;line-height:22px;">
                    <b>DDNS 更新示例：</b><br>
                    更新地址：<code>https://update.dedyn.io/</code><br>
                    命令行：<code>curl -u "{{ $subdomain->full_domain }}:&lt;TOKEN&gt;" https://update.dedyn.io/</code>
                </div>
            </div>
        </div>
    </div>

    @verbatim
```

- [ ] **步骤 11.4：视图新增令牌交互脚本**

在 `dns.blade.php` 中，将脚本块末尾（第 252-256 行）：

```
        });
    }
});
</script>
</body>
</html>
```

替换为（在 `layui.use(...)` 回调结束前插入令牌逻辑）：

```
        });
    }

    // ===== API Token 区块（仅 deSEC 子域名显示）=====
    var apiTokenCard = $('#apiTokenCard');
    var apiTokenSecretEl = $('#apiTokenSecret');
    var apiTokenPlain = '';
    var apiTokenVisible = false;

    // 令牌掩码：仅保留末 4 位
    function maskToken(secret) {
        return secret ? secret.replace(/.(?=.{4})/g, '*') : '';
    }

    // 渲染令牌信息（无密钥时显示「立即生成」）
    function renderApiToken(info) {
        apiTokenCard.show();
        apiTokenPlain = (info && info.secret) ? info.secret : '';
        apiTokenVisible = false;

        if (!apiTokenPlain) {
            $('#apiTokenEmpty').show();
            $('#apiTokenBody').hide();
            return;
        }

        $('#apiTokenEmpty').hide();
        $('#apiTokenBody').show();
        apiTokenSecretEl.val(maskToken(apiTokenPlain));
        $('#apiTokenToggleBtn').text('显示');
        $('#apiTokenIssuedAt').text((info && info.last_issued_at) ? info.last_issued_at : '-');
    }

    // 加载令牌（非 deSEC 子域名返回非 0，卡片保持隐藏）
    function loadApiToken() {
        $.ajax({
            url: '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/api-token',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.code === 0) {
                    renderApiToken(res.data);
                }
            }
        });
    }
    loadApiToken();

    // 显示 / 隐藏
    $(document).on('click', '#apiTokenToggleBtn', function () {
        apiTokenVisible = !apiTokenVisible;
        apiTokenSecretEl.val(apiTokenVisible ? apiTokenPlain : maskToken(apiTokenPlain));
        $(this).text(apiTokenVisible ? '隐藏' : '显示');
    });

    // 复制
    $(document).on('click', '#apiTokenCopyBtn', function () {
        if (!apiTokenPlain) {
            layer.msg('暂无可复制的令牌', { icon: 2 });
            return;
        }
        var input = apiTokenSecretEl.get(0);
        var backup = input.value;
        input.value = apiTokenPlain;
        input.select();
        try {
            document.execCommand('copy');
            layer.msg('令牌已复制', { icon: 1 });
        } catch (e) {
            layer.msg('复制失败，请手动选择复制', { icon: 2 });
        }
        input.value = backup;
    });

    // 生成 / 重新生成（二次确认）
    function generateApiToken(confirmText) {
        layer.confirm(confirmText, { icon: 3, title: '提示' }, function (index) {
            layer.close(index);
            $.ajax({
                url: '/api/user/cmspro/domainmanager/subdomains/' + subdomainId + '/api-token',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('令牌已生成，请妥善保存', { icon: 1, time: 1200 });
                        loadApiToken();
                    } else {
                        layer.msg(res.message || '生成失败', { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        });
    }

    $(document).on('click', '#apiTokenGenerateBtn', function () {
        generateApiToken('确认生成 API Token？该令牌仅能修改本子域名的解析记录。');
    });

    $(document).on('click', '#apiTokenRegenerateBtn', function () {
        generateApiToken('重新生成后，旧令牌将立即失效，需同步更新 DDNS 客户端配置。确认继续？');
    });
});
</script>
</body>
</html>
```

- [ ] **步骤 11.5：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Controllers/UserApi/SubdomainTokenApiController.php
php -l app/Apps/CmsproDomainmanager/Routes/user_api.php
```

预期输出：两条均 `No syntax errors detected in ...`

- [ ] **步骤 11.6：路由与视图冒烟验证**

登录用户端，打开任一 **deSEC** 子域名的 DNS 管理页（`/user/cmspro/domainmanager/{id}/dns`）：

1. 「API Token」卡片应显示；点击「立即生成」→ 二次确认 → 提示成功，令牌以掩码展示。
2. 点击「显示」可查看明文，「复制」可复制。
3. 打开任一 **DNSPod** 子域名的 DNS 管理页：卡片应保持隐藏，浏览器控制台无报错。

---

## 任务 12：后台令牌 API 与视图

**文件：**
- 创建：`app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainTokenApiController.php`
- 修改：`app/Apps/CmsproDomainmanager/Routes/admin_api.php`
- 修改：`app/Apps/CmsproDomainmanager/Views/Admin/subdomain/detail.blade.php`

**说明：** 提供运维级「查询 / 重置 / 吊销」三个接口（设计文档 §4.6）。后台详情页新增 `#apiTokenSection`，默认隐藏，页面加载时按查询结果决定是否显示。视图渲染控制器无需改动。

- [ ] **步骤 12.1：创建后台令牌控制器**

创建 `app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainTokenApiController.php`：

```php
<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Models\Subdomain;
use App\Apps\CmsproDomainmanager\Services\SubdomainTokenService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;

/**
 * 后台子域名受限 API 令牌接口
 *
 * 仅 deSEC 子域名可用；供管理员查看状态、重新签发与吊销。
 */
class SubdomainTokenApiController extends Controller
{
    private SubdomainTokenService $tokenService;

    public function __construct(SubdomainTokenService $tokenService)
    {
        $this->tokenService = $tokenService;
    }

    /**
     * 查询指定子域名的令牌信息
     */
    public function show($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        return ApiResponse::success($this->tokenService->get($subdomain));
    }

    /**
     * 重置令牌（先吊销旧令牌再签发新令牌）
     */
    public function reset($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        if (! $this->tokenService->supports($subdomain)) {
            return ApiResponse::error(400, '当前子域名不支持自助 API 令牌');
        }

        if ((int) $subdomain->status !== 1) {
            return ApiResponse::error(400, '仅已开通的子域名可签发 API 令牌');
        }

        try {
            $result = $this->tokenService->issue($subdomain);

            return ApiResponse::success([
                'secret' => $result['token'],
                'token_name' => $result['name'],
            ], '令牌已重置');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌重置失败：' . $e->getMessage());
        }
    }

    /**
     * 吊销令牌
     */
    public function destroy($id)
    {
        $subdomain = Subdomain::with('domain')->findOrFail($id);

        try {
            if (! $this->tokenService->revoke($subdomain)) {
                return ApiResponse::error(500, '令牌吊销失败，请稍后重试');
            }

            return ApiResponse::success(null, '令牌已吊销');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '令牌吊销失败：' . $e->getMessage());
        }
    }
}
```

- [ ] **步骤 12.2：注册后台路由**

将 `app/Apps/CmsproDomainmanager/Routes/admin_api.php` 顶部 use 区：

```php
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SubdomainApiController;
```

改为（其后新增一行 use）：

```php
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SubdomainApiController;
use App\Apps\CmsproDomainmanager\Controllers\AdminApi\SubdomainTokenApiController;
```

并在「子域名」路由块末尾（第 30 行 `Route::post('/subdomains/{id}/sync-dns-status', ...)` 之后）追加 3 条路由：

```php
// API Token（受限令牌，仅 deSEC）
Route::get('/subdomains/{id}/api-token', [SubdomainTokenApiController::class, 'show']);
Route::post('/subdomains/{id}/api-token/reset', [SubdomainTokenApiController::class, 'reset']);
Route::delete('/subdomains/{id}/api-token', [SubdomainTokenApiController::class, 'destroy']);
```

- [ ] **步骤 12.3：视图新增「API Token」区块**

在 `app/Apps/CmsproDomainmanager/Views/Admin/subdomain/detail.blade.php` 中，将（第 136-140 行）：

```
        @endif
    </div>

    {{-- 时间信息区块 --}}
    <div class="detail-section">
```

替换为（在 DNS 记录区块与时间信息区块之间插入令牌区块）：

```
        @endif
    </div>

    {{-- API Token 区块（仅 deSEC 子域名显示，默认隐藏） --}}
    <div class="detail-section" id="apiTokenSection" style="display:none;">
        <h3>API Token（用户自助受限令牌）</h3>
        <div class="detail-item">
            <div class="label">状态</div>
            <div class="value" id="apiTokenStatus">-</div>
        </div>
        <div class="detail-item">
            <div class="label">令牌ID</div>
            <div class="value" id="apiTokenId">-</div>
        </div>
        <div class="detail-item">
            <div class="label">令牌名称</div>
            <div class="value" id="apiTokenName">-</div>
        </div>
        <div class="detail-item">
            <div class="label">签发时间</div>
            <div class="value" id="apiTokenIssuedAt">-</div>
        </div>
        <div style="padding-top:10px;">
            <button type="button" class="layui-btn layui-btn-sm" id="apiTokenResetBtn">重新签发</button>
            <button type="button" class="layui-btn layui-btn-sm layui-btn-danger" id="apiTokenRevokeBtn">吊销</button>
        </div>
    </div>

    {{-- 时间信息区块 --}}
    <div class="detail-section">
```

- [ ] **步骤 12.4：视图新增令牌交互脚本**

将 `detail.blade.php` 脚本块（第 166-174 行）：

```html
<script>
layui.use(['layer'], function () {
    var layer = layui.layer;
    document.getElementById('closeBtn').addEventListener('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        parent.layer.close(index);
    });
});
</script>
```

替换为：

```html
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer, $ = layui.jquery;
    var subdomainId = {{ $subdomain->id }};
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    document.getElementById('closeBtn').addEventListener('click', function () {
        var index = parent.layer.getFrameIndex(window.name);
        parent.layer.close(index);
    });

    // ===== API Token 区块（仅 deSEC 子域名显示）=====
    function loadApiToken() {
        $.ajax({
            url: '/api/admin/cmspro/domainmanager/subdomains/' + subdomainId + '/api-token',
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.code !== 0) {
                    return;
                }
                var data = res.data || {};
                $('#apiTokenSection').show();
                $('#apiTokenStatus').html(data.status === 1
                    ? '<span class="layui-badge layui-bg-green">有效</span>'
                    : '<span class="layui-badge layui-bg-gray">未签发/已吊销</span>');
                $('#apiTokenId').text(data.token_id || '-');
                $('#apiTokenName').text(data.token_name || '-');
                $('#apiTokenIssuedAt').text(data.last_issued_at || '-');
            }
        });
    }
    loadApiToken();

    // 重新签发
    $('#apiTokenResetBtn').on('click', function () {
        layer.confirm('重新签发会立即吊销旧令牌，用户需更新 DDNS 配置。确认继续？', { icon: 3, title: '提示' }, function (index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/subdomains/' + subdomainId + '/api-token/reset',
                type: 'POST',
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('令牌已重置', { icon: 1, time: 1200 });
                        loadApiToken();
                    } else {
                        layer.msg(res.message || '重置失败', { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        });
    });

    // 吊销
    $('#apiTokenRevokeBtn').on('click', function () {
        layer.confirm('确认吊销该子域名的 API 令牌？吊销后用户的 DDNS 将立即失效。', { icon: 3, title: '提示' }, function (index) {
            layer.close(index);
            $.ajax({
                url: '/api/admin/cmspro/domainmanager/subdomains/' + subdomainId + '/api-token',
                type: 'DELETE',
                dataType: 'json',
                success: function (res) {
                    if (res.code === 0) {
                        layer.msg('令牌已吊销', { icon: 1, time: 1200 });
                        loadApiToken();
                    } else {
                        layer.msg(res.message || '吊销失败', { icon: 2 });
                    }
                },
                error: function () { layer.msg('请求失败', { icon: 2 }); }
            });
        });
    });
});
</script>
```

- [ ] **步骤 12.5：语法校验**

```
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainTokenApiController.php
php -l app/Apps/CmsproDomainmanager/Routes/admin_api.php
```

预期输出：两条均 `No syntax errors detected in ...`

- [ ] **步骤 12.6：后台冒烟验证**

后台「子域名管理」→ 打开任一 **deSEC** 子域名详情：

1. 「API Token」区块显示，状态 / 令牌ID / 令牌名称 / 签发时间正确。
2. 点击「重新签发」→ 二次确认 → 状态刷新，签发时间更新。
3. 点击「吊销」→ 二次确认 → 状态变为「未签发/已吊销」。
4. 打开任一 **DNSPod** 子域名详情：区块保持隐藏。

---

## 任务 13：版本号升级、文档同步与回归验证

**文件：**
- 修改：`app/Apps/CmsproDomainmanager/manifest.json`
- 修改：`app/Apps/CmsproDomainmanager/doc/CmsPro-子域名管理-特性清单.md`
- 修改：`app/Apps/CmsproDomainmanager/doc/CmsPro-子域名管理-使用指南.md`
- 修改：`app/Apps/CmsproDomainmanager/doc/CmsPro-子域名管理应用扩展指南.md`

- [ ] **步骤 13.1：升级 manifest 版本号**

将 `manifest.json` 第 5 行：

```json
    "version": "1.3.0",
```

改为：

```json
    "version": "1.4.0",
```

> 仅改版本号；`menus` / `permissions` / `config_groups` 一律不动。

校验 JSON 合法性：

```
php -r "json_decode(file_get_contents('app/Apps/CmsproDomainmanager/manifest.json'), true, 512, JSON_THROW_ON_ERROR); echo 'JSON OK'.PHP_EOL;"
```

预期输出：`JSON OK`

- [ ] **步骤 13.2：同步《特性清单》**

在 `doc/CmsPro-子域名管理-特性清单.md` 中：

1. 文档头版本行（第 3-4 行）更新：

```
> 版本：1.3.0 | 更新日期：2026-10-19
> 应用版本：1.4.0 | 应用 ID：cmspro.domainmanager
```

2. 「四、数据层」表（第 60-69 行区块）新增一行表，并在模型行追加 `ApiToken`：

```
| `app_cmspro_domainmanager_api_tokens` | 子域名受限 API 令牌表（每子域名一条） |
```

```
**模型**：`Models/Domain.php`、`Models/Subdomain.php`、`Models/DnsRecord.php`、`Models/Blacklist.php`、`Models/PriceRule.php`、`Models/WordLibrary.php`、`Models/ApiToken.php`
```

3. 「十一、版本历史」追加一行：

```
| 1.3.0 | 2026-10-19 | 同步应用 v1.4.0：新增用户自助受限 API Token（仅 deSEC）——审核通过自动签发、非开通自动吊销、用户端查看/重新生成、后台查看/重置/吊销；新增 `app_cmspro_domainmanager_api_tokens` 表；修正 deSEC 记录定位模型（单 zone + subname） |
```

- [ ] **步骤 13.3：同步《使用指南》**

在 `doc/CmsPro-子域名管理-使用指南.md` 中：

1. 「3.3 用户端功能验证」（第 86-90 行）补充一句令牌说明，改为：

```
### 3.3 用户端功能验证

用户登录后在用户中心可查看「我的域名」，支持申请子域名、DNS 记录管理、续期等操作。

- 路径：`/user/cmspro/domainmanager`
- deSEC 子域名的 DNS 管理页额外提供「API Token」卡片，可用于 NAS / 路由器 / 脚本的 DDNS 自动更新；令牌仅能修改该子域名自身的解析记录。

> **前置条件**：应用设置中的 deSEC Token（`desec_token`）必须带 `perm_manage_tokens` 权限，否则令牌无法自动签发。可在设置页点击「测试连接」自检。
```

2. 「六、常见问题」新增一条 Q6（追加到 Q5 之后、「七、版本历史」之前）：

```
### Q6：为什么子域名没有「API Token」区块？

- 该功能仅支持 **deSEC** 服务商；DNSPod 无等价细粒度策略能力，故不提供。
- deSEC 子域名若处于「暂停/待审核/已回收」状态，不会签发令牌；恢复「已开通」后自动重新签发。
- 若设置页「测试连接」提示缺少 `perm_manage_tokens`，请到 deSEC 后台为该 Token 勾选「管理令牌」权限后重试。
```

3. 「七、版本历史」追加一行：

```
| 1.2.0 | 2026-10-19 | 同步应用 v1.4.0：新增用户自助受限 API Token（仅 deSEC）使用说明与常见问题 |
```

- [ ] **步骤 13.4：同步《扩展指南》（含修正 2 处类型不一致）**

在 `doc/CmsPro-子域名管理应用扩展指南.md` 中：

1. **修正 `syncDnsRecordsToProvider()` 返回类型**（约第 209 行）：

```
public function syncDnsRecordsToProvider(Subdomain $subdomain): array
```

改为：

```
public function syncDnsRecordsToProvider(Subdomain $subdomain): void
```

同时删除该段落中与之矛盾的「返回值」示例块（约第 216-220 行）：

```php
['success' => true, 'synced' => 5, 'failed' => 0, 'details' => [...]]
```

改为：

```
（无返回值；失败时记录日志并跳过该条记录。）
```

2. **修正 `dns_records.dns_provider_record_id` 字段类型**（`dns_records` 表定义中，内容为 `| \`dns_provider_record_id\` | bigint UNSIGNED NULL | DNS 服务商侧的记录 ID |` 的行）：

```
| `dns_provider_record_id` | varchar(255) NULL | DNS 服务商侧的记录 ID（deSEC 为 `subname/type` 形式，故为字符串） |
```

3. **新增「令牌机制」章节**（追加到 `syncDnsRecordsToProvider()` 说明之后的 Provider 方法区，作为新的四级小节）：

```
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
```

> 注意：上述第 3 项内层代码块需按现有文档风格书写；若文档中已存在同名「令牌」章节则改为就地补充，不得重复。

4. 「版本历史」追加一行：

```
| 1.4.0 | 2026-10-19 | 新增 SubdomainTokenService 与 DesecProvider 令牌方法说明；修正 syncDnsRecordsToProvider() 返回类型与 dns_provider_record_id 字段类型 |
```

- [ ] **步骤 13.5：全量语法校验**

```
php -l app/Apps/CmsproDomainmanager/Services/SubdomainTokenService.php
php -l app/Apps/CmsproDomainmanager/Services/DesecProvider.php
php -l app/Apps/CmsproDomainmanager/Services/DomainManagerService.php
php -l app/Apps/CmsproDomainmanager/Models/ApiToken.php
php -l app/Apps/CmsproDomainmanager/Controllers/UserApi/SubdomainTokenApiController.php
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainTokenApiController.php
php -l app/Apps/CmsproDomainmanager/Controllers/UserApi/DnsRecordApiController.php
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SubdomainApiController.php
php -l app/Apps/CmsproDomainmanager/Controllers/AdminApi/SettingsApiController.php
php -l app/Apps/CmsproDomainmanager/Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php
```

预期输出：全部 `No syntax errors detected in ...`

- [ ] **步骤 13.6：应用级回归测试**

```
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/SubdomainTokenServiceTest.php
php vendor/bin/phpunit app/Apps/CmsproDomainmanager/Tests/Feature/NotificationTodoTest.php
```

预期输出：两个文件均为 `OK (...)`（`SubdomainTokenServiceTest` 为 6 tests，`NotificationTodoTest` 为 1 test）。

- [ ] **步骤 13.7：工作区白名单校验**

```
git -C e:/wwwroot/cmspro/code status --porcelain
```

预期输出：所有变更路径均以 `app/Apps/CmsproDomainmanager/` 开头；**不得出现任何白名单之外的路径**。若出现，立即回滚该文件并告知用户。

- [ ] **步骤 13.8：提交（需用户确认后执行）**

确认无白名单外改动后，可按原子提交点提交（**须经用户明确确认**，本计划不自动执行）：

```
git -C e:/wwwroot/cmspro/code add app/Apps/CmsproDomainmanager/Migrations/2026_10_19_000003_create_app_cmspro_domainmanager_api_tokens_table.php app/Apps/CmsproDomainmanager/Models/ApiToken.php app/Apps/CmsproDomainmanager/Services/SubdomainTokenService.php app/Apps/CmsproDomainmanager/Services/DesecProvider.php app/Apps/CmsproDomainmanager/Services/DnsProviderFactory.php app/Apps/CmsproDomainmanager/Services/DomainManagerService.php app/Apps/CmsproDomainmanager/Controllers app/Apps/CmsproDomainmanager/Routes app/Apps/CmsproDomainmanager/Views app/Apps/CmsproDomainmanager/Tests app/Apps/CmsproDomainmanager/manifest.json app/Apps/CmsproDomainmanager/doc
git -C e:/wwwroot/cmspro/code commit -m "feat(domainmanager): 新增用户自助受限 deSEC API Token"
```

---

## 自检

> 计划撰写完成后按此清单核对，发现问题立即回改并重跑受影响步骤。

### A. 规格覆盖度（设计文档 → 计划任务）

| 设计文档条目 | 覆盖任务 |
| --- | --- |
| §4.1 新增 `api_tokens` 表 | 任务 1（迁移）、任务 2（模型） |
| §4.2 Provider 4 个新方法 | 任务 3 |
| §4.2 同步模型修正（deSEC 单 zone） | 任务 6、任务 7（并扩展至 6 处内联点） |
| §4.2 签发顺序硬约束（默认策略在先） | 任务 3、任务 5（`issue()`） |
| §4.3 SubdomainTokenService（`issue`/`revoke`/`get`） | 任务 5 |
| §4.3 `reset()` | 任务 5（合并进 `issue()`：先 `revoke` 再签发，故不单列方法） |
| §4.4 签发集成点 | 任务 8、任务 9 |
| §4.4 吊销集成点 | 任务 8 |
| §4.4 恢复重新签发 | 任务 8（后台 2→1）、任务 9（续期恢复） |
| §4.5 用户端 UI | 任务 11 |
| §4.6 后台 UI | 任务 12 |
| §4.7 边界与错误处理 | 任务 3（幂等删除）、任务 5（解密失败不抛 500、签发失败不阻断）、任务 10（预检） |
| §4.8 文档与测试 | 任务 5（测试）、任务 13（文档） |
| §5 影响范围 | 任务 13（`git status` 白名单校验） |

### B. 占位符扫描

- 全文不得出现 `TODO`、`TBD`、`待补充`、`...`（省略实现）、`示例代码`、`XXX` 等占位内容。
- 每个任务均须含完整可执行代码或精确的「原 → 新」替换块；每个代码任务均须以 `php -l` 校验收尾。

### C. 类型/签名一致性

| 校验点 | 期望 |
| --- | --- |
| `DesecProvider::extractDetail(array $body)` | 所有调用均传「响应体数组」，不传状态码 |
| `DesecProvider::deleteToken()` 返回 `bool` | `SubdomainTokenService::revoke()` 用 `! $provider->deleteToken(...)` 判定；`FakeDesecProvider` 保持返回 `true` |
| `SubdomainTokenService::issue()` 返回 `array{token,name}` | 任务 11/12 控制器均取 `$result['token']` / `$result['name']` |
| `SubdomainTokenService::get()` 返回含 `token_id` | 任务 12 视图使用 `data.token_id` |
| `DomainManagerService::resolveRecordName/ZoneName` 返回 `string` | 任务 7 三处调用与返回值拼装一致 |
| `DomainManagerService::issueSubdomainToken/revokeSubdomainToken` 返回 `void` | 任务 8/9 调用处不接收返回值 |
| 路由参数名与控制器形参一致 | 用户端 `{subdomainId}` ↔ `show($subdomainId)`；后台 `{id}` ↔ `show($id)` |
| 迁移列 `subname`/`domain`/`token_id`/`token_secret` | 与 `ApiToken::fillable`、`SubdomainTokenService::issue()` 写入键完全对应 |

---

## 执行交接

本计划为**独立任务序列**，两种执行方式二选一：

### 方式一：子代理驱动（推荐）

使用 `superpowers:subagent-driven-development`，按任务粒度分派子代理，每个任务完成即回本会话复核（人工确认检查点）。适用于希望逐任务 Review、控制上下文规模的场景。

```
本计划的全部任务：<仓库>/app/Apps/CmsproDomainmanager/doc/CmsPro-子域名管理-用户自助Token-实现计划.md
```

### 方式二：内联执行

使用 `superpowers:executing-plans`，在当前会话内按任务顺序连续执行，遇 `php -l` / `phpunit` 失败即停下修复后再继续。适用于任务间耦合紧密、需要频繁跨文件跳转的场景。

### 执行注意事项（两条路径通用）

1. **先写下依赖**：任务 3、4 是任务 5 的前置；任务 5 是任务 8/9 的前置；任务 1、2 是任务 5 的前置。执行顺序必须为 1 → 2 → 3 → 4 → 5 → 6 → 7 → 8 → 9 → 10 → 11 → 12 → 13。
2. **TDD 检查点**：任务 5 必须先运行测试确认「红」，再实现服务确认「绿」。
3. **白名单红线**：任何步骤都不得修改 `app/Apps/CmsproDomainmanager/` 之外的路径（含 `ServiceProvider.php`、`Install.php`、框架 `routes/`、`config/`、`database/`）。
4. **不自动提交**：任务 13.8 的 `git add` / `git commit` 须经用户明确确认后执行。
5. **文档同步**：代码落地后必须完成任务 13 的三份 `doc/` 同步，保持文档与代码一致。

---

**执行状态：** 待执行（计划撰写完成）