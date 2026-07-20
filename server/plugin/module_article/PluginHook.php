<?php
declare(strict_types=1);

namespace plugin\module_article;

use think\facade\Db;

/**
 * 文章管理插件 - 安装/卸载钩子
 */
class PluginHook
{
    /**
     * 插件安装：创建数据表
     */
    public function install(array $params = []): void
    {
        $tenantId = $params['tenant_id'] ?? 0;

        // 文章分类表
        if (!$this->tableExists('article_category')) {
            Db::execute("
                CREATE TABLE `tf_article_category` (
                    `id` int NOT NULL AUTO_INCREMENT,
                    `name` varchar(64) NOT NULL DEFAULT '' COMMENT '分类名称',
                    `code` varchar(32) NOT NULL DEFAULT '' COMMENT '分类编码',
                    `sort` int NOT NULL DEFAULT 0 COMMENT '排序',
                    `status` tinyint NOT NULL DEFAULT 1 COMMENT '状态(0:禁用 1:启用)',
                    `description` varchar(255) DEFAULT NULL COMMENT '备注',
                    `tenant_id` int NOT NULL DEFAULT 0 COMMENT '租户ID',
                    `created_id` int DEFAULT NULL COMMENT '创建人ID',
                    `updated_id` int DEFAULT NULL COMMENT '更新人ID',
                    `created_time` datetime DEFAULT NULL COMMENT '创建时间',
                    `updated_time` datetime DEFAULT NULL COMMENT '修改时间',
                    `is_deleted` tinyint NOT NULL DEFAULT 0 COMMENT '是否删除(0:否 1:是)',
                    PRIMARY KEY (`id`),
                    KEY `idx_tenant_id` (`tenant_id`),
                    KEY `idx_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章分类表';
            ");
        }

        // 文章表
        if (!$this->tableExists('article')) {
            Db::execute("
                CREATE TABLE `tf_article` (
                    `id` int NOT NULL AUTO_INCREMENT,
                    `title` varchar(255) NOT NULL DEFAULT '' COMMENT '文章标题',
                    `category_id` int NOT NULL DEFAULT 0 COMMENT '分类ID',
                    `cover_image` varchar(512) DEFAULT NULL COMMENT '封面图',
                    `summary` varchar(512) DEFAULT NULL COMMENT '摘要',
                    `content` longtext COMMENT '文章内容',
                    `source` varchar(64) DEFAULT NULL COMMENT '来源',
                    `source_url` varchar(512) DEFAULT NULL COMMENT '来源链接',
                    `view_count` int NOT NULL DEFAULT 0 COMMENT '浏览量',
                    `sort` int NOT NULL DEFAULT 0 COMMENT '排序',
                    `status` tinyint NOT NULL DEFAULT 0 COMMENT '状态(0:草稿 1:已发布 2:已下架)',
                    `publish_time` datetime DEFAULT NULL COMMENT '发布时间',
                    `tenant_id` int NOT NULL DEFAULT 0 COMMENT '租户ID',
                    `uuid` varchar(64) DEFAULT NULL COMMENT 'UUID',
                    `created_id` int DEFAULT NULL COMMENT '创建人ID',
                    `updated_id` int DEFAULT NULL COMMENT '更新人ID',
                    `created_time` datetime DEFAULT NULL COMMENT '创建时间',
                    `updated_time` datetime DEFAULT NULL COMMENT '修改时间',
                    `is_deleted` tinyint NOT NULL DEFAULT 0 COMMENT '是否删除(0:否 1:是)',
                    PRIMARY KEY (`id`),
                    KEY `idx_category_id` (`category_id`),
                    KEY `idx_tenant_id` (`tenant_id`),
                    KEY `idx_status` (`status`),
                    KEY `idx_publish_time` (`publish_time`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章表';
            ");
        }

        // 插入菜单数据（幂等：不存在才插入）
        $this->insertMenusIfNotExists();
    }

    /**
     * 插件卸载：删除业务数据表 + 清除菜单权限
     */
    public function uninstall(array $params = []): void
    {
        // 1. 删除业务数据表
        $this->dropTable('article');
        $this->dropTable('article_category');

        // 2. 删除菜单与权限数据
        $this->deleteMenus();
    }

    /**
     * 插入菜单与权限记录
     */
    private function insertMenusIfNotExists(): void
    {
        $exists = Db::name('platform_menu')
            ->where('name', 'article_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = [
            'article_management',
            'article_category', 'cat_query', 'cat_create', 'cat_update', 'cat_delete',
            'article_list', 'art_query', 'art_create', 'art_update', 'art_delete',
        ];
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
            ->where('name', 'article_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path, 
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('article_management', 1, 50, 'ri:article-line', 'ArticleManagement', '/article',
                0, 0, 1, 0, 0, 0, 0,
                '文章管理', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 分类列表
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('article_category', 2, 1, 'module_article:category:query', 'ri:price-tag-3-line', 'ArticleCategory',
                '/article/category', 'module_article/category/index',
                0, 1, 0, 0, 0, 0, 0,
                '分类列表', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
        $catId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 文章列表
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('article_list', 2, 2, 'module_article:article:query', 'ri:file-list-3-line', 'ArticleList',
                '/article/article/list', 'module_article/article/index',
                0, 1, 0, 0, 0, 0, 0,
                '文章列表', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
        $artId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 分类权限
        foreach (['query', 'create', 'update', 'delete'] as $i => $act) {
            $dbAct = ['query'=>'查询','create'=>'新增','update'=>'编辑','delete'=>'删除'][$act];
            Db::execute("
                INSERT INTO tf_platform_menu (name, type, `order`, permission, hidden, keep_alive, always_show, 
                    affix, is_iframe, is_hide_tab, show_badge,
                    title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
                VALUES ('cat_{$act}', 3, " . ($i + 1) . ", 'module_article:category:{$act}', 0, 0, 0, 0, 0, 0, 0,
                    '{$dbAct}', 'tenant', 'pc', 0, {$catId}, UUID(), 0, '{$now}', '{$now}')
            ");
        }

        // 文章权限
        foreach (['query', 'create', 'update', 'delete'] as $i => $act) {
            $dbAct = ['query'=>'查询','create'=>'新增','update'=>'编辑','delete'=>'删除'][$act];
            Db::execute("
                INSERT INTO tf_platform_menu (name, type, `order`, permission, hidden, keep_alive, always_show,
                    affix, is_iframe, is_hide_tab, show_badge,
                    title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
                VALUES ('art_{$act}', 3, " . ($i + 1) . ", 'module_article:article:{$act}', 0, 0, 0, 0, 0, 0, 0,
                    '{$dbAct}', 'tenant', 'pc', 0, {$artId}, UUID(), 0, '{$now}', '{$now}')
            ");
        }
    }

    /**
     * 删除插件关联的菜单与权限
     */
    private function deleteMenus(): void
    {
        $names = [
            'article_management',
            'article_category', 'cat_query', 'cat_create', 'cat_update', 'cat_delete',
            'article_list', 'art_query', 'art_create', 'art_update', 'art_delete',
        ];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * 插件启用
     */
    public function enable(array $params = []): void
    {
        // 启用插件时的操作
    }

    /**
     * 插件禁用
     */
    public function disable(array $params = []): void
    {
        // 禁用插件时的操作
    }

    /**
     * 检查表是否存在
     */
    private function tableExists(string $tableName): bool
    {
        $prefix = Db::getConfig('connections.mysql.prefix') ?: '';
        $fullTable = $prefix . $tableName;
        $result = Db::query("SHOW TABLES LIKE '{$fullTable}'");
        return !empty($result);
    }

    /**
     * 删除数据表（带前缀，存在才删）
     */
    private function dropTable(string $tableName): void
    {
        if (!$this->tableExists($tableName)) return;

        $prefix = Db::getConfig('connections.mysql.prefix') ?: '';
        $fullTable = $prefix . $tableName;
        Db::execute("DROP TABLE IF EXISTS `{$fullTable}`");
    }
}
