<?php
declare(strict_types=1);

namespace plugin\module_monitor\monitor;

use app\common\JwtUtil;
use app\common\Result;
use app\common\UserRef;
use app\model\Job;
use app\model\JobLog;
use app\model\User;
use think\Response;

/**
 * 定时任务控制器
 * 路径：/api/v1/monitor/job/*
 */
class JobController
{
    private const FIELDS = [
        'name', 'job_group', 'invoke_target', 'cron_expression',
        'misfire_policy', 'concurrent', 'status', 'description',
    ];

    /**
     * GET /monitor/job/list
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $query = Job::where('is_deleted', 0);

        if (isset($q['name']) && $q['name'] !== '') {
            $query = $query->whereLike('name', '%' . $q['name'] . '%');
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $total = $query->count();
        $items = $query->order('id', 'desc')
            ->limit(($page - 1) * $size, $size)
            ->select()
            ->toArray();

        // 回填 created_by / updated_by
        $userMap = UserRef::collect($items);
        foreach ($items as &$row) {
            $row['created_by'] = UserRef::object(
                $row['created_id'] ? (int)$row['created_id'] : null, $userMap
            );
            $row['updated_by'] = UserRef::object(
                $row['updated_id'] ? (int)$row['updated_id'] : null, $userMap
            );
        }
        unset($row);

        return Result::success([
            'items' => $items,
            'total' => $total,
            'page_no' => $page,
            'page_size' => $size,
        ]);
    }

    /**
     * GET /monitor/job/detail/:id
     */
    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $job = Job::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$job) return Result::error('任务不存在');

        return Result::success($job->toArray());
    }

    /**
     * POST /monitor/job/create
     */
    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['name'])) return Result::error('任务名称不能为空');
        if (empty($data['invoke_target'])) return Result::error('调用目标不能为空');
        if (empty($data['cron_expression'])) return Result::error('cron 表达式不能为空');

        $row = self::pickFields($data);
        $row['uuid'] = self::generateUuid();
        $row['tenant_id'] = $payload['tenant_id'];
        $row['created_time'] = $row['updated_time'] = date('Y-m-d H:i:s');
        $row['created_id'] = $row['updated_id'] = $payload['sub'];

        Job::create($row);
        return Result::success();
    }

    /**
     * PUT /monitor/job/update/:id
     */
    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $job = Job::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$job) return Result::error('任务不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        $row = self::pickFields($data);
        $row['updated_time'] = date('Y-m-d H:i:s');
        $row['updated_id'] = $payload['sub'];

        $job->save($row);
        return Result::success();
    }

    /**
     * DELETE /monitor/job/delete
     */
    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->delete();
        $ids = $data ?: [];
        if (empty($ids)) return Result::error('参数不能为空');

        Job::where('id', 'in', $ids)->update([
            'is_deleted' => 1,
            'updated_time' => date('Y-m-d H:i:s'),
            'updated_id' => $payload['sub'],
        ]);

        return Result::success();
    }

    /**
     * PATCH /monitor/job/status
     * 批量启用/暂停
     */
    public function status(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->patch();
        $ids = $data['ids'] ?? [];
        $status = $data['status'] ?? null;

        if (empty($ids) || $status === null) {
            return Result::error('参数错误');
        }

        Job::where('id', 'in', $ids)->update([
            'status' => (int)$status,
            'updated_time' => date('Y-m-d H:i:s'),
            'updated_id' => $payload['sub'],
        ]);

        return Result::success();
    }

    /**
     * POST /monitor/job/run/:id
     * 立即执行（v1 版本：同步执行，记录日志）
     */
    public function run($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $job = Job::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$job) return Result::error('任务不存在');

        $start = microtime(true);
        $status = 1;
        $message = '';
        $exception = '';

        try {
            // v1 简单实现：只支持 shell 命令
            $target = $job->invoke_target;
            $output = shell_exec($target . ' 2>&1');
            $message = $output ?: '执行成功（无输出）';
        } catch (\Throwable $e) {
            $status = 0;
            $exception = $e->getMessage();
            $message = '执行失败';
        }

        $elapsed = (int)((microtime(true) - $start) * 1000);

        // 记录日志
        JobLog::create([
            'job_id' => $job->id,
            'job_name' => $job->name,
            'invoke_target' => $job->invoke_target,
            'job_message' => $message,
            'status' => $status,
            'exception_info' => $exception,
            'elapsed_ms' => $elapsed,
            'created_time' => date('Y-m-d H:i:s'),
        ]);

        // 更新任务最后执行时间
        $job->save([
            'last_run_time' => date('Y-m-d H:i:s'),
            'updated_time' => date('Y-m-d H:i:s'),
            'updated_id' => $payload['sub'],
        ]);

        return $status === 1 
            ? Result::success(['message' => $message, 'elapsed_ms' => $elapsed])
            : Result::error($message);
    }

    /**
     * GET /monitor/job/log/list
     * 任务执行日志列表
     */
    public function logList(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $query = JobLog::where('is_deleted', 0);

        if (isset($q['job_id']) && $q['job_id'] !== '') {
            $query = $query->where('job_id', (int)$q['job_id']);
        }
        if (isset($q['status']) && $q['status'] !== '') {
            $query = $query->where('status', (int)$q['status']);
        }

        $page = max(1, (int)($q['page_no'] ?? 1));
        $size = min(100, max(1, (int)($q['page_size'] ?? 10)));

        $total = $query->count();
        $items = $query->order('id', 'desc')
            ->limit(($page - 1) * $size, $size)
            ->select()
            ->toArray();

        return Result::success([
            'items' => $items,
            'total' => $total,
            'page_no' => $page,
            'page_size' => $size,
        ]);
    }

    // --- 私有辅助方法 ---

    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }

    private static function pickFields(array $data): array
    {
        $row = [];
        foreach (self::FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $row[$f] = $data[$f];
            }
        }
        return $row;
    }

    private static function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}
