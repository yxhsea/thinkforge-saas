# 插件开发完整指南

## 插件机制概述

ThinkForge Pro 的插件系统支持前后端一体化插件的安装、卸载、启用、禁用。

### 核心流程

```
打包 zip → 上传部署代码 → 点击安装(建表+菜单) → 使用
                                         ↕
                                    启用/禁用(控制菜单显隐)
                                         ↕
                                    卸载(删表+删菜单)
```

### 关键组件

| 组件 | 文件 | 职责 |
|---|---|---|
| `PluginService` | `app/service/PluginService.php` | 路由加载、安装/卸载/启禁、执行钩子 |
| `PluginDownloader` | `app/service/PluginDownloader.php` | zip 解压、文件部署、autoload 刷新 |
| `PluginHook` | `plugin/module_xxx/PluginHook.php` | 生命周期钩子（建表/菜单） |
| `PluginGuard` | `app/middleware/PluginGuard.php` | 插件守卫中间件 |

---

## 插件目录结构

一个完整的插件包含前后端两部分：

```
server/plugin/module_{code}/           ← 后端
├── PluginHook.php                     ← 生命周期钩子（必须）
├── route.php                          ← 路由定义（必须）
├── pack.sh                            ← 打包脚本
└── {resource}/{Resource}Controller.php ← 业务控制器

web/src/views/module_{code}/           ← 前端页面
├── plugin.ts                          ← 插件路由声明（必须）
└── {resource}/index.vue               ← 页面组件

web/src/api/module_{code}/             ← 前端 API
└── {resource}.ts                      ← API 请求封装
```

### 命名规则

| 概念 | 格式 | 示例 |
|---|---|---|
| 插件 code | 小写下划线 | `article`、`generator` |
| 后端目录 | `module_{code}` | `module_article` |
| 命名空间 | `plugin\module_{code}` | `plugin\module_article` |
| 权限前缀 | `module_{code}` | `module_article:category:query` |
| 数据库表 | `tf_{业务名}` | `tf_article`、`tf_article_category` |
| 前端目录 | `module_{code}` | `module_article` |

---

## 从零开发一个插件

以"文章管理"为例，完整步骤如下：

### 第 1 步：创建后端插件目录

```bash
mkdir -p server/plugin/module_article/category
mkdir -p server/plugin/module_article/article
```

### 第 2 步：编写 PluginHook.php

```php
<?php
declare(strict_types=1);

namespace plugin\module_article;

use think\facade\Db;

class PluginHook
{
    /**
     * 安装：建表 + 写菜单
     */
    public function install(array $params = []): void
    {
        $tenantId = $params['tenant_id'] ?? 0;

        // 建表（幂等：先检测是否存在）
        if (!$this->tableExists('article_category')) {
            Db::execute("
                CREATE TABLE `tf_article_category` (
                    `id` int NOT NULL AUTO_INCREMENT,
                    `name` varchar(64) NOT NULL DEFAULT '',
                    -- ...其他字段...
                    `is_deleted` tinyint NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='文章分类表';
            ");
        }

        // 写菜单（幂等）
        $this->insertMenusIfNotExists();
    }

    /**
     * 卸载：删表 + 清菜单
     */
    public function uninstall(array $params = []): void
    {
        $this->dropTable('article');
        $this->dropTable('article_category');
        $this->deleteMenus();
    }

    public function enable(array $params = []): void {}
    public function disable(array $params = []): void {}

    // --- 私有辅助方法 ---

    private function insertMenusIfNotExists(): void
    {
        // 检查是否已存在（幂等）
        $exists = Db::name('platform_menu')
            ->where('name', 'article_management')
            ->where('is_deleted', 0)
            ->find();
        if ($exists) return;

        $now = date('Y-m-d H:i:s');

        // 1. 父菜单（type=1 目录，type=2 菜单，type=3 按钮）
        Db::execute("INSERT INTO tf_platform_menu (...) VALUES (...)");
        $parentId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 2. 子菜单（页面）
        Db::execute("INSERT INTO tf_platform_menu (...) VALUES (...)");
        $childId = Db::query("SELECT LAST_INSERT_ID() AS id")[0]['id'];

        // 3. 权限按钮（type=3）
        foreach (['query', 'create', 'update', 'delete'] as $act) {
            Db::execute("INSERT INTO tf_platform_menu (...) VALUES (...)");
        }
    }

    private function deleteMenus(): void
    {
        $names = ['article_management', 'article_category', 'cat_query', ...];
        Db::name('platform_menu')
            ->whereIn('name', $names)
            ->update(['is_deleted' => 1, 'deleted_time' => date('Y-m-d H:i:s')]);
    }

    private function tableExists(string $name): bool
    {
        $prefix = Db::getConfig('connections.mysql.prefix') ?: '';
        return !empty(Db::query("SHOW TABLES LIKE '{$prefix}{$name}'"));
    }

    private function dropTable(string $name): void
    {
        if (!$this->tableExists($name)) return;
        $prefix = Db::getConfig('connections.mysql.prefix') ?: '';
        Db::execute("DROP TABLE IF EXISTS `{$prefix}{$name}`");
    }
}
```

### 第 3 步：编写 route.php

```php
<?php
use think\facade\Route;

Route::group('article', function () {
    Route::get   ('category/list',       'plugin\module_article\category\CategoryController/list');
    Route::post  ('category/create',     'plugin\module_article\category\CategoryController/create');
    Route::put   ('category/update/:id', 'plugin\module_article\category\CategoryController/update');
    Route::delete('category/delete',     'plugin\module_article\category\CategoryController/delete');
    // ...
});
```

### 第 4 步：编写 Controller

```php
<?php
declare(strict_types=1);

namespace plugin\module_article\category;  // 注意命名空间

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\ArticleCategory;
use think\facade\Db;

class CategoryController extends BaseController
{
    public function list(): \think\Response
    {
        // 鉴权
        if (!$this->getAuth()) return Result::unauthorized();

        // 分页查询
        $list = ArticleCategory::where('is_deleted', 0)
            ->order('id', 'desc')
            ->paginate([...]);

        return Result::success([
            'items' => $list->items(),
            'total' => $list->total(),
        ]);
    }

    // ... create / update / delete

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
```

### 第 5 步：编写前端 API

```typescript
// web/src/api/module_article/category.ts
import { request } from "@utils";

const API_PATH = "/article/category";

export const CategoryAPI = {
  list: (params: any) => request({ url: `${API_PATH}/list`, method: "get", params }),
  create: (data: any) => request({ url: `${API_PATH}/create`, method: "post", data }),
  update: (id: number, data: any) => request({ url: `${API_PATH}/update/${id}`, method: "put", data }),
  delete: (ids: number[]) => request({ url: `${API_PATH}/delete`, method: "delete", data: { ids } }),
};
```

### 第 6 步：编写前端页面

```vue
<!-- web/src/views/module_article/category/index.vue -->
<template>
  <FaTable :columns="columns" :data="tableData" v-model:page-no="pageNo" v-model:page-size="pageSize">
    <template #left>
      <FaTableHeaderLeft>
        <ElButton v-hasPerm="['module_article:category:create']" @click="openCreate">新增</ElButton>
      </FaTableHeaderLeft>
    </template>
  </FaTable>
</template>

<script setup lang="ts">
import { ref, onMounted, h } from "vue";
import { CategoryAPI } from "@/api/module_article/category";
import { renderTableOperationCell } from "@/components/base/fa-table/helper";

const tableData = ref([]);
const pageNo = ref(1);
const pageSize = ref(10);

const columns = [
  { prop: "name", label: "分类名称" },
  {
    prop: "operation",
    label: "操作",
    formatter: (row: any) => renderTableOperationCell([
      { key: "edit", label: "编辑", artType: "edit", run: () => openEdit(row) },
      { key: "delete", label: "删除", artType: "delete", run: () => handleDelete(row) },
    ]),
  },
];

async function fetchData() {
  const res = await CategoryAPI.list({ page_no: pageNo.value, page_size: pageSize.value });
  tableData.value = res.data.data.items;  // 注意：res.data.data
}

onMounted(fetchData);
</script>
```

### 第 7 步：编写 pack.sh

参考 `server/plugin/module_article/pack.sh`，修改 PLUGIN_NAME 和 VERSION。

### 第 8 步：执行 dump-autoload

```bash
cd server && composer dump-autoload
```

### 第 9 步：打包并测试

```bash
cd server && bash plugin/module_article/pack.sh
# 输出：/plugins/article-1.0.0.zip
```

---

## 插件生命周期

### install（安装）

```
用户点击"安装"
  → PluginService::install($pluginId, $tenantId)
    → 写入 tf_platform_tenant_plugin 记录
    → runHook($code, 'install', {tenant_id})
      → PluginHook::install()
        → 建表（幂等）
        → 写菜单（幂等）
  → 前端自动刷新 getUserInfo() → 菜单出现
```

### uninstall（卸载）

```
用户点击"卸载"
  → PluginService::uninstall($pluginId, $tenantId)
    → 删除 tf_platform_tenant_plugin 记录（物理删除）
    → runHook($code, 'uninstall')
      → PluginHook::uninstall()
        → DROP TABLE（物理删除数据）
        → 软删除菜单（is_deleted=1）
  → 前端自动刷新 getUserInfo() → 菜单消失
```

### toggle（启用/禁用）

```
用户点击"启用/禁用"
  → PluginController::toggle()
    → 更新 tf_platform_tenant_plugin.enabled 字段
  → 前端自动刷新 getUserInfo()
  → currentInfo() 查询 enabled=0 的插件，过滤对应菜单
```

### delete（删除）

```
用户点击"删除"
  → PluginController::delete()
    → 删除后端代码 plugin/module_{code}/
    → 删除前端代码 views/module_{code}/ 和 api/module_{code}/
    → composer dump-autoload
    → 软删除 tf_platform_plugin 记录
```

### upload（上传）

```
用户点击"上传插件" → 选择 zip
  → PluginController::upload()
    → PluginDownloader::installFromLocalZip()
      → 解压 zip
      → 复制后端文件到 plugin/module_{code}/
      → 复制前端文件到 views/module_{code}/ 和 api/module_{code}/
      → composer dump-autoload
    → 写入/更新 tf_platform_plugin 记录
  → 插件出现在列表中（未安装状态）
  → 用户点击"安装" → 执行 install 流程
```

---

## 菜单写入详解

### tf_platform_menu 表关键字段

| 字段 | 说明 | 示例 |
|---|---|---|
| `name` | 菜单标识（英文） | `article_management` |
| `type` | 类型：1=目录 2=菜单 3=按钮 | `1` |
| `order` | 排序 | `50` |
| `permission` | 权限标识（type=2/3 必填） | `module_article:category:query` |
| `icon` | 图标 | `ri:article-line` |
| `route_name` | 路由名称 | `ArticleManagement` |
| `route_path` | 路由路径 | `/article` |
| `component_path` | 组件路径（type=2 必填） | `module_article/category/index` |
| `title` | 显示名称 | `文章管理` |
| `parent_id` | 父菜单 ID | `NULL` 或父 ID |
| `status` | 状态 | `0`（正常） |

### 权限命名规范

```
module_{code}:{resource}:{action}

示例：
module_article:category:query    查询
module_article:category:create   新增
module_article:category:update   编辑
module_article:category:delete   删除
```

### 菜单层级

```
type=1 目录（文章管理）     ← parent_id=NULL
  └─ type=2 菜单（分类列表） ← parent_id=目录ID
       ├─ type=3 按钮（查询） ← parent_id=菜单ID
       ├─ type=3 按钮（新增）
       ├─ type=3 按钮（编辑）
       └─ type=3 按钮（删除）
```

---

## 插件禁用时的菜单过滤

`UserController::currentInfo()` 中实现了菜单过滤：

```php
// 查询当前租户 enabled=0 的插件
$disabledPluginCodes = TenantPlugin::alias('tp')
    ->join('tf_platform_plugin p', 'p.id = tp.plugin_id')
    ->where('tp.tenant_id', $tenantId)
    ->where('tp.enabled', 0)
    ->column('p.code');

// 过滤条件：
// 1. permission 不以 module_{code}: 开头（排除子菜单和按钮）
// 2. name 不等于 {code}_management（排除父菜单）
// 注意 NULL 处理：permission IS NULL OR permission NOT LIKE '...'
```

---

## Checklist：新插件开发完成检查

- [ ] PluginHook.php 命名空间正确 (`plugin\module_{code}`)
- [ ] 建表 SQL 使用 `tf_` 前缀
- [ ] 建表逻辑幂等（先 tableExists 检测）
- [ ] 菜单写入幂等（先查再插）
- [ ] Controller 命名空间正确
- [ ] route.php 中控制器引用使用完整命名空间
- [ ] 前端 API 用 `import { request } from "@utils"`
- [ ] 前端取数据用 `res.data.data`
- [ ] FaTable formatter 用 `renderTableOperationCell`
- [ ] FaDialog 用 `v-model` + `:form-mode`
- [ ] 权限标识格式 `module_{code}:{resource}:{action}`
- [ ] 执行了 `composer dump-autoload`
- [ ] pack.sh 输出目录为 `plugins/`
