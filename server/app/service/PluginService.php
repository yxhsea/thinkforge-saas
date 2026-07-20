<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Db;
use app\model\Plugin;
use app\model\TenantPlugin;

/**
 * 插件管理器
 *
 * 负责：
 *  - 扫描 plugin/ 目录，读取 plugin.json
 *  - 安装/卸载插件（写入/删除 tenant_plugin 记录，调用 PluginHook）
 *  - 启用/禁用插件
 *  - 动态注册插件路由
 */
class PluginService
{
    protected string $pluginPath;

    public function __construct()
    {
        $this->pluginPath = root_path('plugin');
    }

    /**
     * 扫描所有插件目录，返回启用的插件列表
     */
    public function scanPlugins(): array
    {
        $plugins = [];
        $dirs = glob($this->pluginPath . '/module_*', GLOB_ONLYDIR);

        foreach ($dirs as $dir) {
            $configFile = $dir . '/plugin.json';
            if (!file_exists($configFile)) continue;

            $config = json_decode(file_get_contents($configFile), true);
            if (empty($config['name'])) continue;

            $config['_path'] = $dir;
            $plugins[$config['name']] = $config;
        }

        return $plugins;
    }

    /**
     * 获取单个插件的配置
     */
    public function getPluginConfig(string $name): ?array
    {
        $configFile = $this->pluginPath . "/module_{$name}/plugin.json";
        if (!file_exists($configFile)) return null;

        $config = json_decode(file_get_contents($configFile), true);
        if (empty($config['name'])) return null;
        $config['_path'] = $this->pluginPath . "/module_{$name}";

        return $config;
    }

    /**
     * 安装插件：写入 tenant_plugin 表，执行 install 钩子
     */
    public function install(int $pluginId, int $tenantId): bool
    {
        // 1. 校验插件存在
        $plugin = Plugin::find($pluginId);
        if (!$plugin || $plugin->status !== 0) {
            throw new \RuntimeException('插件不存在或已停用');
        }

        // 2. 校验是否已安装
        $exists = TenantPlugin::where([
            'plugin_id' => $pluginId,
            'tenant_id' => $tenantId,
        ])->find();
        if ($exists) {
            throw new \RuntimeException('插件已安装');
        }

        // 3. 付费插件校验购买状态
        if ($plugin->price > 0) {
            $purchased = $this->checkPurchased($pluginId, $tenantId);
            if (!$purchased) {
                throw new \RuntimeException('请先购买此插件');
            }
        }

        // 4. 写入安装记录 + 执行钩子
        Db::transaction(function () use ($plugin, $pluginId, $tenantId) {
            TenantPlugin::create([
                'tenant_id'      => $tenantId,
                'plugin_id'      => $pluginId,
                'enabled'        => 1,
                'purchased'      => $plugin->price > 0 ? 1 : 0,
                'installed_time' => date('Y-m-d H:i:s'),
            ]);

            $this->runHook($plugin->code, 'install', ['tenant_id' => $tenantId]);
        });

        return true;
    }

    /**
     * 卸载插件：删除 tenant_plugin 记录，执行 uninstall 钩子
     */
    public function uninstall(int $pluginId, int $tenantId): bool
    {
        $record = TenantPlugin::where([
            'plugin_id' => $pluginId,
            'tenant_id' => $tenantId,
        ])->find();

        if (!$record) {
            throw new \RuntimeException('插件未安装');
        }

        $plugin = Plugin::find($pluginId);

        Db::transaction(function () use ($plugin, $record) {
            $record->delete();
            if ($plugin) {
                $this->runHook($plugin->code, 'uninstall', [
                    'tenant_id' => $record->tenant_id,
                ]);
            }
        });

        return true;
    }

    /**
     * 启用/禁用插件
     */
    public function toggle(int $pluginId, int $tenantId): bool
    {
        $record = TenantPlugin::where([
            'plugin_id' => $pluginId,
            'tenant_id' => $tenantId,
        ])->find();

        if (!$record) {
            throw new \RuntimeException('插件未安装');
        }

        $newStatus = $record->enabled ? 0 : 1;
        $record->save(['enabled' => $newStatus]);

        $plugin = Plugin::find($pluginId);
        $hook = $newStatus ? 'enable' : 'disable';
        if ($plugin) {
            $this->runHook($plugin->code, $hook, ['tenant_id' => $tenantId]);
        }

        return true;
    }

    /**
     * 检查是否已购买（套餐包含 或 单独订单）
     */
    protected function checkPurchased(int $pluginId, int $tenantId): bool
    {
        // 套餐包含视为已购买: tenant.package_id → package_plugin.plugin_id
        $packagePlugins = Db::name('platform_tenant')
            ->alias('t')
            ->join('platform_package_plugin ppp', 'ppp.package_id = t.package_id')
            ->where('ppp.plugin_id', $pluginId)
            ->where('t.id', $tenantId)
            ->count();
        if ($packagePlugins > 0) return true;

        // 单独购买订单
        $order = \app\model\Order::where([
            'tenant_id'  => $tenantId,
            'plugin_id'  => $pluginId,
            'order_type' => 'plugin',
            'status'     => 1,
        ])->find();

        return (bool) $order;
    }

    /**
     * 执行插件钩子
     */
    public function runHook(string $pluginCode, string $action, array $params = []): void
    {
        $hookClass = "plugin\\module_{$pluginCode}\\PluginHook";

        if (class_exists($hookClass) && method_exists($hookClass, $action)) {
            $hook = app()->make($hookClass);
            call_user_func([$hook, $action], $params);
        }
    }

    /**
     * 获取已安装插件的路由配置，用于注册到 think-php Route
     */
    public function getInstalledPluginControllers(int $tenantId): array
    {
        $records = TenantPlugin::where('tenant_id', $tenantId)
            ->where('enabled', 1)
            ->select();

        $pluginIds = $records->column('plugin_id');
        if (empty($pluginIds)) return [];

        $plugins = Plugin::whereIn('id', $pluginIds)
            ->where('status', 0)
            ->select();

        $result = [];
        foreach ($plugins as $plugin) {
            $config = $this->getPluginConfig($plugin->code);
            if ($config && !empty($config['controllers'])) {
                $result[$plugin->code] = [
                    'name' => $plugin->name,
                    'code' => $plugin->code,
                    'controllers' => $config['controllers'],
                ];
            }
        }

        return $result;
    }

    /**
     * 重新加载所有插件配置（热重载，清除缓存）
     */
    public function reloadAll(): array
    {
        return $this->scanPlugins();
    }

    /**
     * 加载所有已启用插件的路由文件（route.php）
     *
     * 在 route/app.php 的 Route::group('api/v1', ...) 中调用。
     * 每个插件的 route.php 会被 include 执行，自动注册其路由。
     */
    public static function registerPluginRoutes(): void
    {
        $pluginPath = root_path('plugin');
        $dirs = glob($pluginPath . '/module_*', GLOB_ONLYDIR);

        foreach ($dirs as $dir) {
            $routeFile = $dir . '/route.php';
            if (!file_exists($routeFile)) continue;

            // 读取 plugin.json 检查是否启用
            $configFile = $dir . '/plugin.json';
            if (file_exists($configFile)) {
                $config = json_decode(file_get_contents($configFile), true);
                if (isset($config['status']) && $config['status'] === false) {
                    continue; // 跳过已禁用的插件
                }
            }

            // 加载插件路由文件
            require_once $routeFile;
        }
    }

    /**
     * 获取单个插件的路由文件路径
     */
    public function getPluginRouteFile(string $pluginCode): ?string
    {
        $routeFile = $this->pluginPath . "/module_{$pluginCode}/route.php";
        return file_exists($routeFile) ? $routeFile : null;
    }
}
