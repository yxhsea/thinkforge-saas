<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\model\User;
use app\model\Menu;
use app\model\Role;
use app\model\TenantPlugin;
use app\model\Plugin;
use think\facade\Db;
use think\Response;

/**
 * 用户控制器
 * 路径：/api/v1/system/user/*
 */
class UserController
{
    /**
     * GET /system/user/current/info
     */
    public function currentInfo(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $user = User::with(['roles'])
            ->where('id', (int)($payload['sub'] ?? 0))
            ->where('is_deleted', 0)->find();
        if (!$user) return Result::unauthorized('用户不存在');

        if ((bool)$user->is_superuser) {
            $query = Menu::where('is_deleted', 0)->where('status', 0);

            // 过滤被禁用插件的菜单
            $tenantId = (int)($payload['tenant_id'] ?? 0);
            if ($tenantId) {
                $disabledPluginCodes = TenantPlugin::alias('tp')
                    ->join('tf_platform_plugin p', 'p.id = tp.plugin_id')
                    ->where('tp.tenant_id', $tenantId)
                    ->where('tp.enabled', 0)
                    ->where('p.is_deleted', 0)
                    ->column('p.code');

                if (!empty($disabledPluginCodes)) {
                    // 排除所有被禁用插件的菜单
                    $excludeNames = [];
                    foreach ($disabledPluginCodes as $code) {
                        $excludeNames[] = "{$code}_management";
                    }
                    // 构建 permission 过滤条件：permission 为 NULL 或者不以任何禁用前缀开头
                    $permClauses = [];
                    foreach ($disabledPluginCodes as $code) {
                        $permClauses[] = "(permission IS NULL OR permission NOT LIKE 'module_{$code}:%')";
                    }
                    $permSql = implode(' AND ', $permClauses);

                    $query->where(function ($q) use ($permSql, $excludeNames) {
                        if ($permSql) {
                            $q->whereRaw($permSql);
                        }
                        if (!empty($excludeNames)) {
                            $q->whereNotIn('name', $excludeNames);
                        }
                    });
                }
            }

            $flat = $query->order('order', 'asc')->select()->toArray();
            $menus = self::buildMenuTree($flat);
        } else {
            $menus = [];
        }

        return Result::success(self::formatUser($user, $menus));
    }

    /**
     * GET /system/user/list?page_no=1&page_size=10&username=&name=&status=&dept_id=
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $req = request();
        $page = max(1, (int)$req->param('page_no', 1));
        $size = min(200, max(1, (int)$req->param('page_size', 10)));

        $q = User::with(['roles'])->where('is_deleted', 0);

        foreach (['username', 'name', 'mobile', 'email'] as $k) {
            $v = trim((string)$req->param($k, ''));
            if ($v !== '') $q->whereLike($k, "%{$v}%");
        }
        if (($status = $req->param('status', null)) !== null && $status !== '') {
            $q->where('status', (int)$status);
        }
        if (($deptId = $req->param('dept_id', null)) !== null && $deptId !== '') {
            $q->where('dept_id', (int)$deptId);
        }

        $total = (clone $q)->count();
        $items = $q->order('id', 'desc')
            ->page($page, $size)->select();

        // 批量补 dept / positions / created_by / updated_by，避免 N+1
        $ctx = self::buildUserContext($items);

        $list = [];
        foreach ($items as $u) {
            $list[] = self::formatUser($u, null, $ctx);
        }

        return Result::success([
            'items'     => $list,
            'total'     => (int)$total,
            'page_no'   => $page,
            'page_size' => $size,
            'has_next'  => $page * $size < (int)$total,
        ]);
    }

    /**
     * GET /system/user/detail/{id}
     */
    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $user = User::with(['roles'])
            ->where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$user) return Result::error('用户不存在');

        $ctx = self::buildUserContext([$user]);
        return Result::success(self::formatUser($user, null, $ctx));
    }

    /**
     * POST /system/user/create
     */
    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = request()->post();
        $username = trim((string)($data['username'] ?? ''));
        $password = (string)($data['password'] ?? '');
        if ($username === '' || $password === '') return Result::error('用户名/密码不能为空');

        if (User::where('username', $username)->where('is_deleted', 0)->count()) {
            return Result::error('用户名已存在');
        }

        Db::startTrans();
        try {
            $user = new User();
            $user->uuid         = 'user-' . uniqid();
            $user->username     = $username;
            $user->password     = password_hash($password, PASSWORD_BCRYPT);
            $user->name         = (string)($data['name'] ?? $username);
            $user->email        = (string)($data['email'] ?? '');
            $user->mobile       = (string)($data['mobile'] ?? '');
            $user->gender       = (string)($data['gender'] ?? '2');
            $user->status       = (int)($data['status'] ?? 0);
            $user->is_superuser = (bool)($data['is_superuser'] ?? false);
            $user->dept_id      = (int)($data['dept_id'] ?? 0) ?: null;
            $user->tenant_id    = 1;
            $user->description  = (string)($data['description'] ?? '');
            $user->created_id   = (int)($payload['sub'] ?? 0);
            $user->save();

            // 角色关联
            $roleIds = (array)($data['role_ids'] ?? []);
            if ($roleIds) $user->roles()->attach($roleIds);

            Db::commit();
            return Result::success(['id' => (int)$user->id]);
        } catch (\Throwable $e) {
            Db::rollback();
            return Result::error('创建失败：' . $e->getMessage());
        }
    }

    /**
     * PUT /system/user/update/{id}
     */
    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $user = User::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$user) return Result::error('用户不存在');

        $data = request()->put();
        if (empty($data)) $data = request()->post();

        Db::startTrans();
        try {
            foreach (['name', 'email', 'mobile', 'gender', 'description', 'avatar'] as $k) {
                if (array_key_exists($k, $data)) $user->$k = (string)$data[$k];
            }
            foreach (['status', 'dept_id'] as $k) {
                if (array_key_exists($k, $data) && $data[$k] !== '') $user->$k = (int)$data[$k];
            }
            if (array_key_exists('is_superuser', $data)) {
                $user->is_superuser = (bool)$data['is_superuser'];
            }
            $user->updated_id = (int)($payload['sub'] ?? 0);
            $user->save();

            if (array_key_exists('role_ids', $data)) {
                $user->roles()->detach();
                $roleIds = (array)$data['role_ids'];
                if ($roleIds) $user->roles()->attach($roleIds);
            }

            Db::commit();
            return Result::success();
        } catch (\Throwable $e) {
            Db::rollback();
            return Result::error('更新失败：' . $e->getMessage());
        }
    }

    /**
     * DELETE /system/user/delete  body: [1,2,3]
     */
    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $ids = (array)request()->getContent(true, 'json') ?: request()->post();
        // JSON body 是纯数组时 ThinkPHP getContent 返回字符串，改用原生解析
        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) $ids = $decoded;
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));

        if (!$ids) return Result::error('参数错误：ids 不能为空');

        // 禁止删除自己/超管
        $selfId = (int)($payload['sub'] ?? 0);
        $ids = array_diff($ids, [$selfId, 1]);
        if (!$ids) return Result::error('不能删除自己或超级管理员');

        User::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_id'   => $selfId,
            'deleted_time' => date('Y-m-d H:i:s'),
        ]);

        return Result::success(['deleted' => count($ids)]);
    }

    /**
     * PATCH /system/user/status/batch  body: {ids:[], status:0|1}
     */
    public function statusBatch(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        User::whereIn('id', $ids)->update(['status' => $status]);
        return Result::success(['updated' => count($ids)]);
    }

    /**
     * PUT /system/user/password/reset/{id}  body: {password:"xxx"}
     */
    public function resetPassword($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        $newPwd = (string)($data['password'] ?? '');
        if (strlen($newPwd) < 6) return Result::error('密码不能少于 6 位');

        $user = User::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$user) return Result::error('用户不存在');

        $user->password   = password_hash($newPwd, PASSWORD_BCRYPT);
        $user->updated_id = (int)($payload['sub'] ?? 0);
        $user->save();

        return Result::success();
    }

    /**
     * PUT /system/user/current/password/change
     * body: {old_password, new_password, confirm_password}
     */
    public function changeCurrentPassword(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        $old = (string)($data['old_password'] ?? '');
        $new = (string)($data['new_password'] ?? '');
        $confirm = (string)($data['confirm_password'] ?? '');

        if ($new !== $confirm) return Result::error('两次输入的新密码不一致');
        if (strlen($new) < 6) return Result::error('新密码不能少于 6 位');

        $user = User::where('id', (int)($payload['sub'] ?? 0))->find();
        if (!$user) return Result::unauthorized();

        if (!password_verify($old, (string)$user->password)) {
            return Result::error('原密码错误');
        }

        $user->password = password_hash($new, PASSWORD_BCRYPT);
        $user->save();

        return Result::success();
    }

    /**
     * PUT /system/user/current/info/update
     */
    public function updateCurrentInfo(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        $user = User::where('id', (int)($payload['sub'] ?? 0))->find();
        if (!$user) return Result::unauthorized();

        foreach (['name', 'email', 'mobile', 'avatar', 'gender', 'description'] as $k) {
            if (array_key_exists($k, $data)) $user->$k = (string)$data[$k];
        }
        $user->save();

        $ctx = self::buildUserContext([$user]);
        return Result::success(self::formatUser($user, null, $ctx));
    }

    // ============================================================
    // Helpers
    // ============================================================

    /**
     * 认证：Authorization: Bearer <token>
     */
    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }

    /**
     * 扁平菜单数组 → 树形结构（按 parent_id 组装）
     */
    private static function buildMenuTree(array $flat, ?int $parentId = null): array
    {
        $tree = [];
        foreach ($flat as $item) {
            $itemParent = $item['parent_id'] !== null ? (int)$item['parent_id'] : null;
            if ($itemParent === $parentId) {
                // title 保留数据库中的中文（不覆盖），仅在空时才回退到 name
                if (empty($item['title'])) {
                    $item['title'] = (string)($item['name'] ?? '');
                }
                $children = self::buildMenuTree($flat, (int)$item['id']);
                if (!empty($children)) $item['children'] = $children;
                $tree[] = $item;
            }
        }
        return $tree;
    }

    /**
     * 统一格式化 User → 数组（含 roles/dept/tenant 信息）
     */
    private static function formatUser($user, array $menus = null, array $ctx = null): array
    {
        $ctx = $ctx ?: ['dept' => [], 'user' => [], 'pos_by_user' => [], 'pos_map' => []];

        $rolesArr = [];
        $roleIds = [];
        $roleNames = [];
        foreach (($user->roles ?? []) as $r) {
            $rolesArr[] = [
                'id' => (int)$r->id, 'name' => (string)$r->name,
                'code' => (string)$r->code, 'status' => (int)$r->status,
            ];
            $roleIds[] = (int)$r->id;
            $roleNames[] = (string)$r->name;
        }

        // dept 嵌套对象
        $deptId = $user->dept_id ? (int)$user->dept_id : null;
        $deptName = $deptId && isset($ctx['dept'][$deptId]) ? (string)$ctx['dept'][$deptId] : '';
        $deptObj = $deptId ? ['id' => $deptId, 'name' => $deptName] : null;

        // positions
        $userId = (int)$user->id;
        $posIds = $ctx['pos_by_user'][$userId] ?? [];
        $positions = [];
        $posNames = [];
        foreach ($posIds as $pid) {
            $pname = $ctx['pos_map'][$pid] ?? '';
            $positions[] = ['id' => (int)$pid, 'name' => (string)$pname];
            $posNames[] = (string)$pname;
        }

        // created_by / updated_by
        $createdId = $user->created_id ? (int)$user->created_id : null;
        $updatedId = $user->updated_id ? (int)$user->updated_id : null;
        $createdBy = $createdId ? [
            'id' => $createdId,
            'name' => (string)($ctx['user'][$createdId] ?? ''),
        ] : null;
        $updatedBy = $updatedId ? [
            'id' => $updatedId,
            'name' => (string)($ctx['user'][$updatedId] ?? ''),
        ] : null;

        $out = [
            'id'           => (int)$user->id,
            'uuid'         => (string)$user->uuid,
            'username'     => (string)$user->username,
            'name'         => (string)$user->name,
            'email'        => (string)($user->email ?? ''),
            'mobile'       => (string)($user->mobile ?? ''),
            'avatar'       => (string)($user->avatar ?? ''),
            'gender'       => (string)($user->gender ?? '2'),
            'is_superuser' => (bool)$user->is_superuser,
            'status'       => (int)$user->status,
            'dept_id'      => $deptId,
            'dept_name'    => $deptName,
            'dept'         => $deptObj,
            'tenant_id'    => (int)$user->tenant_id,
            'tenant_name'  => '默认租户',
            'roles'        => $rolesArr,
            'role_ids'     => $roleIds,
            'role_names'   => $roleNames,
            'positions'    => $positions,
            'position_ids' => $posIds,
            'position_names' => $posNames,
            'description'  => (string)($user->description ?? ''),
            'last_login'   => (string)($user->last_login ?? ''),
            'created_by'   => $createdBy,
            'updated_by'   => $updatedBy,
            'created_time' => (string)($user->created_time ?? ''),
            'updated_time' => (string)($user->updated_time ?? ''),
        ];
        if ($menus !== null) $out['menus'] = $menus;

        return $out;
    }

    /**
     * 批量拉取 dept/positions/created_by 等关联数据，避免 N+1
     * @param iterable $users 一批 User 模型
     * @return array{dept:array, user:array, pos_by_user:array, pos_map:array}
     */
    private static function buildUserContext(iterable $users): array
    {
        $deptIds = [];
        $userIds = [];
        $relIds  = [];
        foreach ($users as $u) {
            $uid = (int)$u->id;
            if ($uid) $userIds[] = $uid;
            if ($u->dept_id)    $deptIds[] = (int)$u->dept_id;
            if ($u->created_id) $relIds[]  = (int)$u->created_id;
            if ($u->updated_id) $relIds[]  = (int)$u->updated_id;
        }
        $deptIds = array_values(array_unique($deptIds));
        $relIds  = array_values(array_unique($relIds));

        // dept: id => name
        $deptMap = [];
        if ($deptIds) {
            $rows = \think\facade\Db::name('sys_dept')
                ->whereIn('id', $deptIds)->column('name', 'id');
            foreach ($rows as $id => $name) $deptMap[(int)$id] = (string)$name;
        }

        // user: id => name (for created_by / updated_by)
        $userMap = [];
        if ($relIds) {
            $rows = \think\facade\Db::name('sys_user')
                ->whereIn('id', $relIds)->column('name', 'id');
            foreach ($rows as $id => $name) $userMap[(int)$id] = (string)$name;
        }

        // positions: user_id => [position_id, ...], position_id => name
        $posByUser = [];
        $posMap = [];
        if ($userIds) {
            $links = \think\facade\Db::name('sys_user_positions')
                ->whereIn('user_id', $userIds)->select()->toArray();
            $posIds = [];
            foreach ($links as $r) {
                $uid = (int)$r['user_id'];
                $pid = (int)$r['position_id'];
                $posByUser[$uid][] = $pid;
                $posIds[] = $pid;
            }
            $posIds = array_values(array_unique($posIds));
            if ($posIds) {
                $rows = \think\facade\Db::name('sys_position')
                    ->whereIn('id', $posIds)->column('name', 'id');
                foreach ($rows as $id => $name) $posMap[(int)$id] = (string)$name;
            }
        }

        return [
            'dept'        => $deptMap,
            'user'        => $userMap,
            'pos_by_user' => $posByUser,
            'pos_map'     => $posMap,
        ];
    }
}
