<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\Captcha;
use app\common\JwtUtil;
use app\common\Result;
use app\model\User;
use think\facade\Cache;
use think\facade\Db;
use think\Response;

/**
 * 认证控制器
 * 前缀 /api/v1/system/auth
 */
class Auth
{
    /**
     * POST /system/auth/login
     * Body (multipart/form-data): username, password, captcha?, captcha_key?, remember?, login_type?
     */
    public function login(): Response
    {
        $req = request();
        $username    = (string)$req->param('username', '');
        $password    = (string)$req->param('password', '');
        $captcha     = (string)$req->param('captcha', '');
        $captchaKey  = (string)$req->param('captcha_key', '');

        if ($username === '' || $password === '') {
            return Result::error('用户名或密码不能为空');
        }

        // 验证码校验（仅当用户输入了 captcha 才校验；enable=false 时前端不填，跳过）
        if ($captcha !== '' && !Captcha::verify($captchaKey, $captcha)) {
            return Result::error('验证码错误或已过期');
        }

        /** @var User|null $user */
        $user = User::where('username', $username)
            ->where('is_deleted', 0)
            ->find();

        if (!$user) {
            return Result::error('用户名或密码错误');
        }
        if ((int)$user->status !== 0) {
            return Result::error('账号已被停用');
        }
        if (!password_verify($password, (string)$user->password)) {
            return Result::error('用户名或密码错误');
        }

        // 更新最后登录时间
        $user->last_login = date('Y-m-d H:i:s');
        $user->save();

        $userArr = [
            'id'           => (int)$user->id,
            'username'     => (string)$user->username,
            'tenant_id'    => (int)$user->tenant_id,
            'is_superuser' => (bool)$user->is_superuser,
        ];
        $access  = JwtUtil::issueAccess($userArr);
        $refresh = JwtUtil::issueRefresh($userArr);

        // 单租户固定返回
        $tenants = [[
            'id'   => 1,
            'name' => '默认租户',
            'code' => 'default',
        ]];

        return Result::success([
            'access_token'  => $access,
            'refresh_token' => $refresh,
            'token_type'    => 'Bearer',
            'expires_in'    => JwtUtil::accessTtl(),
            'tenants'       => $tenants,
        ], '登录成功');
    }

    /**
     * GET /system/auth/captcha/get
     */
    public function captcha(): Response
    {
        return Result::success(Captcha::make());
    }

    /**
     * POST /system/auth/token/refresh
     * Body: { refresh_token }
     */
    public function refresh(): Response
    {
        $refreshToken = (string)request()->param('refresh_token', '');
        $payload = $refreshToken !== '' ? JwtUtil::decode($refreshToken) : null;

        if (!$payload || ($payload['type'] ?? '') !== 'refresh') {
            return Result::tokenExpired('刷新令牌无效或已过期');
        }

        $user = User::where('id', (int)($payload['sub'] ?? 0))
            ->where('is_deleted', 0)
            ->find();
        if (!$user) {
            return Result::tokenExpired('用户不存在');
        }

        $userArr = [
            'id'           => (int)$user->id,
            'username'     => (string)$user->username,
            'tenant_id'    => (int)$user->tenant_id,
            'is_superuser' => (bool)$user->is_superuser,
        ];
        return Result::success([
            'access_token'  => JwtUtil::issueAccess($userArr),
            'refresh_token' => JwtUtil::issueRefresh($userArr),
            'token_type'    => 'Bearer',
            'expires_in'    => JwtUtil::accessTtl(),
        ], '刷新成功');
    }

    /**
     * POST /system/auth/logout
     * Body: { token }
     * 将 token 加入 Redis 黑名单直至过期
     */
    public function logout(): Response
    {
        $token = (string)request()->param('token', '');
        if ($token === '') {
            return Result::success(null, '已退出');
        }
        $payload = JwtUtil::decode($token);
        if ($payload && isset($payload['exp'])) {
            $ttl = max(1, (int)$payload['exp'] - time());
            Cache::store('redis')->set('token_blacklist:' . md5($token), 1, $ttl);
        }
        return Result::success(null, '已退出');
    }

    /**
     * GET /system/auth/tenants
     * 多租户策略：超管返回全部租户列表；普通用户仅返回所属租户
     */
    public function tenants(): Response
    {
        $payload = $this->payloadFromHeader();
        if (!$payload) {
            return Result::unauthorized('请先登录');
        }
        $user = User::where('id', (int)($payload['sub'] ?? 0))->find();
        if (!$user) {
            return Result::unauthorized('用户不存在');
        }

        $isSuperuser = (bool)$user->is_superuser;
        $currentTenantId = (int)($payload['tenant_id'] ?? $user->tenant_id);

        if ($isSuperuser) {
            // 超管可切换到任意启用的租户
            $rows = Db::name('platform_tenant')
                ->where('is_deleted', 0)
                ->where('status', 0)
                ->field('id, name, code')
                ->order('sort', 'asc')
                ->order('id', 'asc')
                ->select()
                ->toArray();
        } else {
            // 普通用户只能看到自己的租户
            $row = Db::name('platform_tenant')
                ->where('id', $user->tenant_id)
                ->where('is_deleted', 0)
                ->where('status', 0)
                ->field('id, name, code')
                ->find();
            $rows = $row ? [$row] : [];
        }

        return Result::success($rows);
    }

    /**
     * POST /system/auth/select-tenant
     * Body: { tenant_id }
     * 多租户策略：超管可切换到任意租户；普通用户忽略入参（固定自己的租户）
     */
    public function selectTenant(): Response
    {
        $payload = $this->payloadFromHeader();
        if (!$payload) {
            return Result::unauthorized('请先登录');
        }
        $user = User::where('id', (int)($payload['sub'] ?? 0))->find();
        if (!$user) {
            return Result::unauthorized('用户不存在');
        }

        $isSuperuser = (bool)$user->is_superuser;
        $rawBody = request()->getContent();
        $data = $rawBody !== '' ? (json_decode($rawBody, true) ?? []) : [];
        $targetTenantId = (int)($data['tenant_id'] ?? 0);

        if ($isSuperuser) {
            // 超管：可切换到任意租户（需存在且启用）
            if ($targetTenantId <= 0) {
                return Result::error('请指定租户');
            }
            $tenant = Db::name('platform_tenant')
                ->where('id', $targetTenantId)
                ->where('is_deleted', 0)
                ->find();
            if (!$tenant) {
                return Result::error('租户不存在');
            }
            if ((int)$tenant['status'] !== 0) {
                return Result::error('该租户已被停用');
            }
        } else {
            // 普通用户：固定为自己的租户，忽略入参
            $targetTenantId = (int)$user->tenant_id;
        }

        $userArr = [
            'id'           => (int)$user->id,
            'username'     => (string)$user->username,
            'tenant_id'    => $targetTenantId,
            'is_superuser' => $isSuperuser,
        ];
        return Result::success([
            'access_token' => JwtUtil::issueAccess($userArr),
            'token_type'   => 'Bearer',
            'expires_in'   => JwtUtil::accessTtl(),
            'tenant_id'    => $targetTenantId,
            'tenant_name'  => $isSuperuser
                ? (Db::name('platform_tenant')->where('id', $targetTenantId)->value('name') ?: '')
                : '',
        ], '切换租户成功');
    }

    /**
     * 从 Authorization 头解析 JWT payload
     */
    private function payloadFromHeader(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
