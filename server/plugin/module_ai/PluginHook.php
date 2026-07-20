<?php
declare(strict_types=1);

namespace plugin\module_ai;

use think\facade\Db;

/**
 * AI 智能助手插件 - 安装/卸载钩子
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
            ->where('name', 'ai_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = ['ai_management', 'ai_chat', 'ai_memory'];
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
            ->where('name', 'ai_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单：AI 管理
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge, show_text_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('ai_management', 1, 40, 'ri:chat-3-line', 'AI', '/ai',
                0, 0, 1, 0, 0, 0, 1, 'HOT',
                'AI 管理', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // AI 智能助手
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('ai_chat', 2, 1, 'module_ai:chat:query', 'ri:robot-line', 'Chat',
                'chat', 'module_ai/chat/index',
                0, 0, 0, 0, 0, 0, 0,
                'AI 智能助手', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");

        // 会话记忆
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('ai_memory', 2, 2, 'module_ai:chat:query', 'ri:brain-line', 'Memory',
                'memory', 'module_ai/memory/index',
                0, 1, 0, 0, 0, 0, 0,
                '会话记忆', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
    }

    /**
     * 删除插件关联的菜单
     */
    private function deleteMenus(): void
    {
        $names = ['ai_management', 'ai_chat', 'ai_memory'];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }
}
