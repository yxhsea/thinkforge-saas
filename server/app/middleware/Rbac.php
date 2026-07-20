<?php
declare(strict_types=1);

namespace app\middleware;

use app\common\JwtUtil;
use app\common\Result;
use Closure;
use think\facade\Cache;
use think\facade\Db;
use think\Request;
use think\Response;

/**
 * RBAC 权限中间件
 *
 * 流程:
 *   1) OPTIONS / 白名单直接放行
 *   2) 无 token → 401
 *   3) is_superuser=true → 全通
 *   4) 其他用户 → 计算用户 permission 集合，与请求路径要求的 permission 求交集
 *
 * 路径 → 期望 permission 规则:
 *   /api/v1/system/user/create           → module_system:user:create  或  module_system:user
 *   /api/v1/system/user/list             → module_system:user
 *   /api/v1/platform/menu/*              → module_platform:menu
 *
 * 用户 permission 集合 = role_menus JOIN platform_menu.permission (60s cache)
 */
class Rbac
{
    /** 完全跳过鉴权 (登录/验证码/租户列表等) */
    private const WHITELIST = [
        'api/v1/system/auth/login',
        'api/v1/system/auth/captcha',
        'api/v1/system/auth/refresh',
        'api/v1/system/auth/logout',
        'api/v1/system/auth/tenants',
        'api/v1/system/auth/select-tenant',
        'api/v1/system/param/info',  // 系统参数 - 前端登录前需要读取
        'api/v1/swagger/docs',
        'api/v1/swagger/redoc',
        'api/v1/swagger/openapi.json',
        'api/v1/swagger/static',
    ];

    /** 已登录即可访问 (自己管自己) */
    private const SELF_SERVICE = [
        'api/v1/system/user/current/info',
        'api/v1/system/user/current/info/update',
        'api/v1/system/user/current/password/change',
        'api/v1/system/notice/panel',
        'api/v1/system/notice/unread-count',
        'api/v1/system/notice/available',
        'api/v1/system/notice/read',
        'api/v1/system/notice/read-all',
    ];

    /** 路径正则 → 期望的 permission 前缀 */
    private const PERM_MAP = [
        '#^api/v1/system/user(/|$)#'     => 'module_system:user',
        '#^api/v1/system/role(/|$)#'     => 'module_system:role',
        '#^api/v1/system/dept(/|$)#'     => 'module_system:dept',
        '#^api/v1/system/position(/|$)#' => 'module_system:position',
        '#^api/v1/system/dict(/|$)#'     => 'module_system:dict',
        '#^api/v1/system/param(/|$)#'    => 'module_system:params',
        '#^api/v1/system/notice(/|$)#'   => 'module_system:notice',
        '#^api/v1/system/log(/|$)#'      => 'module_system:log',
        '#^api/v1/platform/menu(/|$)#'   => 'module_system:menu',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $method = strtoupper($request->method(true));
        $path   = ltrim($request->pathinfo(), '/');

        // 1. CORS 预检
        if ($method === 'OPTIONS') {
            return $next($request);
        }

        // 2. 白名单
        foreach (self::WHITELIST as $wl) {
            if (str_starts_with($path, $wl)) {
                return $next($request);
            }
        }

        // 只拦截 /api/v1/ 路径
        if (!str_starts_with($path, 'api/v1/')) {
            return $next($request);
        }

        // 3. Token 校验
        $token = (string)$request->header('Authorization', '');
        if (!str_starts_with($token, 'Bearer ')) {
            return Result::unauthorized();
        }
        $payload = JwtUtil::decode(substr($token, 7));
        if (!$payload || ($payload['type'] ?? '') !== 'access') {
            return Result::unauthorized();
        }

        $userId = (int)($payload['sub'] ?? 0);
        $isSuper = (bool)($payload['is_superuser'] ?? false);

        // 4. 超管全通
        if ($isSuper) {
            return $next($request);
        }

        // 5. 自助接口
        foreach (self::SELF_SERVICE as $ss) {
            if (str_starts_with($path, $ss)) {
                return $next($request);
            }
        }

        // 6. 计算需要的权限
        $required = $this->requiredPermission($path);
        if ($required === null) {
            // 路径没有映射规则 → 只要登录就通
            return $next($request);
        }

        // 7. 加载用户权限集合
        $perms = $this->userPermissions($userId);

        // 8. 匹配: 门户权限或动作权限
        $action = $this->parseAction($path, $method);
        $portalPerm = $required;                    // module_system:user
        $actionPerm = $required . ':' . $action;    // module_system:user:create

        if (in_array($actionPerm, $perms, true) || in_array($portalPerm, $perms, true)) {
            return $next($request);
        }

        return Result::forbidden("无权访问: 需要权限 {$portalPerm} 或 {$actionPerm}");
    }

    /** 从路径匹配到期望的 portal permission */
    private function requiredPermission(string $path): ?string
    {
        foreach (self::PERM_MAP as $re => $perm) {
            if (preg_match($re, $path)) return $perm;
        }
        return null;
    }

    /** 从路径尾段解析动作名 (给动作级 permission 用) */
    private function parseAction(string $path, string $method): string
    {
        $segments = array_reverse(explode('/', trim($path, '/')));
        $keywords = ['create', 'update', 'delete', 'detail', 'list', 'export', 'import', 'permission', 'reset', 'status'];
        foreach ($segments as $seg) {
            if ($seg === '' || is_numeric($seg)) continue;
            if (in_array($seg, $keywords, true)) return $seg;
        }
        return match ($method) {
            'GET'    => 'list',
            'POST'   => 'create',
            'PUT'    => 'update',
            'DELETE' => 'delete',
            'PATCH'  => 'status',
            default  => 'unknown',
        };
    }

    /** 加载用户所有 permission (缓存 60s) */
    private function userPermissions(int $userId): array
    {
        $key = "rbac:user_perms:{$userId}";
        return Cache::remember($key, function () use ($userId) {
            $roleIds = Db::name('sys_user_roles')->where('user_id', $userId)->column('role_id');
            if (!$roleIds) return [];

            $menuIds = Db::name('sys_role_menus')->whereIn('role_id', $roleIds)->column('menu_id');
            if (!$menuIds) return [];

            $perms = Db::name('platform_menu')
                ->whereIn('id', $menuIds)
                ->where('is_deleted', 0)
                ->whereNotNull('permission')
                ->where('permission', '<>', '')
                ->column('permission');

            return array_values(array_unique($perms));
        }, 60);
    }
}
