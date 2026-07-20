<?php
declare(strict_types=1);

namespace app\middleware;

use app\common\JwtUtil;
use app\model\TenantPlugin;
use app\model\Plugin;

/**
 * 插件守卫中间件
 *
 * 校验当前租户是否安装并启用了目标插件。
 * 超管无条件放行。内置模块（system/platform/monitor/common）放行。
 */
class PluginGuard
{
    /**
     * 内置模块前缀，不校验插件安装状态
     */
    protected array $builtinPrefixes = [
        'system', 'platform', 'common',
        'example', 'task',
    ];

    public function handle($request, \Closure $next)
    {
        $path = $request->pathinfo();

        // 提取 API 前缀：/api/v1/xxx/... → xxx
        if (!preg_match('#^api/v1/([a-z_]+)/#', $path, $matches)) {
            return $next($request);
        }

        $prefix = $matches[1];

        // 内置模块 + 已注册模块放行
        if (in_array($prefix, $this->builtinPrefixes)) {
            return $next($request);
        }

        // 解析 JWT
        $auth = $this->getAuth($request);
        if (!$auth) {
            return $next($request); // 未登录用户让后续中间件处理
        }

        // 超管放行
        if (!empty($auth['is_superadmin'])) {
            return $next($request);
        }

        // 检查租户是否安装且启用了此插件
        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return $next($request);
        }

        $installed = TenantPlugin::alias('tp')
            ->join('platform_plugin p', 'p.id = tp.plugin_id')
            ->where([
                'p.code'       => $prefix,
                'tp.tenant_id' => $tenantId,
                'tp.enabled'   => 1,
                'p.status'     => 0,
            ])
            ->find();

        if (!$installed) {
            return json([
                'code'       => 403,
                'msg'        => '该插件未安装或已禁用，请联系管理员',
                'success'    => false,
                'status_code'=> 403,
            ])->code(403);
        }

        return $next($request);
    }

    private function getAuth($request): ?array
    {
        $auth = (string) $request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
