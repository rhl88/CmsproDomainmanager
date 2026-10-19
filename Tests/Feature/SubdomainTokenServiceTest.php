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

    public function test_issue_throws_when_parent_token_lacks_manage_permission(): void
    {
        $provider = new FakeDesecProvider();
        $provider->hasManagePermission = false;
        $service = new SubdomainTokenService($provider);
        $subdomain = $this->makeSubdomain();

        try {
            $service->issue($subdomain);
            $this->fail('父级令牌权限不足时应抛出异常');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('403', $e->getMessage());
        }

        // 未创建任何令牌，本地不落库
        $this->assertSame([], $provider->createdNames);
        $this->assertSame(0, ApiToken::where('subdomain_id', $subdomain->id)->count());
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
        if (! $this->hasManagePermission) {
            // 模拟父级 Token 缺少 perm_manage_tokens 时 deSEC 返回 403
            throw new \RuntimeException('deSEC 创建令牌失败（HTTP 403）：父级 Token 缺少 perm_manage_tokens 权限');
        }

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