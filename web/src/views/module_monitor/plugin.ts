/**
 * 系统监控插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /monitor
 */
import type { AppRouteRecordRaw } from "@/utils";

const monitorPluginRoutes: AppRouteRecordRaw = {
  path: "monitor",
  name: "MonitorManagement",
  redirect: "/monitor/online",
  meta: {
    title: "监控管理",
    icon: "ri:pulse-line",
    alwaysShow: true,
  },
  children: [
    {
      path: "online",
      name: "MonitorOnline",
      meta: {
        title: "在线用户",
        icon: "ri:user-line",
        keepAlive: true,
      },
      component: () => import("./online/index.vue"),
    },
    {
      path: "server",
      name: "MonitorServer",
      meta: {
        title: "服务器监控",
        icon: "ri:server-line",
        keepAlive: true,
      },
      component: () => import("./server/index.vue"),
    },
    {
      path: "cache",
      name: "MonitorCache",
      meta: {
        title: "缓存监控",
        icon: "ri:database-2-line",
        keepAlive: true,
      },
      component: () => import("./cache/index.vue"),
    },
    {
      path: "resource",
      name: "MonitorResource",
      meta: {
        title: "文件管理",
        icon: "ri:folder-3-line",
        keepAlive: true,
      },
      component: () => import("./resource/index.vue"),
    },
  ],
};

export default monitorPluginRoutes;
