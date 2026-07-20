-- ========================================
-- ThinkForge Pro 演示数据种子
-- 用途: 快速恢复出可展示的演示环境
-- 使用: mysql -h127.0.0.1 -P3308 -uroot -p thinkforge_pro < demo_data.sql
-- ========================================

-- 清理旧演示数据（保留 super 和 ADMIN 角色，删其他）
DELETE FROM tf_sys_user WHERE id > 1;
DELETE FROM tf_sys_role WHERE id > 1;
DELETE FROM tf_sys_role_menus WHERE role_id > 1;
DELETE FROM tf_sys_user_roles WHERE user_id > 1;
DELETE FROM tf_sys_dict_type WHERE id > 2;
DELETE FROM tf_sys_dict_data WHERE id > 2;
DELETE FROM tf_sys_params WHERE id > 1;
DELETE FROM tf_sys_notice WHERE id > 2;
DELETE FROM tf_sys_position WHERE id > 1;

-- ========================================
-- 角色数据
-- ========================================
INSERT INTO tf_sys_role (id, uuid, tenant_id, name, code, `order`, status, data_scope, description, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
(2, UUID(), 1, '部门经理', 'DEPT_MANAGER', 2, 0, 2, '本部门及下级部门数据权限', 0, NOW(), NOW(), 1, 1),
(3, UUID(), 1, '普通员工', 'EMPLOYEE', 3, 0, 1, '仅本人数据权限', 0, NOW(), NOW(), 1, 1);

-- 角色菜单权限（部门经理：用户/部门/通知；普通员工：通知查看）
INSERT INTO tf_sys_role_menus (role_id, menu_id) VALUES
-- 部门经理
(2, 2),  -- System 门户
(2, 21), -- 用户管理
(2, 24), -- 部门管理
(2, 28), -- 通知公告
-- 普通员工
(3, 2),  -- System 门户
(3, 28); -- 通知公告

-- ========================================
-- 用户数据
-- ========================================
-- 密码统一: admin123 (bcrypt)
INSERT INTO tf_sys_user (id, uuid, tenant_id, username, name, password, mobile, email, gender, avatar, dept_id, status, is_superuser, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
(2, UUID(), 1, 'manager', '张经理', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '13800138001', 'manager@example.com', '1', NULL, 1, 0, 0, 0, NOW(), NOW(), 1, 1),
(3, UUID(), 1, 'employee1', '李员工', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '13800138002', 'emp1@example.com', '1', NULL, 1, 0, 0, 0, NOW(), NOW(), 1, 1),
(4, UUID(), 1, 'employee2', '王员工', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '13800138003', 'emp2@example.com', '2', NULL, 1, 0, 0, 0, NOW(), NOW(), 1, 1),
(5, UUID(), 1, 'viewer', '访客用户', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '13800138004', 'viewer@example.com', '1', NULL, 1, 0, 0, 0, NOW(), NOW(), 1, 1);

-- 用户角色关联
INSERT INTO tf_sys_user_roles (user_id, role_id) VALUES
(2, 2), -- manager → 部门经理
(3, 3), -- employee1 → 普通员工
(4, 3), -- employee2 → 普通员工
(5, 3); -- viewer → 普通员工

-- ========================================
-- 岗位数据
-- ========================================
INSERT INTO tf_sys_position (id, uuid, tenant_id, name, code, `order`, status, description, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
(2, UUID(), 1, '高级工程师', 'SENIOR_ENG', 1, 0, '技术骨干', 0, NOW(), NOW(), 1, 1),
(3, UUID(), 1, '项目经理', 'PM', 2, 0, '项目管理', 0, NOW(), NOW(), 1, 1),
(4, UUID(), 1, '产品经理', 'PD', 3, 0, '产品规划', 0, NOW(), NOW(), 1, 1),
(5, UUID(), 1, '测试工程师', 'QA', 4, 0, '质量保障', 0, NOW(), NOW(), 1, 1);

-- ========================================
-- 字典数据
-- ========================================
-- 字典类型
INSERT INTO tf_sys_dict_type (id, uuid, tenant_id, dict_name, dict_type, status, description, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
(3, UUID(), 1, '任务状态', 'biz_task_status', 0, '业务任务状态枚举', 0, NOW(), NOW(), 1, 1),
(4, UUID(), 1, '优先级', 'biz_priority', 0, '通用优先级', 0, NOW(), NOW(), 1, 1);

-- 字典数据
INSERT INTO tf_sys_dict_data (id, uuid, tenant_id, dict_type_id, dict_type, dict_label, dict_value, dict_sort, css_class, list_class, is_default, status, description, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
-- 任务状态
(10, UUID(), 1, 3, 'biz_task_status', '待处理', 'PENDING', 1, NULL, 'warning', 1, 0, NULL, 0, NOW(), NOW(), 1, 1),
(11, UUID(), 1, 3, 'biz_task_status', '进行中', 'IN_PROGRESS', 2, NULL, 'primary', 0, 0, NULL, 0, NOW(), NOW(), 1, 1),
(12, UUID(), 1, 3, 'biz_task_status', '已完成', 'COMPLETED', 3, NULL, 'success', 0, 0, NULL, 0, NOW(), NOW(), 1, 1),
(13, UUID(), 1, 3, 'biz_task_status', '已取消', 'CANCELLED', 4, NULL, 'info', 0, 0, NULL, 0, NOW(), NOW(), 1, 1),
-- 优先级
(14, UUID(), 1, 4, 'biz_priority', '高', 'HIGH', 1, NULL, 'danger', 0, 0, NULL, 0, NOW(), NOW(), 1, 1),
(15, UUID(), 1, 4, 'biz_priority', '中', 'MEDIUM', 2, NULL, 'warning', 1, 0, NULL, 0, NOW(), NOW(), 1, 1),
(16, UUID(), 1, 4, 'biz_priority', '低', 'LOW', 3, NULL, 'info', 0, 0, NULL, 0, NOW(), NOW(), 1, 1);

-- ========================================
-- 参数配置
-- ========================================
INSERT INTO tf_sys_params (id, uuid, tenant_id, config_name, config_key, config_value, config_type, status, description, is_deleted, created_time, updated_time, created_id, updated_id) VALUES
(2, UUID(), 1, '系统名称', 'sys.app.name', 'ThinkForge Pro', 1, 0, '前端显示的系统标题', 0, NOW(), NOW(), 1, 1),
(3, UUID(), 1, '数据保留天数', 'sys.data.retention', '90', 1, 0, '日志/临时数据保留天数', 0, NOW(), NOW(), 1, 1),
(4, UUID(), 1, '文件上传大小限制(MB)', 'sys.upload.max_size', '10', 1, 0, '单文件上传大小限制', 0, NOW(), NOW(), 1, 1);

-- ========================================
-- 通知公告
-- ========================================
INSERT INTO tf_sys_notice (id, uuid, tenant_id, notice_title, notice_content, notice_type, status, created_id, updated_id, is_deleted, created_time, updated_time) VALUES
(3, UUID(), 1, '【重要】系统升级维护通知', '<p>定于本周六凌晨 2:00-6:00 进行系统升级维护，期间系统将暂停服务。请提前做好数据备份和工作安排。</p><p>如有疑问，请联系技术支持。</p>', '1', 0, 1, 1, 0, NOW(), NOW()),
(4, UUID(), 1, '功能更新：新增 RBAC 权限管理', '<p>本次更新新增了细粒度的权限管理功能，支持：</p><ul><li>菜单级权限控制</li><li>动作级权限控制（增删改查）</li><li>数据权限范围（本人/本部门/全部）</li></ul><p>详见用户手册。</p>', '2', 0, 1, 1, 0, NOW(), NOW()),
(5, UUID(), 1, '员工福利政策调整', '<p>经管理层批准，现调整以下福利政策：</p><ol><li>年假天数增加至 15 天</li><li>新增生日福利：当月生日员工可领取 500 元购物卡</li><li>每季度团建活动预算上调 20%</li></ol>', '2', 0, 1, 1, 0, NOW(), NOW());

-- ========================================
-- 恢复自增 ID（避免冲突）
-- ========================================
ALTER TABLE tf_sys_user AUTO_INCREMENT = 10;
ALTER TABLE tf_sys_role AUTO_INCREMENT = 10;
ALTER TABLE tf_sys_position AUTO_INCREMENT = 10;
ALTER TABLE tf_sys_dict_type AUTO_INCREMENT = 10;
ALTER TABLE tf_sys_dict_data AUTO_INCREMENT = 20;
ALTER TABLE tf_sys_params AUTO_INCREMENT = 10;
ALTER TABLE tf_sys_notice AUTO_INCREMENT = 10;

-- ========================================
-- 完成
-- ========================================
SELECT '演示数据导入完成！' AS message;
SELECT '默认账号密码:' AS tip;
SELECT 'super / admin123 (超管)' AS account_1;
SELECT 'manager / admin123 (部门经理)' AS account_2;
SELECT 'employee1 / admin123 (普通员工)' AS account_3;
