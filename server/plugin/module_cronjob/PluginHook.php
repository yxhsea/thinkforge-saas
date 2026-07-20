<?php
declare(strict_types=1);

namespace plugin\module_cronjob;

use think\facade\Db;

/**
 * 定时任务插件 - 安装/卸载钩子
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
        // 检查是否已存在（考虑已恢复的情况）
        $exists = Db::name('platform_menu')
            ->where('name', 'cronjob_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = ['cronjob_management', 'cronjob_job', 'cronjob_node'];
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
            ->where('name', 'cronjob_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单：定时任务
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('cronjob_management', 1, 70, 'ri:timer-line', 'CronjobManagement', '/cronjob',
                0, 0, 1, 0, 0, 0, 0,
                '定时任务', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 任务调度
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('cronjob_job', 2, 1, 'module_cronjob:job:query', 'ri:timer-flash-line', 'CronjobJob',
                'job', 'module_cronjob/job/index',
                0, 0, 0, 0, 0, 0, 0,
                '任务调度', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 节点管理
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('cronjob_node', 2, 2, 'module_cronjob:node:query', 'ri:list-settings-line', 'CronjobNode',
                'node', 'module_cronjob/node/index',
                0, 0, 0, 0, 0, 0, 0,
                '节点管理', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
    }

    /**
     * 删除插件关联的菜单
     */
    private function deleteMenus(): void
    {
        $names = ['cronjob_management', 'cronjob_job', 'cronjob_node'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }
}
