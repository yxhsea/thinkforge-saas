<?php
declare(strict_types=1);

namespace plugin\module_cronjob\cronjob;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\TaskNode;

/**
 * 定时任务节点管理控制器
 * 路径: /api/v1/cronjob/node/*
 */
class NodeController extends BaseController
{
    /**
     * GET /cronjob/node/options
     */
    public function options(): \think\Response
    {
        $list = TaskNode::where('is_deleted', 0)->where('status', 0)->select();
        $items = [];
        foreach ($list as $item) {
            $items[] = ['label' => $item->name, 'value' => $item->id, 'code' => $item->code];
        }
        return Result::success($items, '');
    }

    /**
     * GET /cronjob/node/list
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $name = $this->request->get('name');
        $code = $this->request->get('code');
        $status = $this->request->get('status');

        $query = TaskNode::where('is_deleted', 0);
        if ($name) $query->whereLike('name', '%' . $name . '%');
        if ($code) $query->whereLike('code', '%' . $code . '%');
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }

        $list = $query->order('id', 'desc')
            ->paginate(['page' => $pageNo, 'list_rows' => $pageSize]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = $this->format($item);
        }

        return Result::success([
            'items' => $items, 'total' => $list->total(),
            'page_no' => $pageNo, 'page_size' => $pageSize,
        ], '');
    }

    /**
     * GET /cronjob/node/detail/:id
     */
    public function detail($id): \think\Response
    {
        $node = TaskNode::where('id', (int) $id)->find();
        return $node ? Result::success($this->format($node), '')
                     : Result::error('节点不存在', 404);
    }

    /**
     * POST /cronjob/node/create
     */
    public function create(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $node = new TaskNode();
        $node->name = $body['name'] ?? '';
        $node->code = $body['code'] ?? '';
        $node->jobstore = $body['jobstore'] ?? 'default';
        $node->executor = $body['executor'] ?? 'default';
        $node->trigger = $body['trigger'] ?? '';
        $node->trigger_args = $body['trigger_args'] ?? '';
        $node->func = $body['func'] ?? '';
        $node->args = $body['args'] ?? '';
        $node->kwargs = $body['kwargs'] ?? '';
        $node->coalesce = (bool) ($body['coalesce'] ?? false);
        $node->max_instances = (int) ($body['max_instances'] ?? 1);
        $node->start_date = $body['start_date'] ?? '';
        $node->end_date = $body['end_date'] ?? '';
        $node->status = (int) ($body['status'] ?? 0);
        $node->description = $body['description'] ?? '';
        $node->uuid = $this->genUuid();
        $node->tenant_id = $auth['tenant_id'] ?? 1;
        $node->created_id = $auth['sub'] ?? null;
        $node->is_deleted = 0;
        $node->save();

        return Result::success($this->format($node), '节点创建成功');
    }

    /**
     * PUT /cronjob/node/update/:id
     */
    public function update($id): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $node = TaskNode::where('id', (int) $id)->find();
        if (!$node) return Result::error('节点不存在', 404);

        if (isset($body['name'])) $node->name = $body['name'];
        if (isset($body['code'])) $node->code = $body['code'];
        if (isset($body['jobstore'])) $node->jobstore = $body['jobstore'];
        if (isset($body['executor'])) $node->executor = $body['executor'];
        if (isset($body['trigger'])) $node->trigger = $body['trigger'];
        if (isset($body['trigger_args'])) $node->trigger_args = $body['trigger_args'];
        if (isset($body['func'])) $node->func = $body['func'];
        if (isset($body['args'])) $node->args = $body['args'];
        if (isset($body['kwargs'])) $node->kwargs = $body['kwargs'];
        if (isset($body['coalesce'])) $node->coalesce = (bool) $body['coalesce'];
        if (isset($body['max_instances'])) $node->max_instances = (int) $body['max_instances'];
        if (isset($body['start_date'])) $node->start_date = $body['start_date'];
        if (isset($body['end_date'])) $node->end_date = $body['end_date'];
        if (isset($body['status'])) $node->status = (int) $body['status'];
        if (isset($body['description'])) $node->description = $body['description'];
        $node->updated_id = $auth['sub'] ?? null;
        $node->save();

        return Result::success($this->format($node), '节点更新成功');
    }

    public function delete(): \think\Response
    {
        $ids = json_decode($this->request->getContent(), true) ?: [];
        foreach ($ids as $id) {
            $node = TaskNode::where('id', (int) $id)->find();
            if ($node) { $node->is_deleted = 1; $node->save(); }
        }
        return Result::success(true, '删除成功');
    }

    public function clear(): \think\Response
    {
        TaskNode::where('is_deleted', 0)->update(['is_deleted' => 1]);
        return Result::success(true, '已清理');
    }

    public function statusBatch(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        foreach (($body['ids'] ?? []) as $id) {
            $node = TaskNode::where('id', (int) $id)->find();
            if ($node) { $node->status = (int) ($body['status'] ?? 0); $node->save(); }
        }
        return Result::success(true, '批量操作成功');
    }

    public function execute($id): \think\Response
    {
        return Result::success(['job_id' => 0, 'status' => 0, 'trigger' => 'now'], '执行成功(骨架)');
    }

    private function format($item): array
    {
        return [
            'id' => $item->id, 'uuid' => $item->uuid, 'name' => $item->name, 'code' => $item->code,
            'jobstore' => $item->jobstore, 'executor' => $item->executor, 'trigger' => $item->trigger,
            'trigger_args' => $item->trigger_args, 'func' => $item->func, 'args' => $item->args,
            'kwargs' => $item->kwargs, 'coalesce' => (bool) $item->coalesce,
            'max_instances' => $item->max_instances, 'start_date' => $item->start_date,
            'end_date' => $item->end_date, 'status' => $item->status, 'description' => $item->description,
            'created_time' => $item->created_time, 'updated_time' => $item->updated_time,
        ];
    }

    private function genUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000, random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff));
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
