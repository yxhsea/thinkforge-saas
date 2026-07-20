/**
 * 定时任务插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /cronjob
 */
import type { AppRouteRecordRaw } from "@/utils";

const cronjobPluginRoutes: AppRouteRecordRaw = {
  path: "cronjob",
  name: "CronjobManagement",
  redirect: "/cronjob/job",
  meta: {
    title: "定时任务",
    icon: "ri:timer-line",
    alwaysShow: true,
  },
  children: [
    {
      path: "job",
      name: "CronjobJob",
      meta: {
        title: "任务调度",
        icon: "ri:timer-flash-line",
        keepAlive: true,
      },
      component: () => import("./job/index.vue"),
    },
    {
      path: "node",
      name: "CronjobNode",
      meta: {
        title: "节点管理",
        icon: "ri:list-settings-line",
        keepAlive: true,
      },
      component: () => import("./node/index.vue"),
    },
  ],
};

export default cronjobPluginRoutes;
