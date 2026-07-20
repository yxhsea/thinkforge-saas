# CLAUDE.md — AI Agent 开发规范

## 项目概述

ThinkForge SaaS 是基于 **ThinkPHP 8 + Vue 3 + Element Plus + Vite** 的多租户 SaaS 后台管理系统。

**架构模式**：核心（system / platform）+ 8 个独立插件，支持多租户隔离。

- 后端端口：`8004`
- 前端端口：`5191`
- 数据库：MySQL `thinkforge_saas`，端口 `3308`，表前缀 `tf_`
- Redis 端口：`6378`
- 默认账号：`super` / `admin123`
- 登录端点：`POST /api/v1/system/auth/login`

## 多租户核心

### 租户切换

- `GET /system/auth/tenants`：超管返回全部启用租户；普通用户返回自己的租户
- `POST /system/auth/select-tenant { tenant_id }`：超管切换到指定租户，重签 JWT
- JWT payload 字段：`tenant_id`、`is_superuser`（不是 is_superadmin）

### 租户创建（TenantService）

调用 `POST /platform/tenant/create` 时自动完成：
1. 插入 tf_platform_tenant
2. 创建管理员账号（admin/admin123，is_superuser=1）
3. 创建默认角色（管理员 + 员工）
4. 若指定套餐：复制套餐菜单 → 角色权限

### 数据隔离

采用共享数据库 + tenant_id 字段隔离。11 处手动过滤分布在 PluginController(6) / TenantInvoiceController(3) / TicketController(1) / DemoController(1)。

### 关键字段名

| 表 | 字段 |
|---|---|
| tf_sys_user | name(非nickname), mobile(非phone), is_superuser |
| tf_sys_role | order(非sort), description(非remark) |
| 关联表 | tf_sys_user_roles, tf_sys_role_menus（都带 s） |

## 开发规则

### 1. 数据库

- Model 中写无前缀名：`$name = 'sys_user'`
- Db::name() 自动加前缀
- 多租户表必须包含 tenant_id 字段
- 查询必须过滤 tenant_id（超管除外）

### 2. JWT

- Access Token 有效期 2 小时
- 判断超管：`$payload['is_superuser']`
- 租户上下文：`$payload['tenant_id']`

### 3. 前端

- API 请求：`const data = res.data.data`（业务数据在 data.data）
- FaTable formatter 返回 VNode
- FaDialog 用 v-model
- store persist 用 pick 白名单（排除 routeList / hasGetRoute）
- FaTenantSwitcher：顶栏租户切换器

### 4. 插件

- 插件源码在 `server/plugin/module_{code}/`
- 按租户安装（tf_platform_tenant_plugin）
- 安装/卸载后前端需强制刷新（window.location.reload）
- 菜单软删除恢复：安装时必须先恢复 is_deleted=1 的菜单

## 常用命令

```bash
# 启动后端
cd server && php -S 0.0.0.0:8004 -t public

# 启动前端
cd web && pnpm dev

# 重新生成 autoload
cd server && composer dump-autoload

# 打包插件
cd server && bash plugin/module_{code}/pack.sh
```
