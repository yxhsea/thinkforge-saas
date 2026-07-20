/**
 * 数据大屏插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /dashboard-screen
 */
import type { AppRouteRecordRaw } from "@/utils";

const dashboardPluginRoutes: AppRouteRecordRaw = {
  path: "dashboard-screen",
  name: "DashboardManagement",
  redirect: "/dashboard-screen/screen",
  meta: {
    title: "数据大屏",
    icon: "ri:tv-line",
    alwaysShow: true,
  },
  children: [
    {
      path: "screen",
      name: "DashboardScreen",
      meta: {
        title: "数据大屏",
        icon: "ri:tv-2-line",
        keepAlive: false,
      },
      component: () => import("./screen/index.vue"),
    },
  ],
};

export default dashboardPluginRoutes;
