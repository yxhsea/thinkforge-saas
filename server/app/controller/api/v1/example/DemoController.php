<?php
declare(strict_types=1);

namespace app\controller\api\v1\example;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\Demo;
use app\model\User;
use app\model\Tenant as TenantModel;
use think\Request;

/**
 * 示例控制器 - Demo 示例 CRUD
 * 路径: /api/v1/example/demo/*
 * 对齐 FastapiAdmin /example/demo/* 接口契约
 */
class DemoController extends BaseController
{
    /**
     * GET /example/demo/list
     * 分页查询示例
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $name = $this->request->get('name');
        $status = $this->request->get('status');
        $tenantId = $this->request->get('tenant_id');

        $query = Demo::where('is_deleted', 0);

        if ($name) {
            $query->whereLike('name', '%' . $name . '%');
        }
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }
        if ($tenantId) {
            $query->where('tenant_id', (int) $tenantId);
        }

        $list = $query->order('id', 'desc')
            ->paginate([
                'page' => $pageNo,
                'list_rows' => $pageSize,
            ]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = $this->formatDemo($item);
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
            'has_next' => $pageNo * $pageSize < $list->total(),
        ], '');
    }

    /**
     * GET /example/demo/detail/:id
     * 获取示例详情
     */
    public function detail($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $demo = Demo::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$demo) {
            return Result::error('示例不存在', 404);
        }

        return Result::success($this->formatDemo($demo), '');
    }

    /**
     * POST /example/demo/create
     * 创建示例
     */
    public function create(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;

        $body = json_decode($this->request->getContent(), true) ?: [];

        $name = trim($body['name'] ?? '');
        if (!$name) {
            return Result::error('请输入名称', 400);
        }

        $demo = new Demo();
        $demo->name = $name;
        $demo->status = (int) ($body['status'] ?? 0);
        $demo->description = $body['description'] ?? null;
        $demo->int_val = $body['int_val'] ?? null;
        $demo->bigint_val = $body['bigint_val'] ?? null;
        $demo->float_val = $body['float_val'] ?? null;
        $demo->bool_val = (bool) ($body['bool_val'] ?? true);
        $demo->date_val = $body['date_val'] ?? null;
        $demo->time_val = $body['time_val'] ?? null;
        $demo->datetime_val = $body['datetime_val'] ?? null;
        $demo->text_val = $body['text_val'] ?? null;
        $demo->json_val = $body['json_val'] ?? null;
        $demo->created_id = $userId;
        $demo->updated_id = $userId;
        $demo->tenant_id = $tenantId;
        $demo->is_deleted = 0;
        $demo->uuid = $this->generateUuid();
        $demo->save();

        return Result::success($this->formatDemo($demo), '创建示例成功');
    }

    /**
     * PUT /example/demo/update/:id
     * 修改示例
     */
    public function update($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;

        $demo = Demo::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$demo) {
            return Result::error('示例不存在', 404);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        if (isset($body['name'])) $demo->name = trim($body['name']);
        if (isset($body['status'])) $demo->status = (int) $body['status'];
        if (array_key_exists('description', $body)) $demo->description = $body['description'];
        if (array_key_exists('int_val', $body)) $demo->int_val = $body['int_val'];
        if (array_key_exists('bigint_val', $body)) $demo->bigint_val = $body['bigint_val'];
        if (array_key_exists('float_val', $body)) $demo->float_val = $body['float_val'];
        if (array_key_exists('bool_val', $body)) $demo->bool_val = (bool) $body['bool_val'];
        if (array_key_exists('date_val', $body)) $demo->date_val = $body['date_val'];
        if (array_key_exists('time_val', $body)) $demo->time_val = $body['time_val'];
        if (array_key_exists('datetime_val', $body)) $demo->datetime_val = $body['datetime_val'];
        if (array_key_exists('text_val', $body)) $demo->text_val = $body['text_val'];
        if (array_key_exists('json_val', $body)) $demo->json_val = $body['json_val'];

        $demo->updated_id = $userId;
        $demo->save();

        return Result::success($this->formatDemo($demo), '修改示例成功');
    }

    /**
     * DELETE /example/demo/delete
     * 删除示例
     */
    public function delete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body ?? [];

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的示例', 400);
        }

        foreach ($ids as $id) {
            $demo = Demo::where('id', (int) $id)->find();
            if ($demo) {
                $demo->is_deleted = 1;
                $demo->save();
            }
        }

        return Result::success(true, '删除示例成功');
    }

    /**
     * PATCH /example/demo/available/setting
     * 批量修改状态
     */
    public function statusBatch(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body['ids'] ?? [];
        $status = (int) ($body['status'] ?? 0);

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要操作的示例', 400);
        }

        foreach ($ids as $id) {
            $demo = Demo::where('id', (int) $id)->where('is_deleted', 0)->find();
            if ($demo) {
                $demo->status = $status;
                $demo->save();
            }
        }

        return Result::success(true, '批量修改成功');
    }

    /**
     * POST /example/demo/export
     * 导出示例
     */
    public function export(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        return Result::success(true, '导出功能暂未实现');
    }

    /**
     * POST /example/demo/import
     * 导入示例
     */
    public function import(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        return Result::success('ok', '导入功能暂未实现');
    }

    /**
     * POST /example/demo/download/template
     * 获取导入模板
     */
    public function downloadTemplate(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        return Result::success(true, '模板下载暂未实现');
    }

    /**
     * 格式化 Demo 数据输出
     */
    private function formatDemo($demo): array
    {
        $data = [
            'id' => $demo->id,
            'uuid' => $demo->uuid ?? '',
            'name' => $demo->name,
            'status' => $demo->status,
            'description' => $demo->description,
            'int_val' => $demo->int_val,
            'bigint_val' => $demo->bigint_val,
            'float_val' => $demo->float_val,
            'bool_val' => $demo->bool_val,
            'date_val' => $demo->date_val,
            'time_val' => $demo->time_val,
            'datetime_val' => $demo->datetime_val,
            'text_val' => $demo->text_val,
            'json_val' => $demo->json_val,
            'created_time' => $demo->created_time ?? '',
            'updated_time' => $demo->updated_time ?? '',
            'created_by' => null,
            'updated_by' => null,
            'tenant_by' => null,
        ];

        // 关联用户
        if ($demo->created_id) {
            $user = User::find($demo->created_id);
            if ($user) {
                $data['created_by'] = ['id' => $user->id, 'name' => $user->name];
            }
        }
        if ($demo->updated_id) {
            $user = User::find($demo->updated_id);
            if ($user) {
                $data['updated_by'] = ['id' => $user->id, 'name' => $user->name];
            }
        }
        if ($demo->tenant_id) {
            $tenant = TenantModel::find($demo->tenant_id);
            if ($tenant) {
                $data['tenant_by'] = ['id' => $tenant->id, 'name' => $tenant->name];
            }
        }

        return $data;
    }

    private function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}