<?php
declare(strict_types=1);

namespace plugin\module_ai\chat;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\AiChatSession;
use app\model\AiChatMessage;

/**
 * AI 智能助手控制器
 * 路径: /api/v1/ai/chat/*
 */
class ChatController extends BaseController
{
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $title = $this->request->get('title');

        $query = AiChatSession::where('is_deleted', 0);
        if ($title) $query->whereLike('title', '%' . $title . '%');

        $list = $query->order('id', 'desc')
            ->paginate(['page' => $pageNo, 'list_rows' => $pageSize]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = [
                'id' => (string) $item->id,
                'title' => $item->title,
                'created_time' => $item->created_time,
                'updated_time' => $item->updated_time,
                'message_count' => AiChatMessage::where('session_id', $item->id)->count(),
                'messages' => [],
            ];
        }

        return Result::success([
            'items' => $items, 'total' => $list->total(),
            'page_no' => $pageNo, 'page_size' => $pageSize,
        ], '');
    }

    public function detail($sessionId): \think\Response
    {
        $session = AiChatSession::find((int) $sessionId);
        if (!$session) return Result::error('会话不存在', 404);

        $messages = AiChatMessage::where('session_id', $session->id)
            ->order('id', 'asc')->select();
        $msgItems = [];
        foreach ($messages as $m) {
            $msgItems[] = [
                'id' => (string) $m->id, 'role' => $m->role,
                'content' => $m->content, 'created_at' => strtotime($m->created_time ?? ''),
            ];
        }

        return Result::success([
            'id' => (string) $session->id,
            'title' => $session->title,
            'created_time' => $session->created_time,
            'updated_time' => $session->updated_time,
            'message_count' => count($msgItems),
            'messages' => $msgItems,
        ], '');
    }

    public function create(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $auth = $this->getAuth();

        $session = new AiChatSession();
        $session->title = $body['title'] ?? '新对话';
        $session->uuid = $this->genUuid();
        $session->user_id = $auth['sub'] ?? 0;
        $session->tenant_id = $auth['tenant_id'] ?? 1;
        $session->is_deleted = 0;
        $session->save();

        return Result::success(['id' => (string) $session->id, 'title' => $session->title], '创建成功');
    }

    public function update($sessionId): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $session = AiChatSession::find((int) $sessionId);
        if (!$session) return Result::error('不存在', 404);
        if (isset($body['title'])) $session->title = $body['title'];
        $session->save();
        return Result::success(null, '更新成功');
    }

    public function delete(): \think\Response
    {
        $ids = json_decode($this->request->getContent(), true) ?: [];
        foreach ($ids as $id) {
            $s = AiChatSession::find((int) $id);
            if ($s) { $s->is_deleted = 1; $s->save(); }
        }
        return Result::success(true, '删除成功');
    }

    public function aiChat(): \think\Response
    {
        $body = json_decode($this->request->getContent(), true) ?: [];
        $message = $body['message'] ?? '';
        $sessionId = $body['session_id'] ?? null;
        $auth = $this->getAuth();
        $userId = $auth['sub'] ?? 0;

        if (!$sessionId) {
            $session = new AiChatSession();
            $session->title = mb_substr($message, 0, 50);
            $session->uuid = $this->genUuid();
            $session->user_id = $userId;
            $session->tenant_id = $auth['tenant_id'] ?? 1;
            $session->is_deleted = 0;
            $session->save();
            $sessionId = (string) $session->id;
        }

        $msg = new AiChatMessage();
        $msg->session_id = (int) $sessionId;
        $msg->role = 'user';
        $msg->content = $message;
        $msg->save();

        $reply = 'AI 服务暂未配置，这是骨架响应。您的消息: ' . $message;

        $replyMsg = new AiChatMessage();
        $replyMsg->session_id = (int) $sessionId;
        $replyMsg->role = 'assistant';
        $replyMsg->content = $reply;
        $replyMsg->save();

        return Result::success([
            'response' => $reply,
            'session_id' => $sessionId,
            'function_calls' => null,
            'action' => null,
        ], '');
    }

    public function model(): \think\Response
    {
        return Result::success(['items' => [], 'active_id' => null], '');
    }

    public function modelCreate(): \think\Response
    {
        return Result::success([], '模型配置功能(骨架)');
    }

    public function modelUpdate($id): \think\Response
    {
        return Result::success([], '模型更新(骨架)');
    }

    public function modelDelete($id): \think\Response
    {
        return Result::success(null, '模型已删除(骨架)');
    }

    public function modelActivate($id): \think\Response
    {
        return Result::success(null, '已切换模型(骨架)');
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
