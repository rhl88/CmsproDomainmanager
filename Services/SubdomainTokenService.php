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