<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\model\SysLog;
use think\Response;

/**
 * 日志控制器（只读）
 * 路径：/api/v1/system/log/operation/*   +   /api/v1/system/log/login/*
 * 前端契约：web/src/api/module_system/log.ts
 *
 * DB 表字段与前端 alias 映射：
 *   前端 request_path       ← DB path
 *   前端 request_method     ← DB method
 *   前端 request_payload    ← DB params
 *   前端 response_code      ← DB status_code
 *   前端 response_json      ← DB response
 *   前端 process_time       ← DB elapsed
 *   前端 creator_name       ← DB username
 */
class LogController
{
    // =============================================================
    //  操作日志（非登录相关）
    // =============================================================
    public function operationList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        // 操作日志：login_type in ('op', '', null) — 排除登录/登出日志
        $query = SysLog::where('is_deleted', 0)
            ->where(function ($w) {
                $w->where('login_type', 'op')
                  ->whereOr('login_type', '')
                  ->whereOr('login_type', null);
            });

        if (!empty($q['request_path'])) {
            $query = $query->whereLike('path', '%' . $q['request_path'] . '%');
        }
        if (!empty($q['creator_name'])) {
            $query = $query->whereLike('username', '%' . $q['creator_name'] . '%');
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status_code', (int)$q['status']);
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')
            ->page($page, $size)
            ->select()
            ->toArray();

        return Result::success([
            'items'     => array_map([self::class, 'aliasOp'], $rows),
            'total'     => $total,
            'page_no'   => $page,
            'page_size' => $size,
            'has_next'  => $page * $size < $total,
        ]);
    }

    public function operationDetail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = SysLog::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('日志不存在');
        return Result::success(self::aliasOp($row->toArray()));
    }

    public function operationDelete(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        SysLog::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
        ]);
        return Result::success(['deleted' => count($ids)]);
    }

    // =============================================================
    //  登录日志（login_type 非空）
    // =============================================================
    public function loginList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        // 登录日志：login_type in ('login', 'logout')
        $query = SysLog::where('is_deleted', 0)
            ->whereIn('login_type', ['login', 'logout']);

        if (!empty($q['username'])) {
            $query = $query->whereLike('username', '%' . $q['username'] . '%');
        }
        // 前端 status: 1=成功, 0=失败；DB status_code=200 为成功
        if (isset($q['status']) && $q['status'] !== '') {
            if ((int)$q['status'] === 1) {
                $query = $query->where('status_code', 200);
            } else {
                $query = $query->where('status_code', '<>', 200);
            }
        }

        $total = (clone $query)->count();
        $rows = $query->order('id', 'desc')
            ->page($page, $size)
            ->select()
            ->toArray();

        return Result::success([
            'items'     => array_map([self::class, 'aliasLogin'], $rows),
            'total'     => $total,
            'page_no'   => $page,
            'page_size' => $size,
            'has_next'  => $page * $size < $total,
        ]);
    }

    public function loginDetail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = SysLog::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('日志不存在');
        return Result::success(self::aliasLogin($row->toArray()));
    }

    public function loginDelete(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        SysLog::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
        ]);
        return Result::success(['deleted' => count($ids)]);
    }

    // ==================== 辅助 ====================
    private static function aliasOp(array $row): array
    {
        return [
            'id'              => $row['id'] ?? null,
            'tenant_id'       => $row['tenant_id'] ?? 1,
            'request_path'    => $row['path'] ?? null,
            'request_method'  => $row['method'] ?? null,
            'request_payload' => $row['params'] ?? null,
            'response_code'   => $row['status_code'] ?? null,
            'response_json'   => $row['response'] ?? null,
            'process_time'    => isset($row['elapsed']) ? (string)$row['elapsed'] : null,
            'created_time'    => $row['created_time'] ?? null,
            'creator_name'    => $row['username'] ?? null,
            'summary'         => $row['summary'] ?? null,
            'description'     => $row['summary'] ?? null,
            'module'          => $row['module'] ?? null,
            'ip'              => $row['ip'] ?? null,
        ];
    }

    private static function aliasLogin(array $row): array
    {
        $ua = (string)($row['user_agent'] ?? '');
        return [
            'id'              => $row['id'] ?? null,
            'username'        => $row['username'] ?? '',
            'status'          => ((int)($row['status_code'] ?? 0) === 200) ? 1 : 0,
            'login_ip'        => $row['ip'] ?? null,
            'login_location'  => self::guessLocation((string)($row['ip'] ?? '')),
            'request_os'      => self::parseOS($ua),
            'request_browser' => self::parseBrowser($ua),
            'msg'             => $row['summary'] ?? null,
            'created_time'    => $row['created_time'] ?? null,
        ];
    }

    /** 极简 UA → OS */
    private static function parseOS(string $ua): ?string
    {
        if ($ua === '') return null;
        $map = [
            'Windows NT 10' => 'Windows 10/11',
            'Windows NT 6.3' => 'Windows 8.1',
            'Windows NT 6.1' => 'Windows 7',
            'Mac OS X' => 'macOS',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Android' => 'Android',
            'Linux' => 'Linux',
        ];
        foreach ($map as $k => $v) {
            if (stripos($ua, $k) !== false) return $v;
        }
        return 'Unknown';
    }

    /** 极简 UA → Browser */
    private static function parseBrowser(string $ua): ?string
    {
        if ($ua === '') return null;
        if (stripos($ua, 'Edg/') !== false) return 'Edge';
        if (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) return 'Chrome';
        if (stripos($ua, 'Firefox/') !== false) return 'Firefox';
        if (stripos($ua, 'Safari/') !== false) return 'Safari';
        if (stripos($ua, 'MSIE') !== false || stripos($ua, 'Trident/') !== false) return 'IE';
        return 'Unknown';
    }

    /** IP 归属地占位（本地开发返回内网标记，生产环境需接第三方库） */
    private static function guessLocation(string $ip): ?string
    {
        if ($ip === '') return null;
        if (str_starts_with($ip, '127.') || str_starts_with($ip, '::1') || $ip === 'localhost') {
            return '本机';
        }
        if (str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.') || preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip)) {
            return '内网';
        }
        return null;
    }

    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
