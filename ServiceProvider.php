<?php

namespace App\Apps\CmsproDomainmanager;

use App\Apps\CmsproDomainmanager\Commands\ExpireCheckCommand;
use App\Models\ConfigItem;
use App\Services\HookManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    /**
     * 应用 ID（用于配置项 code 前缀和路由前缀）
     */
    protected const APP_ID = 'cmspro.domainmanager';

    /**
     * 前端 API 路由前缀（固定，不随访问模式变化）
     */
    protected const HOME_API_PREFIX = 'api/domain';

    public function register(): void
    {
        // 辅助函数必须在最前加载，确保后续任何异常都不会导致函数未定义
        $helpersPath = base_path('app/Apps/CmsproDomainmanager/helpers.php');
        if (file_exists($helpersPath)) {
            require_once $helpersPath;
        }

        $this->mergeConfigFrom(
            base_path('app/Apps/CmsproDomainmanager/Config/domainmanager.php'),
            'apps.cmspro.domainmanager'
        );

        $this->commands([
            ExpireCheckCommand::class,
        ]);
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
        $this->registerHooks();
        $this->registerSchedule();
        $this->registerViewComposer();
    }

    /**
     * 注册路由：后台、用户端路由始终在主域名访问；前端 home 路由根据配置动态切换
     */
    protected function registerRoutes(): void
    {
        // 后台路由（仅主域名访问）
        Route::prefix('admin/cmspro/domainmanager')
            ->middleware(['web', 'auth:admin'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\Admin')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/admin.php'));

        // 后台 API（仅主域名访问）
        Route::prefix('api/admin/cmspro/domainmanager')
            ->middleware(['web', 'auth:admin'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\AdminApi')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/admin_api.php'));

        // 用户端路由（仅主域名访问）
        Route::prefix('user/cmspro/domainmanager')
            ->middleware(['web', 'auth:web'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\User')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/user.php'));

        // 用户端 API（仅主域名访问）
        Route::prefix('api/user/cmspro/domainmanager')
            ->middleware(['web', 'auth:web'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\UserApi')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/user_api.php'));

        // 前端 home 路由与 home API（子域名/路径前缀双模式）
        $this->registerHomeRoutes();
    }

    /**
     * 注册前端路由：根据 access_mode 配置动态选择 Route::domain() 或 Route::prefix()
     */
    protected function registerHomeRoutes(): void
    {
        $accessMode = $this->getConfigValue('access_mode', 'path');

        if ($accessMode === 'domain') {
            $domainConfig = $this->getConfigValue('access_domain', '');
            if (empty($domainConfig)) {
                // 子域名模式但未配置域名，回退到路径前缀模式以避免路由缺失
                $this->registerHomeRoutesByPath();
                return;
            }

            // 支持逗号分隔的多域名
            $domains = array_filter(array_map('trim', explode(',', $domainConfig)));

            foreach ($domains as $domain) {
                // 子域名模式：前端页面路由
                Route::domain($domain)
                    ->middleware(['web'])
                    ->namespace('App\Apps\CmsproDomainmanager\Controllers\Home')
                    ->group(base_path('app/Apps/CmsproDomainmanager/Routes/home.php'));

                // 子域名模式：前端 API 路由（prefix 固定为 api/domain）
                Route::domain($domain)
                    ->prefix(self::HOME_API_PREFIX)
                    ->middleware(['web', 'throttle:60,1'])
                    ->namespace('App\Apps\CmsproDomainmanager\Controllers\HomeApi')
                    ->group(base_path('app/Apps/CmsproDomainmanager/Routes/home_api.php'));
            }
        } else {
            // 路径前缀模式
            $this->registerHomeRoutesByPath();
        }
    }

    /**
     * 路径前缀模式注册前端路由
     */
    protected function registerHomeRoutesByPath(): void
    {
        $path = $this->getConfigValue('access_path', 'domain');
        $path = trim($path, '/');
        if (empty($path)) {
            $path = 'domain';
        }

        // 前端页面路由
        Route::prefix($path)
            ->middleware(['web'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\Home')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/home.php'));

        // 前端 API 路由（prefix 固定为 api/domain，不随 access_path 变化）
        Route::prefix(self::HOME_API_PREFIX)
            ->middleware(['web', 'throttle:60,1'])
            ->namespace('App\Apps\CmsproDomainmanager\Controllers\HomeApi')
            ->group(base_path('app/Apps/CmsproDomainmanager/Routes/home_api.php'));
    }

    /**
     * 从数据库读取应用配置值
     */
    protected function getConfigValue(string $name, string $default = ''): string
    {
        try {
            $code = 'app_' . str_replace('.', '_', self::APP_ID) . '_' . $name;
            $value = ConfigItem::where('code', $code)->value('value');
            return $value ?? $default;
        } catch (\Throwable $e) {
            return $default;
        }
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproDomainmanager/Views'),
            'domainmanager'
        );
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproDomainmanager/Views'),
            'CmsproDomainmanager'
        );
    }

    /**
     * 注册 View Composer：向前端视图注入当前登录用户，避免子域名模式下跨域 AJAX 检测登录状态
     */
    protected function registerViewComposer(): void
    {
        View::composer('domainmanager::Home.domain.index', function ($view) {
            $user = null;
            if (auth('web')->check()) {
                $u = auth('web')->user();
                $user = [
                    'id' => $u->id,
                    'username' => $u->username,
                    'nickname' => $u->nickname,
                ];
            }
            $view->with('currentUser', $user);
        });
    }

    protected function registerHooks(): void
    {
        $hooks = $this->app->make(HookManager::class);
        $hooksInstance = new Hooks();
        $hooksInstance->register($hooks);
    }

    protected function registerSchedule(): void
    {
        // 每天凌晨2点执行子域名到期检查
        Schedule::command('domainmanager:expire-check')->dailyAt('02:00');
    }
}
