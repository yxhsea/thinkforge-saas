# 编码规范与已踩坑记录

## PHP 后端

### 数据库操作

#### 表前缀 tf_

```php
// Model：写无前缀名
class User extends Model {
    protected $name = 'sys_user'; // 实际表 tf_sys_user
}

// Db::name()：自动加前缀
Db::name('platform_tenant')->where('id', 1)->find();

// Db::execute() / Db::query()：原始 SQL，必须写全名
Db::execute("UPDATE tf_platform_tenant SET status=1 WHERE id=?", [1]);
```

#### 事务

```php
Db::startTrans();
try {
    // 多表操作
    Db::commit();
} catch (\Throwable $e) {
    Db::rollback();
    throw $e;
}
```

### JWT 字段

- `is_superuser`（不是 is_superadmin）
- `tenant_id`（租户上下文）
- 登录时从 user 表取 tenant_id；切换租户时用目标 tenant_id 重签

### 多租户字段名速查

| 表 | 关键字段 |
|---|---|
| tf_sys_user | tenant_id, username, name, mobile, is_superuser |
| tf_sys_role | tenant_id, name, code, order, data_scope |
| tf_sys_user_roles | user_id, role_id（表名带 s） |
| tf_sys_role_menus | role_id, menu_id（表名带 s） |
| tf_platform_tenant | name, code, package_id, status(0启用/1停用) |
| tf_platform_package | max_users, max_roles, max_depts, rate_limit |

### 已踩坑

1. **表名带 s**：关联表是 `tf_sys_user_roles` 和 `tf_sys_role_menus`（复数），不是 `tf_sys_user_role`

2. **role 字段名**：排序字段是 `order`（不是 sort），备注字段是 `description`（不是 remark）

3. **user 字段名**：昵称是 `name`（不是 nickname），手机是 `mobile`（不是 phone）

4. **password hash 格式**：seed.sql 的 super 用户用 bcrypt（$2y$10$...），admin 用户用 pbkdf2-sha256，两者格式不同。password_verify 兼容两者，但创建新用户时统一用 bcrypt（password_hash）

5. **JWT payload 字段名**：判断超管用 `is_superuser`，不是 `is_superadmin`

## 前端

### API 请求

```typescript
import { request } from "@utils";
const res = await request({ url: "/xxx/list", method: "get", params });
const data = res.data.data;  // 业务数据在 res.data.data
```

### FaTable

- formatter 必须返回 VNode（用 renderTableOperationCell），不能返回字符串
- 权限指令：v-hasPerm="['module:resource:action']"

### FaDialog

- 用 v-model（不是 v-model:visible）
- 需传 :form-mode 才有底部按钮

### FaTenantSwitcher

顶栏租户切换器组件，调用 select-tenant 接口，切换后自动更新 JWT 和 store。

### 前端 store persist

```typescript
// user.store.ts 持久化配置
persist: {
  pick: [
    "isLogin", "accessToken", "refreshToken",
    "info", "prems", "rememberMe", "currentTenant",
    // ❌ 不要持久化 routeList / hasGetRoute
  ],
}
```
