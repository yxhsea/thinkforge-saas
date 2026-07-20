# 项目架构

## 技术栈

| 层 | 技术 | 版本 |
|---|---|---|
| 后端框架 | ThinkPHP | 8.x |
| 数据库 | MySQL | 8.0+，前缀 tf_ |
| 缓存 | Redis | 6.0+ |
| 认证 | JWT | Access 2h / Refresh 7d |
| 前端框架 | Vue | 3.5+ |
| UI 组件库 | Element Plus | 最新 |
| 构建工具 | Vite | 7+ |
| 包管理 | pnpm | 11+ |

## 目录结构

```
thinkforge-saas/
├── server/                      # 后端 (ThinkPHP 8)
│   ├── app/
│   │   ├── controller/api/v1/
│   │   │   ├── system/          # 核心系统控制器
│   │   │   │   ├── Auth.php          # 认证（登录/登出/刷新/租户切换）
│   │   │   │   ├── UserController.php
│   │   │   │   ├── RoleController.php
│   │   │   │   ├── MenuController.php (system 内置菜单)
│   │   │   │   └── ...
│   │   │   ├── platform/        # 平台管理控制器（多租户核心）
│   │   │   │   ├── TenantController.php    # 租户 CRUD
│   │   │   │   ├── PackageController.php   # 套餐 CRUD + 菜单分配
│   │   │   │   ├── PluginController.php    # 插件市场（按租户安装）
│   │   │   │   ├── OrderController.php     # 订单管理
│   │   │   │   ├── InvoiceController.php   # 发票管理
│   │   │   │   ├── EmailController.php     # 邮件配置
│   │   │   │   └── MenuController.php      # 平台菜单管理
│   │   │   └── example/
│   │   ├── model/               # 28+ 模型
│   │   ├── service/
│   │   │   ├── PluginService.php     # 插件生命周期（含 tenantId 隔离）
│   │   │   ├── PluginDownloader.php
│   │   │   └── TenantService.php    # 租户生命周期（创建/禁用/套餐分配）
│   │   ├── common/              # Result, JwtUtil, Captcha
│   │   └── middleware/          # Cors, Rbac, PluginGuard, AuditLog
│   ├── config/
│   ├── plugin/                  # 8 个独立插件源码
│   ├── route/app.php
│   ├── database/
│   │   ├── schema.sql           # 核心表结构
│   │   └── seed.sql             # 种子数据（5租户 + 4套餐 + 用户/角色/菜单）
│   └── composer.json
├── web/                         # 前端 (Vue 3 + Element Plus)
│   ├── src/
│   │   ├── api/                 # 接口封装
│   │   ├── components/          # Fa 前缀组件（60+）
│   │   ├── views/
│   │   │   ├── module_system/       # 核心系统页面
│   │   │   └── module_platform/     # 平台管理页面
│   │   │       ├── tenant/              # 租户管理
│   │   │       ├── package/             # 套餐管理
│   │   │       ├── plugin/              # 插件市场
│   │   │       ├── order/               # 订单管理
│   │   │       ├── invoice/             # 发票管理
│   │   │       └── email/               # 邮件配置
│   │   ├── store/               # Pinia（含 currentTenant 状态）
│   │   ├── router/              # 动态路由 + 插件路由自动发现
│   │   └── utils/
│   └── package.json
├── plugins/                     # 8 个打包好的插件 zip
└── docs/
```

## 多租户架构

### 租户切换流程

```
超管登录（POST /system/auth/login）
  → JWT payload: { sub, tenant_id: 1, is_superuser: true }
  → 前端 store 保存 token + tenants 列表

获取租户列表（GET /system/auth/tenants）
  → 超管：返回全部启用租户
  → 普通用户：仅返回自己的租户

切换租户（POST /system/auth/select-tenant { tenant_id }）
  → 超管：可切换到任意启用租户
  → 普通用户：忽略入参（固定自己的租户）
  → 返回新 JWT（tenant_id 已更新）
```

### 数据隔离方式

采用**共享数据库 + tenant_id 字段隔离**：

- 所有业务表包含 `tenant_id` 字段
- 核心控制器在查询时手动加 `->where('tenant_id', $auth['tenant_id'])` 条件
- 超管（is_superuser=1）可跨租户操作

当前 11 处手动 tenant_id 过滤分布在：
- PluginController（6 处）—— 插件按租户安装/启停
- TenantInvoiceController（3 处）—— 发票按租户隔离
- TicketController（1 处）—— 工单按租户隔离
- DemoController（1 处）—— 示例数据隔离

### 租户创建流程（TenantService）

```
POST /platform/tenant/create { name, code, package_id }
  → TenantService::createTenant()
    → 插入 tf_platform_tenant
    → 创建管理员账号（admin/admin123, is_superuser=1）
    → 创建默认角色（管理员 + 员工）
    → 绑定用户-角色
    → 若指定套餐：复制套餐菜单 → 角色权限
    → 全部在事务中完成（失败回滚）
```

### 套餐管理

```
套餐定义（tf_platform_package）
  → max_users / max_roles / max_depts  —— 资源配额
  → rate_limit                         —— API 速率限制

套餐菜单（tf_platform_package_menu）
  → 套餐关联的菜单 ID 列表

租户分配套餐
  → tf_platform_tenant.package_id 指向套餐
  → TenantService::assignPackage() 复制菜单权限到租户角色
```

## 中间件链

```
请求 → Cors（跨域）
      → Rbac（JWT 校验 + 路由白名单）
      → PluginGuard（插件路由校验，超管放行）
      → AuditLog（操作日志记录）
      → Controller
```

## 数据库表（核心）

| 类别 | 表 | 说明 |
|---|---|---|
| 租户 | tf_platform_tenant | 租户信息（5 条种子） |
| 套餐 | tf_platform_package | 套餐定义（4 条种子） |
| 套餐菜单 | tf_platform_package_menu | 套餐-菜单关联 |
| 租户插件 | tf_platform_tenant_plugin | 租户已安装插件（按 tenant_id 隔离） |
| 用户 | tf_sys_user | 用户（唯一索引: tenant_id + username） |
| 角色 | tf_sys_role | 角色（按 tenant_id 隔离） |
| 用户角色 | tf_sys_user_roles | 用户-角色关联 |
| 角色菜单 | tf_sys_role_menus | 角色-菜单权限 |
| 菜单 | tf_platform_menu | 菜单树（全局共享，按角色权限过滤） |
| 插件 | tf_platform_plugin | 插件注册表 |
| 订单 | tf_platform_order | 租户订单 |
| 发票 | tf_platform_invoice | 租户发票 |
