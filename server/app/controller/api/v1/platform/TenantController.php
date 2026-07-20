<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use app\service\TenantService;
use think\facade\Db;
use think\Response;

/**
 * 租户管理控制器
 * 路径：/api/v1/platform/tenant/*
 * 对齐 FastapiAdmin 的 /platform/tenant/* 接口契约
 */
class TenantController
{
    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }

    /** 获取 JSON body（兼容 Content-Type: application/json） */
    private static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /** 生成 UUID v4 */
    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * GET /platform/tenant/list
     * 分页查询租户列表
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $page = max(1, (int)request()->param('page_no', 1));
        $size = max(1, min(100, (int)request()->param('page_size', 10)));
        $name = request()->param('name', '');
        $code = request()->param('code', '');
        $status = request()->param('status');

        $query = Db::name('platform_tenant')->where('is_deleted', 0);

        if ($name !== '' && $name !== null) {
            $query->whereLike('name', "%{$name}%");
        }
        if ($code !== '' && $code !== null) {
            $query->whereLike('code', "%{$code}%");
        }
        if ($status !== null && $status !== '') {
            $query->where('status', (int)$status);
        }

        $total = (clone $query)->count();
        $list = $query->order('id', 'asc')
            ->page($page, $size)
            ->select()
            ->toArray();

        return Result::success([
            'items' => $list,
            'total' => $total,
            'page_no' => $page,
            'page_size' => $size,
        ]);
    }

    /**
     * GET /platform/tenant/detail/:id
     */
    public function detail(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $tenant = Db::name('platform_tenant')
            ->where('id', $id)
            ->where('is_deleted', 0)
            ->find();

        if (!$tenant) {
            return Result::error('租户不存在');
        }

        return Result::success($tenant);
    }

    /**
     * POST /platform/tenant/create
     * 多租户版：创建租户 + 初始化管理员账号 + 默认角色 + 分配套餐菜单
     */
    public function create(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $data = self::jsonBody();
        if (empty($data)) $data = request()->param();

        try {
            $result = (new TenantService())->createTenant($data);
        } catch (\InvalidArgumentException $e) {
            return Result::error($e->getMessage());
        } catch (\RuntimeException $e) {
            return Result::error($e->getMessage());
        }

        $tenant = Db::name('platform_tenant')->find($result['tenant_id']);

        return Result::success([
            'tenant'          => $tenant,
            'admin_user_id'   => $result['admin_user_id'],
            'admin_username'  => $result['admin_username'],
            'admin_password'  => 'admin123',  // 提示前端首登后修改
            'admin_role_id'   => $result['admin_role_id'],
        ], '创建租户成功，管理员账号已初始化');
    }

    /**
     * PUT /platform/tenant/update/:id
     */
    public function update(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $tenant = Db::name('platform_tenant')
            ->where('id', $id)
            ->where('is_deleted', 0)
            ->find();

        if (!$tenant) {
            return Result::error('租户不存在');
        }

        $data = self::jsonBody();
        if (empty($data)) $data = request()->param();
        unset($data['id']);
        $data['updated_time'] = date('Y-m-d H:i:s');

        Db::name('platform_tenant')->where('id', $id)->update($data);
        $tenant = Db::name('platform_tenant')->find($id);

        return Result::success($tenant, '修改租户成功');
    }

    /**
     * DELETE /platform/tenant/delete
     * 批量删除
     */
    public function delete(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $ids = request()->param('ids', []);
        if (empty($ids)) {
            $body = self::jsonBody();
            $ids = is_array($body) ? $body : ($body['ids'] ?? []);
        }

        if (empty($ids)) {
            return Result::error('请提供要删除的租户ID列表');
        }

        // 不允许删除系统租户 id=1
        if (in_array(1, $ids)) {
            return Result::error('不允许删除系统租户');
        }

        $now = date('Y-m-d H:i:s');
        Db::name('platform_tenant')
            ->whereIn('id', $ids)
            ->update(['is_deleted' => 1, 'deleted_time' => $now]);

        return Result::success(null, '删除租户成功');
    }

    /**
     * PATCH /platform/tenant/status/batch
     * 批量修改状态
     */
    public function statusBatch(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $body = self::jsonBody();
        $ids = $body['ids'] ?? [];
        $status = $body['status'] ?? null;

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请提供ID列表');
        }

        if (in_array(1, $ids)) {
            return Result::error('不允许修改系统租户状态');
        }

        Db::name('platform_tenant')
            ->whereIn('id', $ids)
            ->update(['status' => (int)$status, 'updated_time' => date('Y-m-d H:i:s')]);

        return Result::success(null, '批量修改租户状态成功');
    }

    /**
     * PUT /platform/tenant/status/:id
     * 切换启/禁用
     */
    public function toggleStatus(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        if ($id === 1) {
            return Result::error('不允许修改系统租户状态');
        }

        $tenant = Db::name('platform_tenant')->find($id);
        if (!$tenant) return Result::error('租户不存在');

        $newStatus = (int)$tenant['status'] === 0 ? 1 : 0;
        Db::name('platform_tenant')->where('id', $id)->update([
            'status' => $newStatus,
            'updated_time' => date('Y-m-d H:i:s'),
        ]);

        return Result::success(null, '修改租户状态成功');
    }
}
