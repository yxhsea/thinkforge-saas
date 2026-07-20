/**
 * 接口管理插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /swagger
 */
import type { AppRouteRecordRaw } from "@/utils";

const swaggerPluginRoutes: AppRouteRecordRaw = {
  path: "swagger",
  name: "SwaggerManagement",
  redirect: "/swagger/docs",
  meta: {
    title: "接口管理",
    icon: "ri:file-text-line",
    alwaysShow: true,
  },
  children: [
    {
      path: "docs",
      name: "Docs",
      meta: {
        title: "Swagger 文档",
        icon: "ri:code-box-line",
        keepAlive: false,
        link: "/api/v1/swagger/docs",
        isIframe: true,
      },
      component: () => import("./docs/index.vue"),
    },
    {
      path: "redoc",
      name: "Redoc",
      meta: {
        title: "Redoc 文档",
        icon: "ri:book-open-line",
        keepAlive: false,
        link: "/api/v1/swagger/redoc",
        isIframe: true,
      },
      component: () => import("./redoc/index.vue"),
    },
  ],
};

export default swaggerPluginRoutes;
