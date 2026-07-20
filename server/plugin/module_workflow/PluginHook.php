<?php
declare(strict_types=1);

namespace plugin\module_workflow;

use think\facade\Db;

/**
 * 工作流引擎插件 - 安装/卸载钩子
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
            ->where('name', 'workflow_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = ['workflow_management', 'workflow_definition', 'workflow_node_type'];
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
            ->where('name', 'workflow_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单：工作流
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('workflow_management', 1, 60, 'ri:flow-chart', 'WorkflowManagement', '/workflow',
                0, 0, 1, 0, 0, 0, 0,
                '工作流', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 流程编排
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('workflow_definition', 2, 1, 'module_workflow:definition:query', 'ri:git-branch-line', 'WorkflowDefinition',
                'definition', 'module_workflow/definition/index',
                0, 0, 0, 0, 0, 0, 0,
                '流程编排', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 节点类型
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('workflow_node_type', 2, 2, 'module_workflow:node-type:query', 'ri:shape-2-line', 'WorkflowNodeType',
                'node-type', 'module_workflow/node-type/index',
                0, 0, 0, 0, 0, 0, 0,
                '节点类型', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
    }

    /**
     * 删除插件关联的菜单
     */
    private function deleteMenus(): void
    {
        $names = ['workflow_management', 'workflow_definition', 'workflow_node_type'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }
}
