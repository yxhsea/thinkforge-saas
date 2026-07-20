/**
 * AI 智能助手插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /ai
 */
import type { AppRouteRecordRaw } from "@/utils";

const aiPluginRoutes: AppRouteRecordRaw = {
  path: "ai",
  name: "AIManagement",
  redirect: "/ai/chat",
  meta: {
    title: "AI 管理",
    icon: "ri:chat-3-line",
    alwaysShow: true,
    showBadge: true,
    showTextBadge: "HOT",
  },
  children: [
    {
      path: "chat",
      name: "Chat",
      meta: {
        title: "AI 智能助手",
        icon: "ri:robot-line",
        keepAlive: false,
      },
      component: () => import("./chat/index.vue"),
    },
    {
      path: "memory",
      name: "Memory",
      meta: {
        title: "会话记忆",
        icon: "ri:brain-line",
        keepAlive: true,
      },
      component: () => import("./memory/index.vue"),
    },
  ],
};

export default aiPluginRoutes;
