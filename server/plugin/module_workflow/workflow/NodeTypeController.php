<?php
declare(strict_types=1);

namespace plugin\module_workflow\workflow;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\TaskWorkflowNodeType;

/**
 * 工作流节点类型控制器
 * 路径: /api/v1/workflow/node-type/*
 */
class NodeTypeController extends BaseController
{
    public function options(): \think\Response
    {
        $list = TaskWorkflowNodeType::where('is_deleted', 0)
            ->where('is_active', 1)
            ->order('sort_order', 'asc')
            ->select();
        $items = [];
        foreach ($list as $item) {
            $items[] = [
                'id' => $item->id, 'code' => $item->code, 'name' => $item->name,
                'category' => $item->category, 'args' => $item->args, 'kwargs' => $item->kwargs,
            ];
        }
        return Result::success($items, '');
    }

    public function select(): \think\Response
    {
        return $this->options();
    }

    public function list(): \think\Response
    {
        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $name = $this->request->get('name');
        $code = $this->request->get('code');
        $status = $this->request->get('status');

        $query = TaskWorkflowNodeType::where('is_deleted', 0);
        if ($name) $query->whereLike('name', '%' . $name . '%');
        if ($code) $query->whereLike('code', '%' . $code . '%');
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }

        $list = $query->order('sort_order', 'asc')->order('id', 'desc')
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
        $item = TaskWorkflowNodeType::find((int) $id);
        return $item ? Result::success($this->format($item), '') : Result::error('不存在', 404);
    }

    public function create(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $item = new TaskWorkflowNodeType();
        $item->name = $body['name'] ?? '';
        $item->code = $body['code'] ?? '';
        $item->category = $body['category'] ?? 'action';
        $item->func = $body['func'] ?? '';
        $item->args = $body['args'] ?? '';
        $item->kwargs = $body['kwargs'] ?? '';
        $item->sort_order = (int) ($body['sort_order'] ?? 0);
        $item->is_active = (bool) ($body['is_active'] ?? true);
        $item->status = (int) ($body['status'] ?? 0);
        $item->description = $body['description'] ?? '';
        $item->uuid = $this->genUuid();
        $item->tenant_id = $auth['tenant_id'] ?? 1;
        $item->is_deleted = 0;
        $item->save();

        return Result::success($this->format($item), '创建成功');
    }

    public function update($id): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $item = TaskWorkflowNodeType::find((int) $id);
        if (!$item) return Result::error('不存在', 404);

        if (isset($body['name'])) $item->name = $body['name'];
        if (isset($body['code'])) $item->code = $body['code'];
        if (isset($body['category'])) $item->category = $body['category'];
        if (isset($body['func'])) $item->func = $body['func'];
        if (isset($body['args'])) $item->args = $body['args'];
        if (isset($body['kwargs'])) $item->kwargs = $body['kwargs'];
        if (isset($body['sort_order'])) $item->sort_order = (int) $body['sort_order'];
        if (isset($body['is_active'])) $item->is_active = (bool) $body['is_active'];
        if (isset($body['status'])) $item->status = (int) $body['status'];
        if (isset($body['description'])) $item->description = $body['description'];
        $item->save();

        return Result::success($this->format($item), '更新成功');
    }

    public function delete(): \think\Response
    {
        $ids = json_decode($this->request->getContent(), true) ?: [];
        foreach ($ids as $id) {
            $item = TaskWorkflowNodeType::find((int) $id);
            if ($item) { $item->is_deleted = 1; $item->save(); }
        }
        return Result::success(true, '删除成功');
    }

    private function format($item): array
    {
        return [
            'id' => $item->id, 'name' => $item->name, 'code' => $item->code,
            'category' => $item->category, 'func' => $item->func,
            'args' => $item->args, 'kwargs' => $item->kwargs,
            'sort_order' => $item->sort_order, 'is_active' => (bool) $item->is_active,
            'status' => $item->status, 'description' => $item->description,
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
