<?php
declare(strict_types=1);

namespace plugin\module_monitor;

use think\facade\Db;

/**
 * 系统监控插件 - 安装/卸载钩子
 */
class PluginHook
{
    public function install(array $params = []): void
    {
        $this->insertMenusIfNotExists();
    }

    public function uninstall(array $params = []): void
    {
        $this->deleteMenus();
    }

    public function enable(array $params = []): void {}
    public function disable(array $params = []): void {}

    /**
     * 插入菜单与权限记录
     */
    private function insertMenusIfNotExists(): void
    {
        $exists = Db::name('platform_menu')
            ->where('name', 'monitor_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = ['monitor_management', 'monitor_online', 'monitor_server', 'monitor_cache', 'monitor_resource'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->where('is_deleted', 1)
            ->update([
                'is_deleted'   => 0,
                'deleted_time' => null,
                'updated_time' => $now,
            ]);

        // 再次检查（如果记录已恢复则无需重复插入）
        $exists = Db::name('platform_menu')
            ->where('name', 'monitor_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单：监控管理
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('monitor_management', 1, 50, 'ri:pulse-line', 'MonitorManagement', '/monitor',
                0, 0, 1, 0, 0, 0, 0,
                '监控管理', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 在线用户
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('monitor_online', 2, 1, 'module_monitor:online:query', 'ri:user-line', 'MonitorOnline',
                'online', 'module_monitor/online/index',
                0, 1, 0, 0, 0, 0, 0,
                '在线用户', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 服务器监控
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('monitor_server', 2, 2, 'module_monitor:server:query', 'ri:server-line', 'MonitorServer',
                'server', 'module_monitor/server/index',
                0, 1, 0, 0, 0, 0, 0,
                '服务器监控', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 缓存监控
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('monitor_cache', 2, 3, 'module_monitor:cache:query', 'ri:database-2-line', 'MonitorCache',
                'cache', 'module_monitor/cache/index',
                0, 1, 0, 0, 0, 0, 0,
                '缓存监控', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 文件管理
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('monitor_resource', 2, 4, 'module_monitor:resource:query', 'ri:folder-3-line', 'MonitorResource',
                'resource', 'module_monitor/resource/index',
                0, 1, 0, 0, 0, 0, 0,
                '文件管理', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
    }

    /**
     * 删除插件关联的菜单
     */
    private function deleteMenus(): void
    {
        $names = ['monitor_management', 'monitor_online', 'monitor_server', 'monitor_cache', 'monitor_resource'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }
}
