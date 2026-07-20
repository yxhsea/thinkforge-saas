<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Dept;
use app\model\User;
use think\Response;

/**
 * 部门控制器（树形）
 * 路径：/api/v1/system/dept/*
 * 前端契约：web/src/api/module_system/dept.ts
 */
class DeptController
{
    private const FIELDS = [
        'name', 'code', 'leader', 'phone', 'email',
        'parent_id', 'order', 'status', 'description',
    ];

    /**
     * GET /system/dept/tree
     */
    public function tree(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $query = Dept::where('is_deleted', 0);
        foreach (['name', 'code'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $flat = $query->order('order', 'asc')->select()->toArray();

        // 回填 parent_name（前端详情弹窗用）
        $nameMap = [];
        foreach ($flat as $r) $nameMap[(int)$r['id']] = (string)$r['name'];
        foreach ($flat as &$r) {
            $pid = $r['parent_id'] !== null ? (int)$r['parent_id'] : null;
            $r['parent_name'] = $pid && isset($nameMap[$pid]) ? $nameMap[$pid] : '';
        }
        unset($r);

        // 回填 created_by / updated_by
        $userMap = UserRef::collect($flat);
        foreach ($flat as &$row) {
            $row['created_by'] = UserRef::object(
                $row['created_id'] ? (int)$row['created_id'] : null, $userMap
            );
            $row['updated_by'] = UserRef::object(
                $row['updated_id'] ? (int)$row['updated_id'] : null, $userMap
            );
        }
        unset($row);

        // 有筛选条件时返回扁平（不组树，避免父被过滤掉）
        $filtered = !empty($q['name']) || !empty($q['code']) || (isset($q['status']) && $q['status'] !== '');
        return Result::success($filtered ? $flat : self::buildTree($flat));
    }

    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $dept = Dept::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$dept) return Result::error('部门不存在');

        return Result::success($dept->toArray());
    }

    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['name'])) return Result::error('部门名称不能为空');
        if (empty($data['code'])) return Result::error('部门编码不能为空');

        $exists = Dept::where('code', $data['code'])->where('is_deleted', 0)->find();
        if ($exists) return Result::error('部门编码已存在');

        $row = self::pickFields($data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $dept = Dept::create($row);
        return Result::success(['id' => $dept->id]);
    }

    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $dept = Dept::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$dept) return Result::error('部门不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        if (isset($data['parent_id']) && (int)$data['parent_id'] === (int)$id) {
            return Result::error('父部门不能是自身');
        }

        if (isset($data['code']) && $data['code'] !== $dept->code) {
            $dup = Dept::where('code', $data['code'])
                ->where('id', '<>', (int)$id)
                ->where('is_deleted', 0)
                ->find();
            if ($dup) return Result::error('部门编码已存在');
        }

        $row = self::pickFields($data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $dept->save($row);

        return Result::success();
    }

    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        // 有子部门则拒绝
        $childCount = Dept::whereIn('parent_id', $ids)->where('is_deleted', 0)->count();
        if ($childCount > 0) {
            return Result::error('存在子部门，请先删除子部门');
        }

        Dept::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
            'deleted_id'   => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['deleted' => count($ids)]);
    }

    public function statusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        Dept::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    // ==================== 辅助 ====================
    private static function buildTree(array $flat, ?int $parentId = null): array
    {
        $tree = [];
        foreach ($flat as $item) {
            $itemParent = $item['parent_id'] !== null ? (int)$item['parent_id'] : null;
            if ($itemParent === $parentId) {
                $children = self::buildTree($flat, (int)$item['id']);
                if (!empty($children)) $item['children'] = $children;
                $tree[] = $item;
            }
        }
        return $tree;
    }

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
