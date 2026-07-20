<?php
declare(strict_types=1);

namespace plugin\module_monitor\monitor;

use app\common\Result;
use app\common\UserRef;
use app\model\File as FileModel;
use app\model\User;
use think\facade\Db;
use think\facade\Filesystem;
use think\Response;

/**
 * 文件管理控制器
 * 路径：/api/v1/monitor/file/*
 */
class FileController
{
    private const STORAGE_ROOT = 'resource'; // runtime/storage/resource

    /**
     * GET /monitor/file/list?path=/&keyword=
     * 列出目录内容
     */
    public function list(): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();

        $path = (string)request()->param('path', '/');
        $keyword = (string)request()->param('keyword', '');
        $tenantId = $auth['tenant_id'] ?? 1;

        $query = FileModel::where('tenant_id', $tenantId)
            ->where('parent_path', $path)
            ->where('is_deleted', 0);

        if ($keyword !== '') {
            $query->whereLike('name', '%' . $keyword . '%');
        }

        $items = $query->order('is_dir DESC, name ASC')->select()->toArray();

        // 格式化文件大小
        foreach ($items as &$item) {
            $item['size_formatted'] = self::formatBytes($item['size']);
        }

        return Result::success([
            'current_path' => $path,
            'items' => $items,
            'total' => count($items),
        ]);
    }

    /**
     * POST /monitor/file/upload
     * 上传文件（multipart/form-data）
     * 参数: file (UploadedFile), path (当前目录)
     */
    public function upload(): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();

        $file = request()->file('file');
        if (!$file) {
            return Result::error('请选择文件');
        }

        $path = (string)request()->post('path', '/');
        $tenantId = $auth['tenant_id'] ?? 1;
        $userId = $auth['id'] ?? 0;

        try {
            // 保存到 storage/resource/{tenant_id}/
            $saveName = Filesystem::disk('public')
                ->putFile(self::STORAGE_ROOT . '/' . $tenantId, $file);

            $fullPath = rtrim($path, '/') . '/' . $file->getOriginalName();

            $fileModel = new FileModel();
            $fileModel->uuid = self::uuid();
            $fileModel->tenant_id = $tenantId;
            $fileModel->name = $file->getOriginalName();
            $fileModel->parent_path = $path;
            $fileModel->full_path = $fullPath;
            $fileModel->is_dir = 0;
            $fileModel->size = $file->getSize();
            $fileModel->mime_type = $file->getOriginalMime();
            $fileModel->extension = $file->extension();
            $fileModel->storage_path = $saveName;
            $fileModel->is_hidden = 0;
            $fileModel->is_deleted = 0;
            $fileModel->created_time = date('Y-m-d H:i:s');
            $fileModel->updated_time = date('Y-m-d H:i:s');
            $fileModel->created_id = $userId;
            $fileModel->updated_id = $userId;
            $fileModel->save();

            return Result::success(['id' => $fileModel->id], '上传成功');
        } catch (\Exception $e) {
            return Result::error('上传失败: ' . $e->getMessage());
        }
    }

    /**
     * POST /monitor/file/mkdir
     * 创建文件夹
     * 参数: name, path
     */
    public function mkdir(): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();

        $name = (string)request()->post('name', '');
        $path = (string)request()->post('path', '/');
        $tenantId = $auth['tenant_id'] ?? 1;
        $userId = $auth['id'] ?? 0;

        if ($name === '') {
            return Result::error('文件夹名称不能为空');
        }

        // 检查同名
        $exists = FileModel::where('tenant_id', $tenantId)
            ->where('parent_path', $path)
            ->where('name', $name)
            ->where('is_deleted', 0)
            ->count();

        if ($exists > 0) {
            return Result::error('文件夹已存在');
        }

        $fullPath = rtrim($path, '/') . '/' . $name;

        $dir = new FileModel();
        $dir->uuid = self::uuid();
        $dir->tenant_id = $tenantId;
        $dir->name = $name;
        $dir->parent_path = $path;
        $dir->full_path = $fullPath;
        $dir->is_dir = 1;
        $dir->size = 0;
        $dir->is_hidden = 0;
        $dir->is_deleted = 0;
        $dir->created_time = date('Y-m-d H:i:s');
        $dir->updated_time = date('Y-m-d H:i:s');
        $dir->created_id = $userId;
        $dir->updated_id = $userId;
        $dir->save();

        return Result::success(['id' => $dir->id], '创建成功');
    }

    /**
     * DELETE /monitor/file/delete
     * 批量删除（逻辑删除）
     * 参数: ids (数组)
     */
    public function delete(): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();

        $ids = request()->getInput();
        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的文件');
        }

        $tenantId = $auth['tenant_id'] ?? 1;
        $userId = $auth['id'] ?? 0;

        try {
            FileModel::where('tenant_id', $tenantId)
                ->whereIn('id', $ids)
                ->update([
                    'is_deleted' => 1,
                    'updated_time' => date('Y-m-d H:i:s'),
                    'updated_id' => $userId,
                ]);

            return Result::success(null, '删除成功');
        } catch (\Exception $e) {
            return Result::error('删除失败: ' . $e->getMessage());
        }
    }

    /**
     * GET /monitor/file/download/:id
     * 下载文件
     */
    public function download(int $id): Response
    {
        $auth = self::auth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 1;

        $file = FileModel::where('id', $id)
            ->where('tenant_id', $tenantId)
            ->where('is_dir', 0)
            ->where('is_deleted', 0)
            ->find();

        if (!$file) {
            return Result::error('文件不存在');
        }

        $diskPath = public_path('storage') . '/' . $file->storage_path;

        if (!file_exists($diskPath)) {
            return Result::error('文件已丢失');
        }

        return download($diskPath, $file->name);
    }

    // --- 私有辅助方法 ---

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? \app\common\JwtUtil::decode($token) : null;
    }

    private static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 2) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 2) . ' MB';
        return round($bytes / 1073741824, 2) . ' GB';
    }
}
