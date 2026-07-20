<?php
declare(strict_types=1);

namespace plugin\module_monitor\monitor;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Cache;
use think\Response;

/**
 * 监控控制器
 * 路径：/api/v1/monitor/*
 */
class MonitorController
{
    /**
     * GET /monitor/server
     * 服务器监控：CPU、内存、磁盘、系统信息
     */
    public function server(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $data = [
            'cpu' => self::getCpuInfo(),
            'memory' => self::getMemoryInfo(),
            'disk' => self::getDiskInfo(),
            'system' => self::getSystemInfo(),
        ];

        return Result::success($data);
    }

    /**
     * GET /monitor/online/list
     * 在线用户列表（从 Redis 读取活跃 session）
     */
    public function onlineList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $prefix = 'token:';
        $keys = Cache::store('redis')->handler()->keys($prefix . '*') ?: [];
        $list = [];

        foreach ($keys as $k) {
            $jti = str_replace($prefix, '', $k);
            $val = Cache::get($k);
            if ($val) {
                $payload = json_decode($val, true);
                $list[] = [
                    'session_id' => $jti,
                    'user_id' => $payload['sub'] ?? 0,
                    'username' => $payload['username'] ?? '',
                    'login_ip' => $payload['ip'] ?? '',
                    'login_time' => date('Y-m-d H:i:s', $payload['iat'] ?? time()),
                    'expire_time' => date('Y-m-d H:i:s', $payload['exp'] ?? time()),
                ];
            }
        }

        return Result::success($list);
    }

    /**
     * DELETE /monitor/online/kick/:sid
     * 强制下线（删除 Redis session）
     */
    public function kickOnline(string $sid): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $key = 'token:' . $sid;
        Cache::delete($key);
        return Result::success();
    }

    // ============================================================
    // 缓存监控 API — 对齐 FastapiAdmin 后端接口契约
    // ============================================================

    /**
     * GET /monitor/cache/info
     * 获取缓存监控统计信息（Redis INFO + dbsize + commandstats）
     */
    public function cacheInfo(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $info = $redis->info();
        $dbSize = $redis->dbSize();

        // 解析 Redis INFO 为关联数组
        $parsed = [];
        if (is_array($info)) {
            $parsed = $info;
        } else {
            foreach (explode("\r\n", (string)$info) as $line) {
                if (strpos($line, ':') !== false && $line[0] !== '#') {
                    [$k, $v] = explode(':', $line, 2);
                    $parsed[$k] = $v;
                }
            }
        }

        // 解析 commandstats（格式：cmdstat_xxx: calls=..., usec=...）
        $commandStats = [];
        foreach ($parsed as $k => $v) {
            if (str_starts_with($k, 'cmdstat_')) {
                $cmdName = substr($k, 8); // 去掉 "cmdstat_" 前缀
                preg_match('/calls=(\d+)/', $v, $m);
                $commandStats[] = [
                    'name' => $cmdName,
                    'value' => (string)($m[1] ?? 0),
                ];
            }
        }

        // 构建 info 对象（仅返回前端需要的字段）
        $infoData = [
            'redis_version' => $parsed['redis_version'] ?? '',
            'redis_mode' => $parsed['redis_mode'] ?? 'standalone',
            'tcp_port' => (int)($parsed['tcp_port'] ?? 0),
            'connected_clients' => (int)($parsed['connected_clients'] ?? 0),
            'uptime_in_days' => isset($parsed['uptime_in_seconds'])
                ? (int)round((int)$parsed['uptime_in_seconds'] / 86400)
                : 0,
            'used_memory_human' => $parsed['used_memory_human'] ?? '0',
            'used_cpu_user_children' => $parsed['used_cpu_user_children'] ?? '0',
            'maxmemory_human' => $parsed['maxmemory_human'] ?? '0',
            'aof_enabled' => (string)($parsed['aof_enabled'] ?? '0'),
            'rdb_last_bgsave_status' => $parsed['rdb_last_bgsave_status'] ?? '',
            'instantaneous_input_kbps' => (float)($parsed['instantaneous_input_kbps'] ?? 0),
            'instantaneous_output_kbps' => (float)($parsed['instantaneous_output_kbps'] ?? 0),
        ];

        return Result::success([
            'command_stats' => $commandStats,
            'db_size' => $dbSize,
            'info' => $infoData,
        ]);
    }

    /**
     * GET /monitor/cache/get/names
     * 获取系统内置缓存名称列表（对齐 RedisInitKeyConfig 枚举）
     */
    public function cacheGetNames(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $configs = [
            ['cache_name' => 'access_token',      'remark' => '登录令牌信息'],
            ['cache_name' => 'refresh_token',     'remark' => '刷新令牌信息'],
            ['cache_name' => 'user_session',      'remark' => '用户会话信息'],
            ['cache_name' => 'captcha_codes',     'remark' => '图片验证码'],
            ['cache_name' => 'system_config',     'remark' => '系统配置'],
            ['cache_name' => 'tenant_config',     'remark' => '租户配置'],
            ['cache_name' => 'system_dict',       'remark' => '数据字典'],
            ['cache_name' => 'scheduler_job_lock','remark' => '定时任务初始化锁'],
            ['cache_name' => 'ai_model_config',   'remark' => '用户AI模型配置'],
        ];

        $list = [];
        foreach ($configs as $cfg) {
            $list[] = [
                'cache_key' => '',
                'cache_name' => $cfg['cache_name'],
                'cache_value' => '',
                'remark' => $cfg['remark'],
            ];
        }

        return Result::success($list);
    }

    /**
     * GET /monitor/cache/get/keys/:cache_name
     * 获取指定缓存名称下的键名列表
     */
    public function cacheGetKeys(string $cache_name): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $prefix = $cache_name . ':';
        $matchedKeys = [];

        // 使用 SCAN 遍历（安全，不阻塞）
        $cursor = null;
        do {
            $result = $redis->scan($cursor, $cache_name . '*', 100);
            if ($result !== false && is_array($result)) {
                foreach ($result as $key) {
                    // 只取以 "{cache_name}:" 开头的，返回冒号后的部分
                    if (str_starts_with($key, $prefix)) {
                        $matchedKeys[] = substr($key, strlen($prefix));
                    }
                }
            }
        } while ($cursor > 0);

        return Result::success($matchedKeys);
    }

    /**
     * GET /monitor/cache/get/value/:cache_name/:cache_key
     * 获取缓存值
     */
    public function cacheGetValue(string $cache_name, string $cache_key): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $fullKey = $cache_name . ':' . $cache_key;
        $value = $redis->get($fullKey);

        return Result::success([
            'cache_key' => $cache_key,
            'cache_name' => $cache_name,
            'cache_value' => is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE),
            'remark' => '',
        ]);
    }

    /**
     * DELETE /monitor/cache/delete/name/:cache_name
     * 清除指定缓存名称的所有缓存
     */
    public function deleteCacheName(string $cache_name): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $keys = [];

        $cursor = null;
        do {
            $result = $redis->scan($cursor, $cache_name . '*', 100);
            if ($result !== false && is_array($result)) {
                $keys = array_merge($keys, $result);
            }
        } while ($cursor > 0);

        if (!empty($keys)) {
            $redis->del($keys);
        }

        return Result::success(true, "{$cache_name}对应键值清除成功");
    }

    /**
     * DELETE /monitor/cache/delete/key/:cache_key
     * 清除指定缓存键（按通配符匹配）
     */
    public function deleteCacheKey2(string $cache_key): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $keys = [];

        $cursor = null;
        do {
            $result = $redis->scan($cursor, '*' . $cache_key, 100);
            if ($result !== false && is_array($result)) {
                $keys = array_merge($keys, $result);
            }
        } while ($cursor > 0);

        if (!empty($keys)) {
            $redis->del($keys);
        }

        return Result::success(true, "{$cache_key}清除成功");
    }

    /**
     * DELETE /monitor/cache/delete/all
     * 清除所有缓存
     */
    public function deleteCacheAll(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $redis = Cache::store('redis')->handler();
        $keys = [];

        $cursor = null;
        do {
            $result = $redis->scan($cursor, '*', 200);
            if ($result !== false && is_array($result)) {
                $keys = array_merge($keys, $result);
            }
        } while ($cursor > 0);

        if (!empty($keys)) {
            $redis->del($keys);
        }

        return Result::success(true, '所有缓存清除成功');
    }

    // --- 私有辅助方法 ---

    private static function redisTypeToString(int $type): string
    {
        return match ($type) {
            \Redis::REDIS_STRING => 'string',
            \Redis::REDIS_HASH => 'hash',
            \Redis::REDIS_LIST => 'list',
            \Redis::REDIS_SET => 'set',
            \Redis::REDIS_ZSET => 'zset',
            default => 'unknown',
        };
    }

    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }

    private static function getCpuInfo(): array
    {
        $load = sys_getloadavg();
        return [
            'load_1' => round($load[0] ?? 0, 2),
            'load_5' => round($load[1] ?? 0, 2),
            'load_15' => round($load[2] ?? 0, 2),
            'cores' => PHP_OS_FAMILY === 'Darwin' 
                ? (int)shell_exec('sysctl -n hw.ncpu') 
                : (int)shell_exec('nproc'),
        ];
    }

    private static function getMemoryInfo(): array
    {
        if (PHP_OS_FAMILY === 'Darwin') {
            // macOS
            $total = (int)shell_exec("sysctl -n hw.memsize");
            $free = (int)shell_exec("vm_stat | awk '/Pages free/ {print $3}' | tr -d '.'") * 4096;
            $used = $total - $free;
        } else {
            // Linux
            $mem = file_get_contents('/proc/meminfo');
            preg_match('/MemTotal:\s+(\d+)/', $mem, $t);
            preg_match('/MemAvailable:\s+(\d+)/', $mem, $a);
            $total = ((int)($t[1] ?? 0)) * 1024;
            $free = ((int)($a[1] ?? 0)) * 1024;
            $used = $total - $free;
        }

        return [
            'total' => round($total / 1024 / 1024 / 1024, 2), // GB
            'used' => round($used / 1024 / 1024 / 1024, 2),
            'free' => round($free / 1024 / 1024 / 1024, 2),
            'usage_percent' => $total > 0 ? round($used / $total * 100, 2) : 0,
        ];
    }

    private static function getDiskInfo(): array
    {
        $path = '/';
        $total = disk_total_space($path);
        $free = disk_free_space($path);
        $used = $total - $free;

        return [
            'total' => round($total / 1024 / 1024 / 1024, 2), // GB
            'used' => round($used / 1024 / 1024 / 1024, 2),
            'free' => round($free / 1024 / 1024 / 1024, 2),
            'usage_percent' => $total > 0 ? round($used / $total * 100, 2) : 0,
        ];
    }

    private static function getSystemInfo(): array
    {
        return [
            'os' => PHP_OS,
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'unknown',
            'hostname' => gethostname(),
            'project_path' => root_path(),
            'start_time' => date('Y-m-d H:i:s', $_SERVER['REQUEST_TIME'] ?? time()),
        ];
    }

    private static function calculateHitRate(array $info): float
    {
        $hits = (int)($info['keyspace_hits'] ?? 0);
        $misses = (int)($info['keyspace_misses'] ?? 0);
        $total = $hits + $misses;
        return $total > 0 ? round($hits / $total * 100, 2) : 0;
    }
}
