<?php
declare(strict_types=1);

namespace app\common;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use think\facade\Env;

/**
 * JWT 工具类
 * Payload: { sub:user_id, username, tenant_id, is_superuser, type:access|refresh, iat, exp }
 */
class JwtUtil
{
    private static function secret(): string
    {
        return (string)Env::get('jwt.secret', 'thinkforge-pro-default-secret');
    }

    private static function issuer(): string
    {
        return (string)Env::get('jwt.issuer', 'thinkforge-pro');
    }

    public static function accessTtl(): int
    {
        return (int)Env::get('jwt.access_ttl', 7200);
    }

    public static function refreshTtl(): int
    {
        return (int)Env::get('jwt.refresh_ttl', 86400);
    }

    /**
     * 生成 access token
     */
    public static function issueAccess(array $user): string
    {
        return self::issue($user, 'access', self::accessTtl());
    }

    /**
     * 生成 refresh token
     */
    public static function issueRefresh(array $user): string
    {
        return self::issue($user, 'refresh', self::refreshTtl());
    }

    private static function issue(array $user, string $type, int $ttl): string
    {
        $now = time();
        $payload = [
            'iss'          => self::issuer(),
            'iat'          => $now,
            'exp'          => $now + $ttl,
            'sub'          => (int)$user['id'],
            'username'     => (string)$user['username'],
            'tenant_id'    => (int)($user['tenant_id'] ?? 1),
            'is_superuser' => (bool)($user['is_superuser'] ?? false),
            'type'         => $type,
        ];
        return JWT::encode($payload, self::secret(), 'HS256');
    }

    /**
     * 解析并验证 token；失败返回 null
     */
    public static function decode(string $token): ?array
    {
        try {
            $decoded = JWT::decode($token, new Key(self::secret(), 'HS256'));
            return (array)$decoded;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
