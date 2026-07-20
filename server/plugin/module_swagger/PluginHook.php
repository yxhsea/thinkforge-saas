<?php
declare(strict_types=1);

namespace plugin\module_swagger;

use think\facade\Db;

/**
 * 接口管理(Swagger)插件 - 安装/卸载钩子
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

    private function insertMenusIfNotExists(): void
    {
        $exists = Db::name('platform_menu')
            ->where('name', 'swagger_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = ['swagger_management', 'swagger_docs', 'swagger_redoc'];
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
            ->where('name', 'swagger_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单：接口管理
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('swagger_management', 1, 30, 'ri:file-text-line', 'SwaggerManagement', '/swagger',
                0, 0, 1, 0, 0, 0, 0,
                '接口管理', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // Swagger 文档
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path, link,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('swagger_docs', 2, 1, 'module_swagger:docs:query', 'ri:code-box-line', 'Docs',
                'docs', 'module_swagger/docs/index', '/api/v1/swagger/docs',
                0, 0, 0, 0, 1, 0, 0,
                'Swagger 文档', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // Redoc 文档
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path, link,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('swagger_redoc', 2, 2, 'module_swagger:redoc:query', 'ri:book-open-line', 'Redoc',
                'redoc', 'module_swagger/redoc/index', '/api/v1/swagger/redoc',
                0, 0, 0, 0, 1, 0, 0,
                'Redoc 文档', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
    }

    private function deleteMenus(): void
    {
        $names = ['swagger_management', 'swagger_docs', 'swagger_redoc'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }
}
