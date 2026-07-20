# ThinkForge SaaS 前端

基于 Vue 3 + Vite + TypeScript + Element Plus 的多租户 SaaS 后台前端。

## 快速启动

```bash
cd web
pnpm install
pnpm dev
```

浏览器打开 `http://localhost:5191/web/`，默认账号 `super` / `admin123`

## 多租户前端组件

| 组件 | 说明 |
|---|---|
| FaTenantSwitcher | 顶栏租户切换器，超管可见 |
| store/user | currentTenant 状态持久化 |

后端地址在 `.env.development` 的 `VITE_API_BASE_URL`（默认 http://127.0.0.1:8004）。
