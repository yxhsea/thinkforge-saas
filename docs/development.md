# 二次开发指南

## 核心概念

ThinkForge SaaS 分为三层代码：

- **核心层**（system）：系统管理，所有租户共享
- **平台层**（platform）：多租户管理，仅超管可见（租户/套餐/插件/订单/发票）
- **插件层**：8 个独立插件，按租户安装

### 开发模式选择

| 场景 | 方式 |
|---|---|
| 新增核心功能 | 在 system 下新增 Controller + 前端 module_system |
| 新增平台管理功能 | 在 platform 下新增 Controller + 前端 module_platform |
| 新增独立业务模块 | 开发插件（见 plugin-development.md） |

## 示例：新增「公告管理」核心模块

### 1. 后端

#### 建表

```sql
CREATE TABLE `tf_announcement` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL COMMENT '租户ID',
  `title` varchar(200) NOT NULL,
  `content` text,
  `status` tinyint NOT NULL DEFAULT 0 COMMENT '0:启用 1:停用',
  `created_time` datetime NOT NULL,
  `updated_time` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

注意：多租户隔离的表必须包含 `tenant_id` 字段。

#### Controller

```php
// server/app/controller/api/v1/system/AnnouncementController.php
namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;
use think\Response;

class AnnouncementController
{
    private function auth(): ?array { /* ... */ }

    public function list(): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();
        $tenantId = (int)$auth['tenant_id'];  // ← 租户隔离

        $page = (int)request()->param('page', 1);
        $pageSize = (int)request()->param('page_size', 20);

        $total = Db::name('announcement')
            ->where('tenant_id', $tenantId)   // ← 必须过滤
            ->count();
        $items = Db::name('announcement')
            ->where('tenant_id', $tenantId)   // ← 必须过滤
            ->page($page, $pageSize)
            ->select();

        return Result::success(['total' => $total, 'items' => $items->toArray()]);
    }
}
```

#### 路由

```php
// server/route/app.php 的 system group 内
Route::get ('announcement/list',   'api.v1.system.AnnouncementController/list');
Route::post('announcement/create', 'api.v1.system.AnnouncementController/create');
```

### 2. 前端

#### API 封装

```typescript
// web/src/api/module_system/announcement.ts
import { request } from "@utils";
export const AnnouncementAPI = {
  list: (params: any) => request({ url: "/announcement/list", method: "get", params }),
  create: (data: any) => request({ url: "/announcement/create", method: "post", data }),
};
```

#### 页面

在 `web/src/views/module_system/announcement/` 下创建 index.vue，使用 FaTable + FaDialog 组件。

## 多租户开发注意事项

### 1. 查询必须过滤 tenant_id

```php
// ✅ 正确：按租户隔离
$items = Db::name('announcement')
    ->where('tenant_id', $auth['tenant_id'])
    ->select();

// ❌ 错误：泄露其他租户数据
$items = Db::name('announcement')->select();
```

### 2. 超管可跨租户

```php
$auth = self::auth();
$isSuperuser = (bool)($auth['is_superuser'] ?? false);
$tenantId = (int)$auth['tenant_id'];

// 超管可以查看所有租户的数据
$query = Db::name('announcement');
if (!$isSuperuser) {
    $query->where('tenant_id', $tenantId);
}
```

### 3. 创建数据必须带 tenant_id

```php
Db::name('announcement')->insert([
    'tenant_id'    => $auth['tenant_id'],   // ← 必须设置
    'title'        => $title,
    'content'      => $content,
    'created_time' => date('Y-m-d H:i:s'),
]);
```

### 4. 使用 TenantService 创建租户

不要直接 `Db::name('platform_tenant')->insert()`，应调用：

```php
$result = (new TenantService())->createTenant([
    'name' => '新租户',
    'code' => 'new_tenant',
    'package_id' => 1,
]);
// 自动完成：建租户 + 管理员 + 角色 + 菜单权限
```
