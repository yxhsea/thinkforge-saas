<?php
declare(strict_types=1);

namespace app\middleware;

use app\common\JwtUtil;
use Closure;
use think\facade\Db;
use think\facade\Log;
use think\Request;
use think\Response;

/**
 * 审计日志中间件
 *
 * 拦截写操作 (POST/PUT/DELETE/PATCH) 自动写入 tf_sys_log。
 * 只统计业务系统接口 (/api/v1/system/*)，排除登录/登出等已被 Auth 显式记录的动作。
 * 记录失败绝不阻塞主流程 (try/catch 静默)。
 */
class AuditLog
{
    /** 需要审计的方法 */
    private const AUDIT_METHODS = ['POST', 'PUT', 'DELETE', 'PATCH'];

    /** 路径关键字 → 模块名 */
    private const MODULE_MAP = [
        'user'     => '用户管理',
        'role'     => '角色管理',
        'menu'     => '菜单管理',
        'dept'     => '部门管理',
        'position' => '岗位管理',
        'dict'     => '字典管理',
        'param'    => '参数管理',
        'notice'   => '通知公告',
        'log'      => '日志管理',
    ];

    /** 尾段动作 → 摘要动词 */
    private const ACTION_MAP = [
        'create'       => '新增',
        'update'       => '修改',
        'delete'       => '删除',
        'status'       => '状态变更',
        'batch'        => '批量操作',
        'reset'        => '重置',
        'permission'   => '权限分配',
        'read'         => '标记已读',
        'export'       => '导出',
        'import'       => '导入',
        'change'       => '修改',
    ];

    /** 不审计的路径关键字（避免噪音） */
    private const SKIP_PATHS = [
        'auth/login', 'auth/logout', 'auth/refresh', 'auth/captcha',
        'log/',   // 日志本身的写操作
        'export', // 导出通常不改数据，可选
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $method = strtoupper($request->method(true));
        $path   = $request->pathinfo(); // 例: api/v1/system/user/create

        $shouldAudit = in_array($method, self::AUDIT_METHODS, true)
            && str_contains($path, 'api/v1/system/')
            && !$this->isSkipped($path);

        $startedAt = microtime(true);
        $response  = $next($request);

        if ($shouldAudit) {
            try {
                $this->write($request, $response, $method, $path, $startedAt);
            } catch (\Throwable $e) {
                // 静默失败，不影响主流程
                Log::warning('[AuditLog] write failed: ' . $e->getMessage());
            }
        }

        return $response;
    }

    private function isSkipped(string $path): bool
    {
        foreach (self::SKIP_PATHS as $kw) {
            if (str_contains($path, $kw)) return true;
        }
        return false;
    }

    private function write(Request $request, Response $response, string $method, string $path, float $startedAt): void
    {
        // 解析 JWT 拿 user
        $userId = null;
        $username = null;
        $token = (string)$request->header('Authorization', '');
        if (str_starts_with($token, 'Bearer ')) {
            $payload = JwtUtil::decode(substr($token, 7));
            if ($payload) {
                $userId   = (int)($payload['sub'] ?? 0) ?: null;
                $username = (string)($payload['username'] ?? '');
            }
        }

        // 模块 & 动作解析
        [$module, $summary] = $this->parseSummary($path, $method);

        // 请求体（限长防爆）
        $params = $request->param();
        $paramsStr = $this->limit(json_encode($params, JSON_UNESCAPED_UNICODE), 2000);

        // 响应体（限长）
        $respBody = (string)$response->getContent();
        $respStr  = $this->limit($respBody, 2000);

        // 从 response 解析业务 code / msg
        $bizCode = null;
        $bizMsg = null;
        $decoded = json_decode($respBody, true);
        if (is_array($decoded)) {
            $bizCode = $decoded['code'] ?? null;
            $bizMsg  = $decoded['msg'] ?? null;
        }

        // 摘要末尾拼业务结果
        if ($bizMsg !== null && $bizMsg !== '' && $bizMsg !== '操作成功') {
            $summary .= '（' . $bizMsg . '）';
        }

        Db::name('sys_log')->insert([
            'uuid'         => $this->uuid(),
            'tenant_id'    => 1,
            'user_id'      => $userId,
            'username'     => $username,
            'module'       => $module,
            'summary'      => $summary,
            'method'       => $method,
            'path'         => '/' . ltrim($path, '/'),
            'ip'           => $request->ip(),
            'user_agent'   => $this->limit((string)$request->header('User-Agent', ''), 500),
            'params'       => $paramsStr,
            'response'     => $respStr,
            'status_code'  => $bizCode !== null ? (int)$bizCode : $response->getCode(),
            'elapsed'      => (int)round((microtime(true) - $startedAt) * 1000),
            'login_type'   => 'op',   // operation
            'is_deleted'   => 0,
            'created_time' => date('Y-m-d H:i:s'),
            'updated_time' => date('Y-m-d H:i:s'),
        ]);
    }

    private function parseSummary(string $path, string $method): array
    {
        $module = '系统';
        foreach (self::MODULE_MAP as $kw => $name) {
            if (str_contains($path, '/system/' . $kw)) {
                $module = $name;
                break;
            }
        }

        // 取路径尾段（去掉数字 id）
        $segments = array_reverse(explode('/', trim($path, '/')));
        $action = '操作';
        foreach ($segments as $seg) {
            if ($seg === '' || is_numeric($seg)) continue;
            if (isset(self::ACTION_MAP[$seg])) {
                $action = self::ACTION_MAP[$seg];
                break;
            }
        }

        // fallback 用 method
        if ($action === '操作') {
            $action = match ($method) {
                'POST'   => '新增',
                'PUT'    => '修改',
                'DELETE' => '删除',
                'PATCH'  => '状态变更',
                default  => '操作',
            };
        }

        return [$module, $module . '-' . $action];
    }

    private function limit(string $s, int $max): string
    {
        if (mb_strlen($s) <= $max) return $s;
        return mb_substr($s, 0, $max) . '...(truncated)';
    }

    private function uuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}
