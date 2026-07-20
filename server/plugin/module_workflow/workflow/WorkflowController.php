<?php
declare(strict_types=1);

namespace plugin\module_workflow\workflow;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\TaskWorkflow;

/**
 * 工作流流程编排控制器
 * 路径: /api/v1/workflow/definition/*
 */
class WorkflowController extends BaseController
{
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $name = $this->request->get('name');
        $code = $this->request->get('code');
        $status = $this->request->get('status');

        $query = TaskWorkflow::where('is_deleted', 0);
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

    public function detail($id): \think\Response
    {
        $wf = TaskWorkflow::where('id', (int) $id)->find();
        return $wf ? Result::success($this->format($wf), '') : Result::error('工作流不存在', 404);
    }

    public function create(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $wf = new TaskWorkflow();
        $wf->name = $body['name'] ?? '';
        $wf->code = $body['code'] ?? '';
        $wf->nodes = $body['nodes'] ?? [];
        $wf->edges = $body['edges'] ?? [];
        $wf->status = (int) ($body['status'] ?? 0);
        $wf->description = $body['description'] ?? '';
        $wf->uuid = $this->genUuid();
        $wf->tenant_id = $auth['tenant_id'] ?? 1;
        $wf->created_id = $auth['sub'] ?? null;
        $wf->is_deleted = 0;
        $wf->save();

        return Result::success($this->format($wf), '工作流创建成功');
    }

    public function update($id): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $wf = TaskWorkflow::where('id', (int) $id)->find();
        if (!$wf) return Result::error('工作流不存在', 404);

        if (isset($body['name'])) $wf->name = $body['name'];
        if (isset($body['code'])) $wf->code = $body['code'];
        if (isset($body['nodes'])) $wf->nodes = $body['nodes'];
        if (isset($body['edges'])) $wf->edges = $body['edges'];
        if (isset($body['status'])) $wf->status = (int) $body['status'];
        if (isset($body['description'])) $wf->description = $body['description'];
        $wf->updated_id = $auth['sub'] ?? null;
        $wf->save();

        return Result::success($this->format($wf), '工作流更新成功');
    }

    public function delete(): \think\Response
    {
        $ids = json_decode($this->request->getContent(), true) ?: [];
        foreach ($ids as $id) {
            $wf = TaskWorkflow::where('id', (int) $id)->find();
            if ($wf) { $wf->is_deleted = 1; $wf->save(); }
        }
        return Result::success(true, '删除成功');
    }

    public function publish($id): \think\Response
    {
        $wf = TaskWorkflow::where('id', (int) $id)->find();
        if (!$wf) return Result::error('工作流不存在', 404);
        $wf->status = 1;
        $wf->save();
        return Result::success($this->format($wf), '发布成功');
    }

    public function execute(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $workflowId = (int) ($body['workflow_id'] ?? 0);
        return Result::success([
            'workflow_id' => $workflowId,
            'workflow_name' => '',
            'status' => 2,
            'start_time' => date('Y-m-d H:i:s'),
            'end_time' => date('Y-m-d H:i:s'),
        ], '执行完成(骨架)');
    }

    private function format($item): array
    {
        return [
            'id' => $item->id, 'uuid' => $item->uuid, 'name' => $item->name, 'code' => $item->code,
            'nodes' => $item->nodes, 'edges' => $item->edges, 'status' => $item->status,
            'description' => $item->description,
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
