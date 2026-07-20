<?php
declare(strict_types=1);

namespace plugin\module_generator;

use think\facade\Db;

/**
 * 代码生成器插件 - 安装/卸载钩子
 */
class PluginHook
{
    /**
     * 插件安装：创建数据表 + 菜单
     */
    public function install(array $params = []): void
    {
        // 代码生成表
        if (!$this->tableExists('gen_table')) {
            Db::execute("
                CREATE TABLE `tf_gen_table` (
                    `id` int NOT NULL AUTO_INCREMENT COMMENT '主键ID',
                    `table_name` varchar(200) NOT NULL COMMENT '表名称',
                    `table_comment` varchar(500) DEFAULT NULL COMMENT '表描述',
                    `class_name` varchar(100) NOT NULL COMMENT '实体类名称',
                    `package_name` varchar(100) DEFAULT NULL COMMENT '生成包路径',
                    `module_name` varchar(30) DEFAULT NULL COMMENT '生成模块名',
                    `business_name` varchar(30) DEFAULT NULL COMMENT '生成业务名',
                    `function_name` varchar(100) DEFAULT NULL COMMENT '生成功能名',
                    `sub_table_name` varchar(64) DEFAULT NULL COMMENT '关联子表的表名',
                    `sub_table_fk_name` varchar(64) DEFAULT NULL COMMENT '子表关联的外键名',
                    `parent_menu_id` int DEFAULT NULL COMMENT '父菜单ID',
                    `status` int NOT NULL DEFAULT 0 COMMENT '状态(0:启用 1:停用)',
                    `description` text COMMENT '备注',
                    `uuid` varchar(64) NOT NULL COMMENT 'UUID',
                    `is_deleted` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否已删除',
                    `created_time` datetime NOT NULL COMMENT '创建时间',
                    `updated_time` datetime NOT NULL COMMENT '更新时间',
                    `deleted_time` datetime DEFAULT NULL COMMENT '删除时间',
                    `tenant_id` int NOT NULL DEFAULT 1 COMMENT '租户ID',
                    `created_id` int DEFAULT NULL COMMENT '创建人ID',
                    `updated_id` int DEFAULT NULL COMMENT '更新人ID',
                    `deleted_id` int DEFAULT NULL COMMENT '删除人ID',
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `ix_gen_table_uuid` (`uuid`),
                    KEY `ix_gen_table_is_deleted` (`is_deleted`),
                    KEY `ix_gen_table_tenant_id` (`tenant_id`),
                    KEY `ix_gen_table_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='代码生成表';
            ");
        }

        // 代码生成表字段
        if (!$this->tableExists('gen_table_column')) {
            Db::execute("
                CREATE TABLE `tf_gen_table_column` (
                    `id` int NOT NULL AUTO_INCREMENT COMMENT '主键ID',
                    `column_name` varchar(200) NOT NULL COMMENT '列名称',
                    `column_comment` varchar(500) DEFAULT NULL COMMENT '列描述',
                    `column_type` varchar(100) NOT NULL COMMENT '列类型',
                    `column_length` varchar(50) DEFAULT NULL COMMENT '列长度',
                    `column_default` varchar(200) DEFAULT NULL COMMENT '列默认值',
                    `is_pk` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否主键',
                    `is_increment` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否自增',
                    `is_nullable` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否允许为空',
                    `is_unique` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否唯一',
                    `python_type` varchar(100) DEFAULT NULL COMMENT 'Python类型',
                    `python_field` varchar(200) DEFAULT NULL COMMENT 'Python字段名',
                    `is_insert` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否为新增字段',
                    `is_edit` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否编辑字段',
                    `is_list` tinyint(1) NOT NULL DEFAULT 1 COMMENT '是否列表字段',
                    `is_query` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否查询字段',
                    `query_type` varchar(50) DEFAULT NULL COMMENT '查询方式',
                    `html_type` varchar(100) DEFAULT NULL COMMENT '前端显示类型',
                    `dict_type` varchar(200) DEFAULT NULL COMMENT '前端对应字典类型',
                    `sort` int NOT NULL DEFAULT 0 COMMENT '排序',
                    `table_id` int NOT NULL COMMENT '归属表编号',
                    `status` int NOT NULL DEFAULT 0 COMMENT '状态(0:启用 1:停用)',
                    `description` text COMMENT '备注',
                    `uuid` varchar(64) NOT NULL COMMENT 'UUID',
                    `is_deleted` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否已删除',
                    `created_time` datetime NOT NULL COMMENT '创建时间',
                    `updated_time` datetime NOT NULL COMMENT '更新时间',
                    `deleted_time` datetime DEFAULT NULL COMMENT '删除时间',
                    `tenant_id` int NOT NULL DEFAULT 1 COMMENT '租户ID',
                    `created_id` int DEFAULT NULL COMMENT '创建人ID',
                    `updated_id` int DEFAULT NULL COMMENT '更新人ID',
                    `deleted_id` int DEFAULT NULL COMMENT '删除人ID',
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `ix_gen_table_column_uuid` (`uuid`),
                    KEY `ix_gen_table_column_table_id` (`table_id`),
                    KEY `ix_gen_table_column_is_deleted` (`is_deleted`),
                    KEY `ix_gen_table_column_tenant_id` (`tenant_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='代码生成表字段';
            ");
        }

        // 插入菜单数据
        $this->insertMenusIfNotExists();
    }

    /**
     * 插件卸载：删除数据表 + 清除菜单
     */
    public function uninstall(array $params = []): void
    {
        $this->dropTable('gen_table_column');
        $this->dropTable('gen_table');
        $this->deleteMenus();
    }

    /**
     * 插入菜单与权限记录
     */
    private function insertMenusIfNotExists(): void
    {
        $exists = Db::name('platform_menu')
            ->where('name', 'generator_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 恢复软删除的旧菜单记录（如果是卸载后重新安装）
        $names = [
            'generator_management', 'generator_gencode',
            'gen_import', 'gen_create', 'gen_update', 'gen_delete', 'gen_preview', 'gen_output',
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
            ->where('name', 'generator_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        // 父菜单
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, icon, route_name, route_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, uuid, is_deleted, created_time, updated_time)
            VALUES ('generator_management', 1, 60, 'ri:code-box-line', 'GeneratorManagement', '/generator',
                0, 0, 1, 0, 0, 0, 0,
                '代码生成', 'tenant', 'pc', 0, UUID(), 0, '{$now}', '{$now}')
        ");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 代码生成列表
        Db::execute("
            INSERT INTO tf_platform_menu (name, type, `order`, permission, icon, route_name, route_path, component_path,
                hidden, keep_alive, always_show, affix, is_iframe, is_hide_tab, show_badge,
                title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
            VALUES ('generator_gencode', 2, 1, 'module_generator:gencode:query', 'ri:file-code-line', 'GeneratorGencode',
                '/generator/gencode', 'module_generator/gencode/index',
                0, 1, 0, 0, 0, 0, 0,
                '代码生成', 'tenant', 'pc', 0, {$parentId}, UUID(), 0, '{$now}', '{$now}')
        ");
        $genId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 权限按钮
        $perms = [
            ['gen_import', 'module_generator:gencode:import', '导入', 1],
            ['gen_create', 'module_generator:gencode:create', '新增', 2],
            ['gen_update', 'module_generator:gencode:update', '编辑', 3],
            ['gen_delete', 'module_generator:gencode:delete', '删除', 4],
            ['gen_preview', 'module_generator:gencode:preview', '预览', 5],
            ['gen_output', 'module_generator:gencode:output', '生成', 6],
        ];
        foreach ($perms as $p) {
            Db::execute("
                INSERT INTO tf_platform_menu (name, type, `order`, permission, hidden, keep_alive, always_show,
                    affix, is_iframe, is_hide_tab, show_badge,
                    title, scope, client, status, parent_id, uuid, is_deleted, created_time, updated_time)
                VALUES ('{$p[0]}', 3, {$p[3]}, '{$p[1]}', 0, 0, 0, 0, 0, 0, 0,
                    '{$p[2]}', 'tenant', 'pc', 0, {$genId}, UUID(), 0, '{$now}', '{$now}')
            ");
        }
    }

    /**
     * 删除插件关联的菜单
     */
    private function deleteMenus(): void
    {
        $names = [
            'generator_management',
            'generator_gencode',
            'gen_import', 'gen_create', 'gen_update', 'gen_delete', 'gen_preview', 'gen_output',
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
    }

    /**
     * 插件禁用
     */
    public function disable(array $params = []): void
    {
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
     * 删除数据表
     */
    private function dropTable(string $tableName): void
    {
        if (!$this->tableExists($tableName)) return;

        $prefix = Db::getConfig('connections.mysql.prefix') ?: '';
        $fullTable = $prefix . $tableName;
        Db::execute("DROP TABLE IF EXISTS `{$fullTable}`");
    }
}
