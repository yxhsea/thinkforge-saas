# ThinkForge SaaS

基于 **ThinkPHP 8 + Vue 3 + Element Plus + Vite** 的多租户 SaaS 后台管理系统。

完整多租户隔离 + 插件化架构，支持租户管理、套餐分配、租户切换、插件按租户独立安装/启停。

## 功能特色

- **多租户隔离**：超管可创建租户、分配套餐、切换租户上下文；数据按 tenant_id 隔离
- **租户生命周期**：创建租户自动初始化管理员账号 + 默认角色 + 套餐菜单权限
- **套餐管理**：基础版/标准版/专业版/企业版，按套餐分配菜单权限和资源配额
- **插件机制**：8 个内置插件，按租户独立安装/卸载/启停
- **RBAC 权限**：用户/角色/菜单/部门/岗位/字典/参数/通知/工单/日志
- **JWT 认证**：Access 2h / Refresh 7d，支持租户切换后重签 token

## 多租户架构

```
超管登录（is_superuser=1）
  ↓
获取租户列表 → GET /api/v1/system/auth/tenants
  ↓
切换租户 → POST /api/v1/system/auth/select-tenant { tenant_id }
  ↓
签发带新 tenant_id 的 JWT → 后续请求按此 tenant_id 隔离
```

创建租户时 TenantService 自动完成：
1. 插入 tf_platform_tenant 记录
2. 创建该租户管理员账号（admin/admin123，is_superuser=1）
3. 创建默认角色（租户管理员 + 普通员工）
4. 若指定套餐，复制套餐菜单权限到管理员角色

## 快速启动

```bash
# 后端
cd server
composer install
# 导入数据库
mysql -u root -p thinkforge_saas < database/schema.sql
mysql -u root -p thinkforge_saas < database/seed.sql
# 配置 .env（数据库连接等）
php -S 0.0.0.0:8004 -t public

# 前端
cd web
pnpm install
pnpm dev
```

浏览器打开 `http://localhost:5191/web/`，默认账号 `super` / `admin123`

## 端口分配

| 服务 | 端口 |
|---|---|
| 后端 API | 8004 |
| 前端 Dev | 5191 |
| MySQL | 3308 |
| Redis | 6378 |

## 详细文档

- [安装指南](docs/INSTALL.md) — 环境要求、部署步骤、常见问题
- [项目架构](docs/architecture.md) — 目录结构、多租户架构、中间件链、数据库表
- [二次开发](docs/development.md) — 新增核心模块/插件的完整流程
- [编码规范](docs/coding-conventions.md) — PHP/前端约定、已踩坑记录
- [插件开发](docs/plugin-development.md) — 从零开发一个插件的完整流程

## 技术栈

| 层 | 技术 |
|---|---|
| 后端 | ThinkPHP 8.x (PHP 8.0+) |
| 数据库 | MySQL 8.0+，表前缀 tf_ |
| 缓存 | Redis 6.0+ |
| 前端 | Vue 3.5+ / TypeScript / Element Plus |
| 构建 | Vite 7+ |
| 包管理 | pnpm 11+ / Composer 2+ |

## License

Apache-2.0
