/**
 * 工作流引擎插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /workflow
 */
import type { AppRouteRecordRaw } from "@/utils";

const workflowPluginRoutes: AppRouteRecordRaw = {
  path: "workflow",
  name: "WorkflowManagement",
  redirect: "/workflow/definition",
  meta: {
    title: "工作流",
    icon: "ri:flow-chart",
    alwaysShow: true,
  },
  children: [
    {
      path: "definition",
      name: "WorkflowDefinition",
      meta: {
        title: "流程编排",
        icon: "ri:git-branch-line",
        keepAlive: true,
      },
      component: () => import("./definition/index.vue"),
    },
    {
      path: "node-type",
      name: "WorkflowNodeType",
      meta: {
        title: "节点类型",
        icon: "ri:shape-2-line",
        keepAlive: true,
      },
      component: () => import("./node-type/index.vue"),
    },
  ],
};

export default workflowPluginRoutes;
