<?php

namespace App\Apps\CmsproDomainmanager\Controllers\AdminApi;

use App\Apps\CmsproDomainmanager\Services\DesecProvider;
use App\Apps\CmsproDomainmanager\Services\DnsProviderFactory;
use App\Apps\CmsproTaskmgr\Models\Task;
use App\Apps\CmsproTaskmgr\Services\TaskService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\AppModel;
use App\Models\ConfigGroup;
use App\Models\ConfigItem;
use Illuminate\Http\Request;

class SettingsApiController extends Controller
{
    /** 所属应用 ID */
    private const APP_ID = 'cmspro.domainmanager';

    /** 配置项 code 前缀 */
    private const CODE_PREFIX = 'app_cmspro_domainmanager_';

    /**
     * 配置项 → 所属分组映射（与 manifest.json 中 config_groups 完全一致）
     * key: 配置项 name（manifest 中 items[].name）
     * value: [group_name, group_title]
     */
    private const CONFIG_ITEM_MAP = [
        'access_mode'         => ['access_settings', '访问设置'],
        'access_domain'       => ['access_settings', '访问设置'],
        'access_path'         => ['access_settings', '访问设置'],
        'dns_provider_type'    => ['dns_provider', 'DNS服务商配置'],
        'dnspod_secret_id'     => ['dns_provider', 'DNS服务商配置'],
        'dnspod_secret_key'    => ['dns_provider', 'DNS服务商配置'],
        'desec_token'          => ['dns_provider', 'DNS服务商配置'],
        'apply_need_review'    => ['domain_settings', '域名申请设置'],
        'default_price'        => ['domain_settings', '域名申请设置'],
        'apply_max_domains'    => ['domain_settings', '域名申请设置'],
        'free_max_years'       => ['domain_settings', '域名申请设置'],
        'free_renew_max_years' => ['domain_settings', '域名申请设置'],
        'expire_grace_days'    => ['expire_settings', '到期回收设置'],
        'expire_remind_days'   => ['expire_settings', '到期回收设置'],
    ];

    public function index()
    {
        $config = [
            // 访问设置
            'access_mode' => $this->getConfig('app_cmspro_domainmanager_access_mode', 'path'),
            'access_domain' => $this->getConfig('app_cmspro_domainmanager_access_domain', ''),
            'access_path' => $this->getConfig('app_cmspro_domainmanager_access_path', 'domain'),
            // DNS 服务商配置
            'dns_provider_type' => $this->getConfig('app_cmspro_domainmanager_dns_provider_type', 'dnspod'),
            'dnspod_secret_id' => $this->getConfig('app_cmspro_domainmanager_dnspod_secret_id', ''),
            'dnspod_secret_key' => $this->getConfig('app_cmspro_domainmanager_dnspod_secret_key', ''),
            'desec_token' => $this->getConfig('app_cmspro_domainmanager_desec_token', ''),
            'apply_need_review' => $this->getConfig('app_cmspro_domainmanager_apply_need_review', '0'),
            'default_price' => $this->getConfig('app_cmspro_domainmanager_default_price', '0'),
            'apply_max_domains' => $this->getConfig('app_cmspro_domainmanager_apply_max_domains', '50'),
            'free_max_years' => $this->getConfig('app_cmspro_domainmanager_free_max_years', '10'),
            'free_renew_max_years' => $this->getConfig('app_cmspro_domainmanager_free_renew_max_years', '10'),
            'expire_grace_days' => $this->getConfig('app_cmspro_domainmanager_expire_grace_days', '30'),
            'expire_remind_days' => $this->getConfig('app_cmspro_domainmanager_expire_remind_days', '7'),
            'taskmgr_installed' => $this->isTaskmgrInstalled(),
            'expire_task_pushed' => $this->isExpireTaskPushed(),
        ];

        return ApiResponse::success($config);
    }

    public function save(Request $request)
    {
        $request->validate([
            'access_mode' => 'required|in:path,domain',
            'access_domain' => 'nullable|string|max:500',
            'access_path' => 'nullable|string|max:50|regex:/^[a-z0-9\-\/]*$/i',
            'dns_provider_type' => 'required|in:dnspod,desec',
            'dnspod_secret_id' => 'nullable|string|max:500',
            'dnspod_secret_key' => 'nullable|string|max:500',
            'desec_token' => 'nullable|string|max:500',
            'apply_need_review' => 'required|in:0,1',
            'default_price' => 'required|numeric|min:0',
            'apply_max_domains' => 'required|integer|min:1',
            'free_max_years' => 'required|integer|min:1|max:30',
            'free_renew_max_years' => 'required|integer|min:1|max:30',
            'expire_grace_days' => 'required|integer|min:0',
            'expire_remind_days' => 'required|integer|min:1',
        ]);

        // 子域名模式必须配置至少一个绑定域名
        if ($request->access_mode === 'domain' && empty(trim((string) $request->access_domain))) {
            return ApiResponse::error(400, '子域名绑定模式下必须填写至少一个绑定域名');
        }

        // 路径前缀模式 access_path 不能为空
        $accessPath = trim((string) $request->access_path, '/');
        if ($request->access_mode === 'path' && empty($accessPath)) {
            $accessPath = 'domain';
        }

        $this->saveConfig('app_cmspro_domainmanager_access_mode', $request->access_mode);
        $this->saveConfig('app_cmspro_domainmanager_access_domain', trim((string) $request->access_domain));
        $this->saveConfig('app_cmspro_domainmanager_access_path', $accessPath);
        $this->saveConfig('app_cmspro_domainmanager_dns_provider_type', $request->dns_provider_type);
        $this->saveConfig('app_cmspro_domainmanager_dnspod_secret_id', $request->dnspod_secret_id ?? '');
        $this->saveConfig('app_cmspro_domainmanager_dnspod_secret_key', $request->dnspod_secret_key ?? '');
        $this->saveConfig('app_cmspro_domainmanager_desec_token', $request->desec_token ?? '');
        $this->saveConfig('app_cmspro_domainmanager_apply_need_review', $request->apply_need_review);
        $this->saveConfig('app_cmspro_domainmanager_default_price', $request->default_price);
        $this->saveConfig('app_cmspro_domainmanager_apply_max_domains', $request->apply_max_domains);
        $this->saveConfig('app_cmspro_domainmanager_free_max_years', (string) $request->free_max_years);
        $this->saveConfig('app_cmspro_domainmanager_free_renew_max_years', (string) $request->free_renew_max_years);
        $this->saveConfig('app_cmspro_domainmanager_expire_grace_days', (string) $request->expire_grace_days);
        $this->saveConfig('app_cmspro_domainmanager_expire_remind_days', (string) $request->expire_remind_days);

        // 访问模式变更会影响路由注册，需清除路由缓存和视图缓存
        $this->clearRouteCache();

        return ApiResponse::success(null, '设置保存成功');
    }

    /**
     * 清除路由缓存和视图缓存（访问模式变更后路由需要重新注册）
     */
    private function clearRouteCache(): void
    {
        try {
            \Illuminate\Support\Facades\Artisan::call('route:clear');
            \Illuminate\Support\Facades\Artisan::call('view:clear');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('清除路由缓存失败：' . $e->getMessage());
        }
    }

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

    /**
     * 推送到期检查任务到任务管理应用
     */
    public function pushExpireTask()
    {
        if (!$this->isTaskmgrInstalled()) {
            return ApiResponse::error(400, '任务管理应用未安装，请先安装「任务管理」应用');
        }

        try {
            $taskService = app(TaskService::class);

            // 检查是否已推送过
            $existingTask = Task::where('command', 'domainmanager:expire-check')->first();
            if ($existingTask) {
                return ApiResponse::error(400, '到期检查任务已存在，无需重复推送');
            }

            $taskService->createTask([
                'name' => '子域名到期检查',
                'type' => Task::TYPE_ARTISAN,
                'command' => 'domainmanager:expire-check',
                'cron_expression' => '0 2 * * *',
                'status' => Task::STATUS_ENABLED,
                'without_overlapping' => 1,
                'timeout' => 300,
                'description' => '每日凌晨2点检查子域名到期状态：暂停到期域名、回收宽限期满域名',
            ]);

            return ApiResponse::success(null, '任务推送成功，已添加到任务管理');
        } catch (\Throwable $e) {
            return ApiResponse::error(500, '推送失败: ' . $e->getMessage());
        }
    }

    private function getConfig(string $code, string $default = ''): string
    {
        $item = ConfigItem::where('code', $code)->first();
        return $item ? ($item->value ?? $default) : $default;
    }

    private function saveConfig(string $code, string $value): void
    {
        $group = $this->ensureConfigGroup($code);

        // 清理其他 group 下相同 code 的历史脏数据，避免触发 config_items_group_code_unique 唯一键冲突
        // （历史版本曾用单一 group_code 'app_cmspro_domainmanager' 导致配置项归属混乱）
        ConfigItem::where('code', $code)
            ->where('group_id', '!=', $group->id)
            ->delete();

        ConfigItem::updateOrCreate(
            ['code' => $code, 'group_id' => $group->id],
            [
                'name' => $code,
                'value' => $value,
                'type' => 'text',
                'sort' => 0,
                'status' => 1,
            ]
        );
    }

    /**
     * 根据配置项 code 解析所属分组并确保分组存在
     * group_code 与 manifest.json 中 config_groups 保持一致
     */
    private function ensureConfigGroup(string $code): ConfigGroup
    {
        $suffix = substr($code, strlen(self::CODE_PREFIX));
        $groupInfo = self::CONFIG_ITEM_MAP[$suffix] ?? null;

        $groupName = $groupInfo[0] ?? 'default';
        $groupTitle = $groupInfo[1] ?? '子域名管理';
        $groupCode = self::CODE_PREFIX . $groupName;

        return ConfigGroup::firstOrCreate(
            ['code' => $groupCode],
            [
                'name' => $groupTitle,
                'app_id' => self::APP_ID,
                'sort' => 0,
                'status' => 1,
            ]
        );
    }

    /**
     * 检查任务管理应用是否已安装
     */
    private function isTaskmgrInstalled(): bool
    {
        return AppModel::where('app_id', 'cmspro.taskmgr')
            ->installed()
            ->exists();
    }

    /**
     * 检查到期检查任务是否已推送到任务管理
     */
    private function isExpireTaskPushed(): bool
    {
        if (!class_exists(Task::class)) {
            return false;
        }

        try {
            return Task::where('command', 'domainmanager:expire-check')->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
