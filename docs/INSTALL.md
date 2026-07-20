# 安装指南

## 环境要求

| 组件 | 最低版本 | 说明 |
|---|---|---|
| PHP | 8.0+ | 需启用 pdo_mysql、redis、mbstring、openssl 扩展 |
| Composer | 2.0+ | PHP 依赖管理 |
| Node.js | 20.19+ | 前端构建 |
| pnpm | 11+ | 前端包管理（corepack use pnpm@latest） |
| MySQL | 8.0+ | 数据库 |
| Redis | 6.0+ | 缓存 + JWT 黑名单 |

## 安装步骤

### 1. 克隆仓库

```bash
git clone <repo-url> thinkforge-saas
cd thinkforge-saas
```

### 2. 后端安装

```bash
cd server
composer install
```

### 3. 配置环境

```bash
cp .example.env .env
# 编辑 .env，填写数据库和 Redis 连接信息
```

### 4. 初始化数据库

```bash
mysql -u root -p -e "CREATE DATABASE thinkforge_saas DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 导入表结构和种子数据
mysql -u root -p thinkforge_saas < database/schema.sql
mysql -u root -p thinkforge_saas < database/seed.sql
```

### 5. 启动后端

```bash
php -S 0.0.0.0:8004 -t public
```

验证：访问 `http://localhost:8004/` 返回 JSON 即正常。

### 6. 启动前端

```bash
cd ../web
pnpm install
pnpm dev
```

浏览器打开 `http://localhost:5191/web/`，使用 `super` / `admin123` 登录。

## SaaS 多租户快速上手

### 创建租户

1. 用 super 账号登录
2. 进入「平台管理 → 租户管理」
3. 点击「新增」，填写租户名称、编码、选择套餐
4. 系统自动创建租户管理员账号（admin/admin123）

### 切换租户

- 超管在顶栏点击「租户切换器」可切换到任意租户
- 切换后 JWT 中的 tenant_id 更新，后续操作在该租户上下文中执行

### 分配套餐

1. 进入「平台管理 → 套餐管理」
2. 设置套餐关联的菜单权限
3. 在「租户管理」中为租户分配/变更套餐

## 常见问题

### 1. 前端代理 404

检查 `web/.env.development` 中 `VITE_API_BASE_URL` 是否指向正确的后端地址（默认 `http://127.0.0.1:8004`）。

### 2. 数据库连接失败

确认 `.env` 中数据库端口、用户名、密码正确。MySQL 端口默认 3306，非标准端口需在 `.env` 中指定。

### 3. Redis 连接失败

JWT 黑名单依赖 Redis。确认 Redis 服务已启动，`.env` 中 Redis 配置正确。

### 4. composer install 报错

确保 PHP 版本 >= 8.0，已安装 Composer 2.0+。如果内存不足：

```bash
COMPOSER_MEMORY_LIMIT=-1 composer install
```

### 5. pnpm install 报错

确保 Node.js >= 20.19。使用 corepack 管理 pnpm 版本：

```bash
corepack enable
corepack use pnpm@latest
```

### 6. 创建租户后管理员无法登录

当前版本 login 按 username 全局查询，不区分租户。如果多个租户有同名用户，需通过超管创建租户后切换到该租户操作。后续版本将支持租户感知登录（tenant_code + username）。

## 生产部署

### Nginx 配置

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/thinkforge-saas/web/dist;
    index index.html;

    # 前端路由
    location /web/ {
        try_files $uri $uri/ /web/index.html;
    }

    # API 代理
    location /api/ {
        proxy_pass http://127.0.0.1:8004;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
    }
}
```

### 后端常驻

推荐使用 Supervisor 或 systemd 管理 PHP-FPM 进程，配合 Nginx 反向代理。
