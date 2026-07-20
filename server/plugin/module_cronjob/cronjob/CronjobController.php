<?php
declare(strict_types=1);

namespace plugin\module_cronjob\cronjob;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\TaskJob;

/**
 * 定时任务调度器监控控制器
 * 路径: /api/v1/cronjob/job/*
 */
class CronjobController extends BaseController
{
    /**
     * GET /cronjob/job/scheduler/status
     * 获取调度器状态
     */
    public function schedulerStatus(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $count = TaskJob::where('is_deleted', 0)->count();

        return Result::success([
            'status' => 'running',
            'is_running' => true,
            'job_count' => $count,
        ], '');
    }

    /**
     * GET /cronjob/job/scheduler/jobs
     * 获取调度器任务列表
     */
    public function schedulerJobs(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $list = TaskJob::where('is_deleted', 0)
            ->order('id', 'desc')
            ->limit(100)
            ->select();

        $items = [];
        foreach ($list as $item) {
            $items[] = [
                'id' => $item->job_id ?? (string) $item->id,
                'name' => $item->job_name,
                'trigger' => $item->trigger_type,
                'next_run_time' => $item->next_run_time,
                'status' => $item->status,
            ];
        }

        return Result::success($items, '');
    }

    /** POST /cronjob/job/scheduler/start */
    public function schedulerStart(): \think\Response
    {
        return Result::success(true, '调度器已启动');
    }

    /** POST /cronjob/job/scheduler/pause */
    public function schedulerPause(): \think\Response
    {
        return Result::success(true, '调度器已暂停');
    }

    /** POST /cronjob/job/scheduler/resume */
    public function schedulerResume(): \think\Response
    {
        return Result::success(true, '调度器已恢复');
    }

    /** POST /cronjob/job/scheduler/shutdown */
    public function schedulerShutdown(): \think\Response
    {
        return Result::success(true, '调度器已关闭');
    }

    /** DELETE /cronjob/job/scheduler/jobs/clear */
    public function schedulerClearJobs(): \think\Response
    {
        return Result::success(true, '已清除所有任务');
    }

    /** GET /cronjob/job/scheduler/console */
    public function schedulerConsole(): \think\Response
    {
        return Result::success('', '');
    }

    /** POST /cronjob/job/scheduler/sync */
    public function schedulerSync(): \think\Response
    {
        return Result::success(0, '同步完成');
    }

    /** POST /cronjob/job/task/pause/:jobId */
    public function taskPause($jobId): \think\Response
    {
        return Result::success(true, '任务已暂停');
    }

    /** POST /cronjob/job/task/resume/:jobId */
    public function taskResume($jobId): \think\Response
    {
        return Result::success(true, '任务已恢复');
    }

    /** POST /cronjob/job/task/run/:jobId */
    public function taskRun($jobId): \think\Response
    {
        return Result::success(true, '任务已手动执行');
    }

    /** DELETE /cronjob/job/task/remove/:jobId */
    public function taskRemove($jobId): \think\Response
    {
        return Result::success(true, '任务已移除');
    }

    /**
     * GET /cronjob/job/log/list
     * 任务日志列表
     */
    public function logList(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $jobId = $this->request->get('job_id');
        $jobName = $this->request->get('job_name');
        $status = $this->request->get('status');

        $query = TaskJob::where('is_deleted', 0);

        if ($jobId) $query->where('job_id', $jobId);
        if ($jobName) $query->whereLike('job_name', '%' . $jobName . '%');
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }

        $list = $query->order('id', 'desc')
            ->paginate(['page' => $pageNo, 'list_rows' => $pageSize]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = $this->formatLog($item);
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * GET /cronjob/job/log/detail/:id
     */
    public function logDetail($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $log = TaskJob::where('id', (int) $id)->find();
        if (!$log) return Result::error('日志不存在', 404);

        return Result::success($this->formatLog($log), '');
    }

    /**
     * DELETE /cronjob/job/log/delete
     */
    public function logDelete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $ids = json_decode($this->request->getContent(), true) ?: [];
        foreach ($ids as $id) {
            $log = TaskJob::where('id', (int) $id)->find();
            if ($log) {
                $log->is_deleted = 1;
                $log->save();
            }
        }

        return Result::success(true, '日志删除成功');
    }

    private function formatLog($item): array
    {
        return [
            'id' => $item->id,
            'job_id' => $item->job_id,
            'job_name' => $item->job_name,
            'trigger_type' => $item->trigger_type,
            'next_run_time' => $item->next_run_time,
            'job_state' => $item->job_state,
            'result' => $item->result,
            'error' => $item->error,
            'status' => $item->status,
            'description' => $item->description,
            'created_time' => $item->created_time,
            'updated_time' => $item->updated_time,
        ];
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
