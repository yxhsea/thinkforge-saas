/**
 * 文章管理插件 - 前端路由配置
 *
 * 由 PluginRoutes.loadPluginRoutes() 自动发现并注册。
 * 路由前缀: /article
 */
import type { AppRouteRecordRaw } from "@/utils";

const articlePluginRoutes: AppRouteRecordRaw = {
  path: "article",
  name: "ArticleManagement",
  redirect: "/article/category",
  meta: {
    title: "文章管理",
    icon: "ri:article-line",
    alwaysShow: true,
  },
  children: [
    {
      path: "category",
      name: "ArticleCategory",
      meta: {
        title: "分类列表",
        icon: "ri:price-tag-3-line",
        keepAlive: true,
      },
      component: () => import("./category/index.vue"),
    },
    {
      path: "article/list",
      name: "ArticleList",
      meta: {
        title: "文章列表",
        icon: "ri:file-list-3-line",
        keepAlive: true,
      },
      component: () => import("./article/index.vue"),
    },
  ],
};

export default articlePluginRoutes;
