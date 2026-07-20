<?php
declare(strict_types=1);

namespace app\controller\api\v1\system;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\Ticket;
use app\model\User;
use app\model\Tenant as TenantModel;
use think\Request;

/**
 * 工单管理控制器
 * 路径: /api/v1/system/ticket/*
 */
class TicketController extends BaseController
{
    /**
     * GET /system/ticket/list
     * 工单列表
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $title = $this->request->get('title');
        $ticketType = $this->request->get('ticket_type');
        $status = $this->request->get('status');
        $assignedId = $this->request->get('assigned_id');
        $createdId = $this->request->get('created_id');
        $tenantId = $this->request->get('tenant_id');

        $query = Ticket::where('is_deleted', 0);

        if ($title) {
            $query->whereLike('title', '%' . $title . '%');
        }
        if ($ticketType) {
            $query->where('ticket_type', $ticketType);
        }
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }
        if ($assignedId) {
            $query->where('assigned_id', (int) $assignedId);
        }
        if ($createdId) {
            $query->where('created_id', (int) $createdId);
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
            $items[] = $this->formatTicket($item, true);
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * GET /system/ticket/detail/:id
     * 工单详情
     */
    public function detail($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $ticket = Ticket::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$ticket) {
            return Result::error('工单不存在', 404);
        }

        return Result::success($this->formatTicket($ticket, true), '');
    }

    /**
     * POST /system/ticket/create
     * 创建工单
     */
    public function create(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;

        $body = json_decode($this->request->getContent(), true) ?: [];

        // 验证必填字段
        $title = trim($body['title'] ?? '');
        $ticketType = $body['ticket_type'] ?? 'suggestion';

        if (!$title) {
            return Result::error('请输入工单标题', 400);
        }

        $ticket = new Ticket();
        $ticket->title = $title;
        $ticket->ticket_type = $ticketType;
        $ticket->ticket_content = $body['ticket_content'] ?? '';
        $ticket->summary = $this->extractSummary($body['ticket_content'] ?? '');
        $ticket->images = $body['images'] ?? '';
        $ticket->status = 0;
        $ticket->description = trim($body['description'] ?? '');
        $ticket->assigned_id = (int) ($body['assigned_id'] ?? 0) ?: null;
        $ticket->created_id = $userId;
        $ticket->updated_id = $userId;
        $ticket->tenant_id = $tenantId;
        $ticket->is_deleted = 0;
        $ticket->uuid = $this->generateUuid();
        $ticket->save();

        return Result::success($this->formatTicket($ticket), '工单创建成功');
    }

    /**
     * PUT /system/ticket/update/:id
     * 更新工单（处理工单）
     */
    public function update($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;

        $ticket = Ticket::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$ticket) {
            return Result::error('工单不存在', 404);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        // 更新字段
        if (isset($body['title'])) {
            $ticket->title = trim($body['title']);
        }
        if (isset($body['ticket_type'])) {
            $ticket->ticket_type = $body['ticket_type'];
        }
        if (isset($body['ticket_content'])) {
            $ticket->ticket_content = $body['ticket_content'];
            $ticket->summary = $this->extractSummary($body['ticket_content']);
        }
        if (isset($body['status'])) {
            $ticket->status = (int) $body['status'];
        }
        if (isset($body['reply'])) {
            $ticket->reply = $body['reply'];
        }
        if (isset($body['assigned_id'])) {
            $ticket->assigned_id = (int) $body['assigned_id'] ?: null;
        }
        if (isset($body['description'])) {
            $ticket->description = trim($body['description']);
        }

        $ticket->updated_id = $userId;
        $ticket->save();

        return Result::success($this->formatTicket($ticket), '工单更新成功');
    }

    /**
     * DELETE /system/ticket/delete
     * 删除工单
     */
    public function delete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body ?? [];

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的工单', 400);
        }

        foreach ($ids as $id) {
            $ticket = Ticket::where('id', (int) $id)->find();
            if ($ticket) {
                $ticket->is_deleted = 1;
                $ticket->save();
            }
        }

        return Result::success(true, '工单删除成功');
    }

    /**
     * GET /system/ticket/export
     * 导出工单
     */
    public function export(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        // TODO: 实现导出功能
        return Result::success(true, '导出功能暂未实现');
    }

    /**
     * PUT /system/ticket/batch
     * 批量更新状态
     */
    public function batch(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body['ids'] ?? [];
        $status = (int) ($body['status'] ?? 0);

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要操作的工单', 400);
        }

        foreach ($ids as $id) {
            $ticket = Ticket::where('id', (int) $id)->where('is_deleted', 0)->find();
            if ($ticket) {
                $ticket->status = $status;
                $ticket->save();
            }
        }

        return Result::success(true, '批量更新成功');
    }

    /**
     * 格式化工单数据输出
     */
    private function formatTicket($ticket, bool $withRelations = false): array
    {
        $data = [
            'id' => $ticket->id,
            'uuid' => $ticket->uuid,
            'title' => $ticket->title,
            'ticket_type' => $ticket->ticket_type,
            'ticket_content' => $ticket->ticket_content,
            'summary' => $ticket->summary,
            'images' => $ticket->images,
            'reply' => $ticket->reply,
            'assigned_id' => $ticket->assigned_id,
            'status' => $ticket->status,
            'description' => $ticket->description,
            'created_time' => $ticket->created_time,
            'updated_time' => $ticket->updated_time,
        ];

        if ($withRelations) {
            // 创建人
            $createdBy = null;
            if ($ticket->created_id) {
                $user = User::find($ticket->created_id);
                if ($user) {
                    $createdBy = ['id' => $user->id, 'name' => $user->name];
                }
            }
            $data['created_by'] = $createdBy;

            // 更新人
            $updatedBy = null;
            if ($ticket->updated_id) {
                $user = User::find($ticket->updated_id);
                if ($user) {
                    $updatedBy = ['id' => $user->id, 'name' => $user->name];
                }
            }
            $data['updated_by'] = $updatedBy;

            // 处理人
            $assignedBy = null;
            if ($ticket->assigned_id) {
                $user = User::find($ticket->assigned_id);
                if ($user) {
                    $assignedBy = ['id' => $user->id, 'name' => $user->name];
                }
            }
            $data['assigned_by'] = $assignedBy;

            // 租户
            $tenantBy = null;
            if ($ticket->tenant_id) {
                $tenant = TenantModel::find($ticket->tenant_id);
                if ($tenant) {
                    $tenantBy = ['id' => $tenant->id, 'name' => $tenant->name];
                }
            }
            $data['tenant_by'] = $tenantBy;
        }

        return $data;
    }

    /**
     * 从富文本提取纯文本摘要
     */
    private function extractSummary(string $content): string
    {
        // 移除HTML标签
        $text = strip_tags($content);
        // 移除多余空白
        $text = preg_replace('/\s+/', ' ', $text);
        // 截取前200字符
        return mb_substr(trim($text), 0, 200);
    }

    /**
     * 生成UUID
     */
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

    /**
     * 获取认证信息
     */
    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}