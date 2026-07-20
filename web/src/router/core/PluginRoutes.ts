/**
 * 前端插件路由自动发现
 *
 * 每个 views 下 module_ 开头的目录中放一个 plugin.ts 导出路由配置，
 * 添加或删除插件目录即可实现前后端同步拔插。
 */
import type { AppRouteRecordRaw } from "@utils";
import { defineComponent, h } from "vue";
import { RouterView } from "vue-router";

/**
 * 嵌套路由父组件（与 staticRoutes.ts 中定义一致，避免循环依赖）
 */
const NestedRouterParent = defineComponent({
  name: "PluginNestedParent",
  render() {
    return h(RouterView);
  },
});

/**
 * 自动扫描所有 views 下 module_ 开头的 plugin.ts 文件，
 * 返回合并后的路由数组。
 */
export function loadPluginRoutes(): AppRouteRecordRaw[] {
  const pluginConfigs = import.meta.glob<{ default: AppRouteRecordRaw }>(
    "../../views/module_*/plugin.ts",
    { eager: true }
  );

  const routes: AppRouteRecordRaw[] = [];

  for (const [path, module] of Object.entries(pluginConfigs)) {
    const route = module.default;
    if (!route || !route.path) {
      console.warn(`[PluginRoutes] 跳过无效的插件路由配置: ${path}`);
      continue;
    }

    // 确保使用 NestedRouterParent（支持子路由的 <router-view>）
    if (route.children && route.children.length > 0) {
      route.component = route.component || NestedRouterParent;
    }

    routes.push(route);
    console.log(`[PluginRoutes] ✅ 已加载插件路由: /${route.path}`);
  }

  return routes;
}
