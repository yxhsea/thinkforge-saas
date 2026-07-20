<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Role;
use think\facade\Db;
use think\Response;

/**
 * 角色控制器
 * 路径：/api/v1/system/role/*
 * 前端契约：web/src/api/module_system/role.ts
 */
class RoleController
{
    private const FIELDS = [
        'name', 'code', 'order', 'status', 'data_scope', 'description',
    ];

    /**
     * GET /system/role/list
     * query: page_no, page_size, name, code, status
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = Role::where('is_deleted', 0);
        foreach (['name', 'code', 'description'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        foreach (['status', 'data_scope'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->where($k, (int)$q[$k]);
            }
        }

        $total = (clone $query)->count();
        $list = $query->order('order', 'asc')
            ->page($page, $size)
            ->select()
            ->toArray();

        // 批量补 created_by / updated_by
        $userMap = UserRef::collect($list);
        foreach ($list as &$row) {
            $row['created_by'] = UserRef::object(
                $row['created_id'] ? (int)$row['created_id'] : null, $userMap
            );
            $row['updated_by'] = UserRef::object(
                $row['updated_id'] ? (int)$row['updated_id'] : null, $userMap
            );
        }
        unset($row);

        return Result::success([
            'items'     => $list,
            'total'     => $total,
            'page_no'   => $page,
            'page_size' => $size,
            'has_next'  => $page * $size < $total,
        ]);
    }

    /**
     * GET /system/role/detail/{id}
     */
    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $role = Role::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$role) return Result::error('角色不存在');

        $data = $role->toArray();

        // 前端期待 menus 为对象数组 [{id, name}, ...]，取 .map(m => m.id)
        $menuIds = Db::name('sys_role_menus')
            ->where('role_id', (int)$id)
            ->column('menu_id');
        if ($menuIds) {
            $data['menus'] = Db::name('platform_menu')
                ->whereIn('id', $menuIds)
                ->where('is_deleted', 0)
                ->field('id, name')
                ->select()
                ->toArray();
        } else {
            $data['menus'] = [];
        }

        // depts 目前无 role_dept 表，返回空数组
        $data['depts'] = [];

        return Result::success($data);
    }

    /**
     * POST /system/role/create
     */
    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['name'])) return Result::error('角色名称不能为空');
        if (empty($data['code'])) return Result::error('角色编码不能为空');

        // code 唯一校验
        $exists = Role::where('code', $data['code'])->where('is_deleted', 0)->find();
        if ($exists) return Result::error('角色编码已存在');

        $row = self::pickFields($data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $role = Role::create($row);
        return Result::success(['id' => $role->id]);
    }

    /**
     * PUT /system/role/update/{id}
     */
    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $role = Role::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$role) return Result::error('角色不存在');
        if ($role->code === 'super_admin') {
            return Result::error('超级管理员角色不允许修改');
        }

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        // code 唯一校验
        if (isset($data['code']) && $data['code'] !== $role->code) {
            $dup = Role::where('code', $data['code'])
                ->where('id', '<>', (int)$id)
                ->where('is_deleted', 0)
                ->find();
            if ($dup) return Result::error('角色编码已存在');
        }

        $row = self::pickFields($data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $role->save($row);

        return Result::success();
    }

    /**
     * DELETE /system/role/delete  body: [1,2,3]
     */
    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        // 禁止删除超级管理员
        $superId = Role::where('code', 'super_admin')->value('id');
        if ($superId && in_array((int)$superId, $ids, true)) {
            return Result::error('超级管理员角色不允许删除');
        }

        Db::startTrans();
        try {
            Role::whereIn('id', $ids)->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
                'deleted_id'   => (int)($payload['sub'] ?? 0),
            ]);
            // 清理关联
            Db::name('sys_role_menus')->whereIn('role_id', $ids)->delete();
            Db::name('sys_user_roles')->whereIn('role_id', $ids)->delete();
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return Result::error('删除失败：' . $e->getMessage());
        }

        return Result::success(['deleted' => count($ids)]);
    }

    /**
     * PATCH /system/role/status/batch  body: {ids:[], status:0|1}
     */
    public function statusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        $superId = Role::where('code', 'super_admin')->value('id');
        if ($superId && in_array((int)$superId, $ids, true)) {
            return Result::error('超级管理员角色不允许修改状态');
        }

        Role::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    /**
     * PUT /system/role/permission
     * body: { data_scope, role_ids:[], menu_ids:[], dept_ids:[] }
     */
    public function permission(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        $roleIds = array_values(array_filter(array_map('intval', (array)($data['role_ids'] ?? []))));
        $menuIds = array_values(array_filter(array_map('intval', (array)($data['menu_ids'] ?? []))));
        $dataScope = isset($data['data_scope']) ? (int)$data['data_scope'] : null;
        if (!$roleIds) return Result::error('参数错误：role_ids 不能为空');

        Db::startTrans();
        try {
            // 更新角色的 data_scope
            if ($dataScope !== null) {
                Role::whereIn('id', $roleIds)->update([
                    'data_scope' => $dataScope,
                    'updated_id' => (int)($payload['sub'] ?? 0),
                ]);
            }

            // 重建 role_menus 关联
            Db::name('sys_role_menus')->whereIn('role_id', $roleIds)->delete();
            if ($menuIds) {
                $rows = [];
                foreach ($roleIds as $rid) {
                    foreach ($menuIds as $mid) {
                        $rows[] = ['role_id' => $rid, 'menu_id' => $mid];
                    }
                }
                Db::name('sys_role_menus')->insertAll($rows);
            }

            // dept_ids 目前无 role_dept 表，接收但不落库
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return Result::error('权限分配失败：' . $e->getMessage());
        }

        return Result::success();
    }

    // ==================== 辅助方法 ====================

    private static function pickFields(array $data): array
    {
        $row = [];
        foreach (self::FIELDS as $k) {
            if (array_key_exists($k, $data)) $row[$k] = $data[$k];
        }
        return $row;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
