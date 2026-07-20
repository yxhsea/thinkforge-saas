# ThinkForge SaaS 后端服务

基于 ThinkPHP 8 的多租户 SaaS API 后端。

## 环境要求

- PHP >= 8.0（需 pdo_mysql、redis、mbstring、openssl 扩展）
- Composer 2.0+
- MySQL 8.0+、Redis 6.0+

## 快速启动

```bash
cd server
composer install
cp .example.env .env  # 编辑数据库/Redis 配置
php -S 0.0.0.0:8004 -t public
```

## 多租户核心文件

| 文件 | 职责 |
|---|---|
| app/controller/api/v1/system/Auth.php | 登录 + 租户切换（selectTenant） |
| app/controller/api/v1/platform/TenantController.php | 租户 CRUD（调用 TenantService） |
| app/controller/api/v1/platform/PackageController.php | 套餐 CRUD + 菜单分配 |
| app/controller/api/v1/platform/PluginController.php | 插件市场（按租户安装） |
| app/service/TenantService.php | 租户生命周期（创建/禁用/套餐分配） |
| app/service/PluginService.php | 插件生命周期（含 tenantId 隔离） |

## 默认账号

super / admin123（超管，tenant_id=1）
