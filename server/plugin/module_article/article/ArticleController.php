<?php
declare(strict_types=1);

namespace plugin\module_article\article;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\Article;
use think\Response;

/**
 * 文章控制器
 * 路径: /api/v1/article/article/*
 */
class ArticleController extends BaseController
{
    /**
     * GET /article/article/list
     * 文章列表（分页 + 搜索）
     */
    public function list(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $title = $this->request->get('title');
        $categoryId = $this->request->get('category_id');
        $status = $this->request->get('status');
        $tenantId = $auth['tenant_id'] ?? 0;

        $query = Article::where('is_deleted', 0)
            ->where('tenant_id', $tenantId);

        if ($title) {
            $query->whereLike('title', '%' . $title . '%');
        }
        if ($categoryId) {
            $query->where('category_id', (int) $categoryId);
        }
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }

        $list = $query->order('sort', 'asc')
            ->order('id', 'desc')
            ->paginate([
                'page' => $pageNo,
                'list_rows' => $pageSize,
            ]);

        $items = [];
        foreach ($list->items() as $item) {
            $data = $item->toArray();
            $data['status_text'] = Article::$statusText[$item->status] ?? '未知';
            // 关联分类名称
            $data['category_name'] = '';
            if ($item->category_id && $item->category) {
                $data['category_name'] = $item->category->name ?? '';
            }
            $items[] = $data;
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
     * GET /article/article/detail/:id
     */
    public function detail($id): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $article = Article::where('id', (int) $id)
            ->where('is_deleted', 0)
            ->find();
        if (!$article) {
            return Result::error('文章不存在', 404);
        }

        $data = $article->toArray();
        $data['status_text'] = Article::$statusText[$article->status] ?? '未知';
        $data['category_name'] = '';
        if ($article->category_id && $article->category) {
            $data['category_name'] = $article->category->name ?? '';
        }

        return Result::success($data, '');
    }

    /**
     * POST /article/article/create
     */
    public function create(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;
        $body = json_decode($this->request->getContent(), true) ?: [];

        $title = trim($body['title'] ?? '');
        if (!$title) {
            return Result::error('请输入文章标题', 400);
        }

        $article = new Article();
        $article->title = $title;
        $article->category_id = (int) ($body['category_id'] ?? 0);
        $article->cover_image = $body['cover_image'] ?? null;
        $article->summary = $body['summary'] ?? null;
        $article->content = $body['content'] ?? null;
        $article->source = $body['source'] ?? null;
        $article->source_url = $body['source_url'] ?? null;
        $article->sort = (int) ($body['sort'] ?? 0);
        $article->status = (int) ($body['status'] ?? 0);
        $article->publish_time = $body['publish_time'] ?? null;
        $article->tenant_id = $tenantId;
        $article->uuid = $this->generateUuid();
        $article->created_id = $userId;
        $article->updated_id = $userId;
        $article->is_deleted = 0;
        $article->save();

        return Result::success($article->toArray(), '新增文章成功');
    }

    /**
     * PUT /article/article/update/:id
     */
    public function update($id): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;

        $article = Article::where('id', (int) $id)
            ->where('is_deleted', 0)
            ->where('tenant_id', $tenantId)
            ->find();
        if (!$article) {
            return Result::error('文章不存在', 404);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        if (isset($body['title'])) $article->title = trim($body['title']);
        if (isset($body['category_id'])) $article->category_id = (int) $body['category_id'];
        if (array_key_exists('cover_image', $body)) $article->cover_image = $body['cover_image'];
        if (array_key_exists('summary', $body)) $article->summary = $body['summary'];
        if (array_key_exists('content', $body)) $article->content = $body['content'];
        if (array_key_exists('source', $body)) $article->source = $body['source'];
        if (array_key_exists('source_url', $body)) $article->source_url = $body['source_url'];
        if (isset($body['sort'])) $article->sort = (int) $body['sort'];
        if (isset($body['status'])) $article->status = (int) $body['status'];
        if (array_key_exists('publish_time', $body)) $article->publish_time = $body['publish_time'];

        $article->updated_id = $userId;
        $article->save();

        return Result::success($article->toArray(), '修改文章成功');
    }

    /**
     * DELETE /article/article/delete
     */
    public function delete(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body ?? [];

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的文章', 400);
        }

        foreach ($ids as $id) {
            $article = Article::where('id', (int) $id)
                ->where('tenant_id', $tenantId)
                ->find();
            if ($article) {
                $article->is_deleted = 1;
                $article->save();
            }
        }

        return Result::success(true, '删除文章成功');
    }

    /**
     * PATCH /article/article/status/batch
     */
    public function statusBatch(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body['ids'] ?? [];
        $status = (int) ($body['status'] ?? 1);

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要操作的文章', 400);
        }

        foreach ($ids as $id) {
            $article = Article::where('id', (int) $id)
                ->where('is_deleted', 0)
                ->where('tenant_id', $tenantId)
                ->find();
            if ($article) {
                $article->status = $status;
                $article->save();
            }
        }

        return Result::success(true, '批量修改成功');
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
