<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Notice;
use think\Response;

/**
 * 系统通知控制器
 * 路径：/api/v1/system/notice/*
 * 前端契约：web/src/api/module_system/notice.ts
 *
 * 字段：notice_title / notice_type / notice_content / status / description
 * 类型：notice_type 字符串 "1"(通知) / "2"(公告)；status int 0(启用) / 1(停用)
 */
class NoticeController
{
    private const FIELDS = [
        'notice_title', 'notice_type', 'notice_content',
        'status', 'description',
    ];

    /**
     * GET /system/notice/panel
     * 顶栏铃铛下拉：只取启用状态的最近 5 条
     */
    public function panel(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $rows = Notice::where('is_deleted', 0)
            ->where('status', 0)
            ->order('id', 'desc')
            ->limit(5)
            ->select()
            ->toArray();

        $notices  = [];
        $messages = [];
        foreach ($rows as $r) {
            $item = [
                'id'      => (int)$r['id'],
                'title'   => (string)$r['notice_title'],
                'content' => (string)($r['description'] ?? ''),
                'time'    => (string)$r['updated_time'],
                'type'    => (string)$r['notice_type'],
            ];
            // type=2 公告归 notices，type=1 通知归 messages
            if ((string)$r['notice_type'] === '2') {
                $notices[] = array_merge($item, ['notice_title' => $r['notice_title']]);
            } else {
                $messages[] = $item;
            }
        }

        return Result::success([
            'notices'  => $notices,
            'messages' => $messages,
            'pendings' => [],
        ]);
    }

    /**
     * GET /system/notice/unread-count
     * 骨架期返回启用总数
     */
    public function unreadCount(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $count = Notice::where('is_deleted', 0)->where('status', 0)->count();
        return Result::success($count);
    }

    /**
     * GET /system/notice/list
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $query = Notice::where('is_deleted', 0);

        if (!empty($q['notice_title'])) {
            $query = $query->whereLike('notice_title', '%' . $q['notice_title'] . '%');
        }
        if (!empty($q['notice_type']) && $q['notice_type'] !== '') {
            $query = $query->where('notice_type', (string)$q['notice_type']);
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }
        if (!empty($q['description'])) {
            $query = $query->whereLike('description', '%' . $q['description'] . '%');
        }

        $total = (clone $query)->count();
        $list = $query->order('id', 'desc')
            ->page($page, $size)
            ->select()
            ->toArray();

        // 回填 created_by / updated_by
        $userMap = UserRef::collect($list);
        foreach ($list as &$row) {
            $row['created_by'] = UserRef::object(
                isset($row['created_id']) ? (int)$row['created_id'] : null,
                $userMap
            );
            $row['updated_by'] = UserRef::object(
                isset($row['updated_id']) ? (int)$row['updated_id'] : null,
                $userMap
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
     * GET /system/notice/available
     * 面向租户可见的启用通知（暂等同 list 只筛 status=0）
     */
    public function available(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $rows = Notice::where('is_deleted', 0)
            ->where('status', 0)
            ->order('id', 'desc')
            ->limit(50)
            ->select()
            ->toArray();

        return Result::success([
            'items'    => $rows,
            'total'    => count($rows),
            'has_next' => false,
        ]);
    }

    /**
     * GET /system/notice/detail/:id
     */
    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $row = Notice::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('通知不存在');

        $data = $row->toArray();
        $userMap = UserRef::collect([$data]);
        $data['created_by'] = UserRef::object(
            isset($data['created_id']) ? (int)$data['created_id'] : null,
            $userMap
        );
        $data['updated_by'] = UserRef::object(
            isset($data['updated_id']) ? (int)$data['updated_id'] : null,
            $userMap
        );

        return Result::success($data);
    }

    /**
     * POST /system/notice/create
     */
    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['notice_title'])) return Result::error('通知标题不能为空');
        if (empty($data['notice_type'])) return Result::error('通知类型不能为空');

        $row = self::pickFields($data);
        $row['uuid']       = self::uuid();
        $row['tenant_id']  = 1;
        $row['created_id'] = (int)($payload['sub'] ?? 0);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);

        $n = Notice::create($row);
        return Result::success(['id' => $n->id]);
    }

    /**
     * PUT /system/notice/update/:id
     */
    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $n = Notice::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$n) return Result::error('通知不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        $row = self::pickFields($data);
        $row['updated_id'] = (int)($payload['sub'] ?? 0);
        $n->save($row);

        return Result::success();
    }

    /**
     * DELETE /system/notice/delete
     * body: [1,2,3]  或  {ids:[1,2,3]}
     */
    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['ids'])) {
            $ids = $decoded['ids'];
        } else {
            $ids = is_array($decoded) ? $decoded : request()->post();
        }
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        Notice::whereIn('id', $ids)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
            'deleted_id'   => (int)($payload['sub'] ?? 0),
        ]);
        return Result::success(['deleted' => count($ids)]);
    }

    /**
     * PATCH /system/notice/status/batch
     */
    public function statusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        Notice::whereIn('id', $ids)->update([
            'status'     => $status,
            'updated_id' => (int)($payload['sub'] ?? 0),
        ]);
        return Result::success(['updated' => count($ids)]);
    }

    /**
     * POST /system/notice/read/:id
     * 骨架期未建阅读记录表，返回成功即可
     */
    public function read($id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        return Result::success(['id' => (int)$id]);
    }

    /**
     * POST /system/notice/read-all
     */
    public function readAll(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        return Result::success();
    }

    /**
     * POST /system/notice/export
     * 骨架期返回空 CSV，避免 Blob 报错
     */
    public function export(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $csv = "\xEF\xBB\xBFID,标题,类型,状态,描述,创建时间\n";
        $rows = Notice::where('is_deleted', 0)->order('id', 'desc')->select()->toArray();
        foreach ($rows as $r) {
            $csv .= sprintf(
                "%d,\"%s\",\"%s\",\"%s\",\"%s\",\"%s\"\n",
                (int)$r['id'],
                str_replace('"', '""', (string)$r['notice_title']),
                ((string)$r['notice_type'] === '2' ? '公告' : '通知'),
                ((int)$r['status'] === 0 ? '启用' : '停用'),
                str_replace('"', '""', (string)($r['description'] ?? '')),
                (string)$r['created_time']
            );
        }

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="notice.csv"',
        ]);
    }

    // ==================== 辅助 ====================
    private static function pickFields(array $data): array
    {
        $row = [];
        foreach (self::FIELDS as $k) {
            if (array_key_exists($k, $data)) {
                if ($k === 'status') {
                    $row[$k] = (int)$data[$k];
                } elseif ($k === 'notice_type') {
                    $row[$k] = (string)$data[$k];
                } else {
                    $row[$k] = $data[$k];
                }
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
