<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\DictType;
use app\model\DictData;
use think\facade\Db;
use think\Response;

/**
 * 字典控制器
 * 路径：/api/v1/system/dict/type/*  +  /api/v1/system/dict/data/*
 * 前端契约：web/src/api/module_system/dict.ts
 */
class DictController
{
    private const TYPE_FIELDS = ['dict_name', 'dict_type', 'status', 'description'];
    private const DATA_FIELDS = [
        'dict_type_id', 'dict_type', 'dict_label', 'dict_value', 'dict_sort',
        'css_class', 'list_class', 'is_default', 'status', 'description',
    ];

    // =============================================================
    //  字典类型
    // =============================================================

    public function typeList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = DictType::where('is_deleted', 0);
        foreach (['dict_name', 'dict_type', 'description'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $total = (clone $query)->count();
        $list = $query->order('id', 'desc')
            ->page($page, $size)
            ->select()
            ->toArray();

        $userMap = UserRef::collect($list);
        foreach ($list as &$row) {
            $row['created_by'] = UserRef::object(isset($row['created_id']) && $row['created_id'] ? (int)$row['created_id'] : null, $userMap);
            $row['updated_by'] = UserRef::object(isset($row['updated_id']) && $row['updated_id'] ? (int)$row['updated_id'] : null, $userMap);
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

    public function typeOptionSelect(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $list = DictType::where('is_deleted', 0)->where('status', 0)
            ->field('id, dict_name, dict_type')
            ->select()
            ->toArray();
        return Result::success($list);
    }

    public function typeDetail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = DictType::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('字典类型不存在');
        return Result::success($row->toArray());
    }

    public function typeCreate(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['dict_name'])) return Result::error('字典名称不能为空');
        if (empty($data['dict_type'])) return Result::error('字典类型不能为空');

        $exists = DictType::where('dict_type', $data['dict_type'])->where('is_deleted', 0)->find();
        if ($exists) return Result::error('字典类型已存在');

        $row = self::pick(self::TYPE_FIELDS, $data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $t = DictType::create($row);
        return Result::success(['id' => $t->id]);
    }

    public function typeUpdate($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $t = DictType::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$t) return Result::error('字典类型不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        if (isset($data['dict_type']) && $data['dict_type'] !== $t->dict_type) {
            $dup = DictType::where('dict_type', $data['dict_type'])
                ->where('id', '<>', (int)$id)
                ->where('is_deleted', 0)
                ->find();
            if ($dup) return Result::error('字典类型已存在');

            // 联动更新字典数据里的 dict_type
            DictData::where('dict_type_id', (int)$id)->update(['dict_type' => $data['dict_type']]);
        }

        $row = self::pick(self::TYPE_FIELDS, $data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $t->save($row);

        return Result::success();
    }

    public function typeDelete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        Db::startTrans();
        try {
            DictType::whereIn('id', $ids)->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
                'deleted_id'   => (int)($payload['sub'] ?? 0),
            ]);
            // 级联软删所属字典数据
            DictData::whereIn('dict_type_id', $ids)->update([
                'is_deleted'   => 1,
                'deleted_time' => date('Y-m-d H:i:s'),
                'deleted_id'   => (int)($payload['sub'] ?? 0),
            ]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return Result::error('删除失败：' . $e->getMessage());
        }

        return Result::success(['deleted' => count($ids)]);
    }

    public function typeStatusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        DictType::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    // =============================================================
    //  字典数据
    // =============================================================

    public function dataList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = DictData::where('is_deleted', 0);
        foreach (['dict_label', 'dict_type', 'dict_value'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        if (isset($q['dict_type_id']) && $q['dict_type_id'] !== '') {
            $query = $query->where('dict_type_id', (int)$q['dict_type_id']);
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $total = (clone $query)->count();
        $list = $query->order('dict_sort', 'asc')
            ->page($page, $size)
            ->select()
            ->toArray();

        $userMap = UserRef::collect($list);
        foreach ($list as &$row) {
            $row['created_by'] = UserRef::object(isset($row['created_id']) && $row['created_id'] ? (int)$row['created_id'] : null, $userMap);
            $row['updated_by'] = UserRef::object(isset($row['updated_id']) && $row['updated_id'] ? (int)$row['updated_id'] : null, $userMap);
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

    public function dataDetail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = DictData::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('字典数据不存在');
        return Result::success($row->toArray());
    }

    public function dataCreate(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['dict_type_id'])) return Result::error('字典类型 ID 不能为空');
        if (empty($data['dict_label'])) return Result::error('字典标签不能为空');
        if (!isset($data['dict_value'])) return Result::error('字典值不能为空');

        // 从 type_id 回填 dict_type
        if (empty($data['dict_type'])) {
            $data['dict_type'] = DictType::where('id', (int)$data['dict_type_id'])->value('dict_type');
        }

        $row = self::pick(self::DATA_FIELDS, $data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $d = DictData::create($row);
        return Result::success(['id' => $d->id]);
    }

    public function dataUpdate($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $d = DictData::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$d) return Result::error('字典数据不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        $row = self::pick(self::DATA_FIELDS, $data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $d->save($row);

        return Result::success();
    }

    public function dataDelete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        DictData::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
            'deleted_id'   => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['deleted' => count($ids)]);
    }

    public function dataStatusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        DictData::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    /**
     * GET /system/dict/data/info/:dict_type
     * 按字典类型 code 拉取全部启用数据（下拉框用）
     */
    public function dataInfo($dict_type): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $list = DictData::where('dict_type', $dict_type)
            ->where('is_deleted', 0)
            ->where('status', 0)
            ->order('dict_sort', 'asc')
            ->select()
            ->toArray();
        return Result::success($list);
    }

    // ==================== 辅助 ====================
    private static function pick(array $fields, array $data): array
    {
        $row = [];
        foreach ($fields as $k) {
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
