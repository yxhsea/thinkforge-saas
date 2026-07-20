<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Params;
use think\Response;

/**
 * 系统参数控制器
 * 路径：/api/v1/system/param/*
 * 前端契约：web/src/api/module_system/params.ts
 */
class ParamController
{
    private const FIELDS = [
        'config_name', 'config_key', 'config_value', 'config_type',
        'status', 'description',
    ];

    /**
     * GET /system/param/info
     * 登录前拉取站点参数（无需 token）
     * 返回：可公开展示的配置数组（config_type=1 视为公开）
     */
    public function info(): Response
    {
        $list = Params::where('is_deleted', 0)
            ->where('status', 0)
            ->select()
            ->toArray();
        return Result::success($list);
    }

    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = Params::where('is_deleted', 0);
        foreach (['config_name', 'config_key', 'description'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }
        if (isset($q['config_type']) && $q['config_type'] !== '') {
            $query = $query->where('config_type', (int)(bool)$q['config_type']);
        }

        $total = (clone $query)->count();
        $list = $query->order('id', 'desc')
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

        $row = Params::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('参数不存在');
        return Result::success($row->toArray());
    }

    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['config_name'])) return Result::error('参数名称不能为空');
        if (empty($data['config_key'])) return Result::error('参数键名不能为空');

        $exists = Params::where('config_key', $data['config_key'])->where('is_deleted', 0)->find();
        if ($exists) return Result::error('参数键名已存在');

        $row = self::pickFields($data);
        $row['uuid']       = self::uuid();
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $p = Params::create($row);
        return Result::success(['id' => $p->id]);
    }

    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $p = Params::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$p) return Result::error('参数不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        if (isset($data['config_key']) && $data['config_key'] !== $p->config_key) {
            $dup = Params::where('config_key', $data['config_key'])
                ->where('id', '<>', (int)$id)
                ->where('is_deleted', 0)
                ->find();
            if ($dup) return Result::error('参数键名已存在');
        }

        $row = self::pickFields($data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $p->save($row);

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

        Params::whereIn('id', $ids)->update([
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

        Params::whereIn('id', $ids)->update([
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
            if (array_key_exists($k, $data)) {
                $row[$k] = ($k === 'config_type') ? (int)(bool)$data[$k] : $data[$k];
            }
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
