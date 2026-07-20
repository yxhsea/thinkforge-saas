<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Position;
use think\Response;

/**
 * 岗位控制器
 * 路径：/api/v1/system/position/*
 * 前端契约：web/src/api/module_system/position.ts
 */
class PositionController
{
    private const FIELDS = ['name', 'code', 'order', 'status', 'description'];

    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = Position::where('is_deleted', 0);
        foreach (['name', 'code', 'description'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $total = (clone $query)->count();
        $list = $query->order('order', 'asc')
            ->page($page, $size)
            ->select()
            ->toArray();

        $userMap = UserRef::collect($list);
        foreach ($list as &$row) {
            $row['created_by'] = UserRef::object($row['created_id'] ? (int)$row['created_id'] : null, $userMap);
            $row['updated_by'] = UserRef::object($row['updated_id'] ? (int)$row['updated_id'] : null, $userMap);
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

    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $pos = Position::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$pos) return Result::error('岗位不存在');

        return Result::success($pos->toArray());
    }

    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['name'])) return Result::error('岗位名称不能为空');
        if (empty($data['code'])) return Result::error('岗位编码不能为空');

        $exists = Position::where('code', $data['code'])->where('is_deleted', 0)->find();
        if ($exists) return Result::error('岗位编码已存在');

        $row = self::pickFields($data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $pos = Position::create($row);
        return Result::success(['id' => $pos->id]);
    }

    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $pos = Position::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$pos) return Result::error('岗位不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        if (isset($data['code']) && $data['code'] !== $pos->code) {
            $dup = Position::where('code', $data['code'])
                ->where('id', '<>', (int)$id)
                ->where('is_deleted', 0)
                ->find();
            if ($dup) return Result::error('岗位编码已存在');
        }

        $row = self::pickFields($data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $pos->save($row);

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

        Position::whereIn('id', $ids)->update([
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

        Position::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    // ==================== 辅助 ====================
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
