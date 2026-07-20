<?php
declare(strict_types=1);

namespace plugin\module_article\category;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\ArticleCategory;
use think\Response;

/**
 * 文章分类控制器
 * 路径: /api/v1/article/category/*
 */
class CategoryController extends BaseController
{
    /**
     * GET /article/category/list
     * 分类列表（分页 + 搜索）
     */
    public function list(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $name = $this->request->get('name');
        $status = $this->request->get('status');
        $tenantId = $auth['tenant_id'] ?? 0;

        $query = ArticleCategory::where('is_deleted', 0)
            ->where('tenant_id', $tenantId);

        if ($name) {
            $query->whereLike('name', '%' . $name . '%');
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
            $items[] = $item->toArray();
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
     * GET /article/category/options
     * 分类选项（下拉框用，返回所有启用的分类）
     */
    public function options(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        $list = ArticleCategory::where('is_deleted', 0)
            ->where('tenant_id', $tenantId)
            ->where('status', 1)
            ->order('sort', 'asc')
            ->field('id, name')
            ->select();

        return Result::success($list->toArray(), '');
    }

    /**
     * GET /article/category/detail/:id
     */
    public function detail($id): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $category = ArticleCategory::where('id', (int) $id)
            ->where('is_deleted', 0)
            ->find();
        if (!$category) {
            return Result::error('分类不存在', 404);
        }

        return Result::success($category->toArray(), '');
    }

    /**
     * POST /article/category/create
     */
    public function create(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;
        $body = json_decode($this->request->getContent(), true) ?: [];

        $name = trim($body['name'] ?? '');
        if (!$name) {
            return Result::error('请输入分类名称', 400);
        }

        // 检查同租户下名称是否重复
        $exists = ArticleCategory::where('is_deleted', 0)
            ->where('tenant_id', $tenantId)
            ->where('name', $name)
            ->find();
        if ($exists) {
            return Result::error('该分类名称已存在', 400);
        }

        $category = new ArticleCategory();
        $category->name = $name;
        $category->code = $body['code'] ?? '';
        $category->sort = (int) ($body['sort'] ?? 0);
        $category->status = (int) ($body['status'] ?? 1);
        $category->description = $body['description'] ?? null;
        $category->tenant_id = $tenantId;
        $category->created_id = $userId;
        $category->updated_id = $userId;
        $category->is_deleted = 0;
        $category->save();

        return Result::success($category->toArray(), '新增分类成功');
    }

    /**
     * PUT /article/category/update/:id
     */
    public function update($id): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $userId = $auth['sub'] ?? 0;
        $tenantId = $auth['tenant_id'] ?? 0;

        $category = ArticleCategory::where('id', (int) $id)
            ->where('is_deleted', 0)
            ->where('tenant_id', $tenantId)
            ->find();
        if (!$category) {
            return Result::error('分类不存在', 404);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        if (isset($body['name'])) {
            $name = trim($body['name']);
            // 检查同租户下名称是否重复（排除自身）
            $exists = ArticleCategory::where('is_deleted', 0)
                ->where('tenant_id', $tenantId)
                ->where('name', $name)
                ->where('id', '<>', (int) $id)
                ->find();
            if ($exists) {
                return Result::error('该分类名称已存在', 400);
            }
            $category->name = $name;
        }
        if (isset($body['code'])) $category->code = $body['code'];
        if (isset($body['sort'])) $category->sort = (int) $body['sort'];
        if (isset($body['status'])) $category->status = (int) $body['status'];
        if (array_key_exists('description', $body)) $category->description = $body['description'];

        $category->updated_id = $userId;
        $category->save();

        return Result::success($category->toArray(), '修改分类成功');
    }

    /**
     * DELETE /article/category/delete
     */
    public function delete(): Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body ?? [];

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的分类', 400);
        }

        foreach ($ids as $id) {
            // 检查该分类下是否有文章
            $hasArticle = \app\model\Article::where('category_id', (int) $id)
                ->where('is_deleted', 0)
                ->count();
            if ($hasArticle > 0) {
                return Result::error('该分类下存在文章，请先删除文章', 400);
            }

            $category = ArticleCategory::where('id', (int) $id)
                ->where('tenant_id', $tenantId)
                ->find();
            if ($category) {
                $category->is_deleted = 1;
                $category->save();
            }
        }

        return Result::success(true, '删除分类成功');
    }

    /**
     * PATCH /article/category/status/batch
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
            return Result::error('请选择要操作的分类', 400);
        }

        foreach ($ids as $id) {
            $category = ArticleCategory::where('id', (int) $id)
                ->where('is_deleted', 0)
                ->where('tenant_id', $tenantId)
                ->find();
            if ($category) {
                $category->status = $status;
                $category->save();
            }
        }

        return Result::success(true, '批量修改成功');
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
