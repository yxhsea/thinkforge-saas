<?php
declare(strict_types=1);

namespace plugin\module_monitor\monitor;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use think\Request;

/**
 * 资源管理控制器 - 管理系统静态文件目录（仅管理 upload/resource 目录）
 * 路径: /api/v1/monitor/resource/*
 * 对齐 FastapiAdmin /monitor/resource/* 接口契约
 */
class ResourceController extends BaseController
{
    private const MAX_UPLOAD_SIZE = 100 * 1024 * 1024; // 100MB
    private const MAX_SEARCH_RESULTS = 1000;
    private const MAX_PATH_DEPTH = 20;

    /**
     * 获取资源根目录
     */
    private function getResourceRoot(): string
    {
        $root = root_path('public') . 'upload' . DIRECTORY_SEPARATOR . 'resource';
        if (!is_dir($root)) {
            mkdir($root, 0755, true);
        }
        return $root;
    }

    /**
     * GET /monitor/resource/list
     * 获取目录列表（支持分页）
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 20);
        $path = $this->request->get('path', '');
        $name = $this->request->get('name', '');

        $targetPath = $this->getSafePath($path);

        if (!is_dir($targetPath)) {
            return Result::error('目录不存在', 404);
        }

        $entries = @scandir($targetPath);
        if ($entries === false) {
            return Result::error('没有权限访问此目录', 403);
        }

        $items = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $fullPath = $targetPath . DIRECTORY_SEPARATOR . $entry;
            $item = $this->getFileInfo($fullPath);

            if ($item) {
                // 搜索过滤
                if ($name !== '' && stripos($item['name'], $name) === false) {
                    continue;
                }
                $items[] = $item;
            }
        }

        // 默认按名称排序
        usort($items, function ($a, $b) {
            // 目录优先
            if ($a['is_dir'] && !$b['is_dir']) return -1;
            if (!$a['is_dir'] && $b['is_dir']) return 1;
            return strcasecmp($a['name'], $b['name']);
        });

        $total = count($items);

        // 内存分页
        $offset = ($pageNo - 1) * $pageSize;
        $paginatedItems = array_slice($items, $offset, $pageSize);

        return Result::success([
            'items' => $paginatedItems,
            'total' => $total,
            'page_no' => $pageNo,
            'page_size' => $pageSize,
            'has_next' => $pageNo * $pageSize < $total,
        ], '');
    }

    /**
     * POST /monitor/resource/upload
     * 上传文件（multipart/form-data）
     */
    public function upload(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $file = $this->request->file('file');
        $targetPath = $this->request->post('target_path', '');

        if (!$file) {
            return Result::error('请选择要上传的文件', 400);
        }

        if ($file->getSize() > self::MAX_UPLOAD_SIZE) {
            return Result::error('文件大小超过限制(100MB)', 400);
        }

        $resourceRoot = $this->getResourceRoot();
        $targetDir = $targetPath ? $this->getSafePath($targetPath) : $resourceRoot;

        if (!is_dir($targetDir)) {
            return Result::error('目标目录不存在', 400);
        }

        $originalName = $file->getOriginalName();
        $safeName = $this->sanitizeFilename($originalName);

        try {
            $info = \think\facade\Filesystem::disk('public')
                ->putFileAs('resource' . ($targetPath ? '/' . $targetPath : ''), $file, $safeName);
        } catch (\Exception $e) {
            return Result::error('上传失败: ' . $e->getMessage(), 500);
        }

        $savePath = $resourceRoot . (($targetPath) ? DIRECTORY_SEPARATOR . $targetPath : '') . DIRECTORY_SEPARATOR . $safeName;
        $fileSize = file_exists($savePath) ? filesize($savePath) : 0;
        $baseUrl = $this->request->domain();
        $relativePath = ($targetPath ? $targetPath . '/' : '') . $safeName;
        $fileUrl = $baseUrl . '/upload/resource/' . $relativePath;

        return Result::success([
            'filename' => $safeName,
            'file_url' => $fileUrl,
            'file_size' => $fileSize,
            'upload_time' => date('Y-m-d H:i:s'),
        ], '上传文件成功');
    }

    /**
     * GET /monitor/resource/download
     * 下载文件（返回文件流）
     */
    public function download(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $path = $this->request->get('path', '');
        $safePath = $this->getSafePath($path);

        if (!file_exists($safePath) || !is_file($safePath)) {
            return Result::error('文件不存在', 404);
        }

        return download($safePath, basename($safePath));
    }

    /**
     * DELETE /monitor/resource/delete
     * 删除文件或目录
     */
    public function delete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        // FastapiAdmin 参数名是 paths
        $paths = $body;

        if (!is_array($paths) || empty($paths)) {
            return Result::error('请选择要删除的文件', 400);
        }

        foreach ($paths as $pathItem) {
            $safePath = $this->getSafePath($pathItem);

            if (!file_exists($safePath)) {
                continue;
            }

            try {
                if (is_file($safePath)) {
                    unlink($safePath);
                } elseif (is_dir($safePath)) {
                    $this->deleteDirectory($safePath);
                }
            } catch (\Exception $e) {
                return Result::error('删除失败: ' . $pathItem . ' - ' . $e->getMessage(), 500);
            }
        }

        return Result::success(null, '删除文件成功');
    }

    /**
     * POST /monitor/resource/move
     * 移动文件
     */
    public function move(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $sourcePath = $body['source_path'] ?? '';
        $targetPath = $body['target_path'] ?? '';
        $overwrite = (bool) ($body['overwrite'] ?? false);

        if (!$sourcePath || !$targetPath) {
            return Result::error('请提供源路径和目标路径', 400);
        }

        $sourceSafe = $this->getSafePath($sourcePath);
        $targetSafe = $this->getSafePath($targetPath);

        if (!file_exists($sourceSafe)) {
            return Result::error('源文件不存在: ' . $sourcePath, 404);
        }

        if (!is_dir($targetSafe)) {
            return Result::error('目标目录不存在: ' . $targetPath, 404);
        }

        $filename = basename($sourceSafe);
        $newPath = $targetSafe . DIRECTORY_SEPARATOR . $filename;

        if (file_exists($newPath) && !$overwrite) {
            return Result::error('目标位置已存在同名文件: ' . $filename, 400);
        }

        try {
            // 如果已存在且允许覆盖，先删除目标
            if (file_exists($newPath) && $overwrite) {
                if (is_dir($newPath)) {
                    $this->deleteDirectory($newPath);
                } else {
                    unlink($newPath);
                }
            }
            rename($sourceSafe, $newPath);
        } catch (\Exception $e) {
            return Result::error('移动文件失败: ' . $e->getMessage(), 500);
        }

        return Result::success(null, '移动文件成功');
    }

    /**
     * POST /monitor/resource/copy
     * 复制文件
     */
    public function copy(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $sourcePath = $body['source_path'] ?? '';
        $targetPath = $body['target_path'] ?? '';
        $overwrite = (bool) ($body['overwrite'] ?? false);

        if (!$sourcePath || !$targetPath) {
            return Result::error('请提供源路径和目标路径', 400);
        }

        $sourceSafe = $this->getSafePath($sourcePath);
        $targetSafe = $this->getSafePath($targetPath);

        if (!file_exists($sourceSafe)) {
            return Result::error('源文件不存在: ' . $sourcePath, 404);
        }

        if (!is_dir($targetSafe)) {
            return Result::error('目标目录不存在: ' . $targetPath, 404);
        }

        $filename = basename($sourceSafe);
        $newPath = $targetSafe . DIRECTORY_SEPARATOR . $filename;

        if (file_exists($newPath) && !$overwrite) {
            return Result::error('目标位置已存在同名文件: ' . $filename, 400);
        }

        try {
            if (file_exists($newPath) && $overwrite) {
                if (is_dir($newPath)) {
                    $this->deleteDirectory($newPath);
                } else {
                    unlink($newPath);
                }
            }

            if (is_file($sourceSafe)) {
                copy($sourceSafe, $newPath);
            } else {
                $this->copyDirectory($sourceSafe, $newPath);
            }
        } catch (\Exception $e) {
            return Result::error('复制文件失败: ' . $e->getMessage(), 500);
        }

        return Result::success(null, '复制文件成功');
    }

    /**
     * POST /monitor/resource/rename
     * 重命名文件
     */
    public function rename(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $oldPath = $body['old_path'] ?? '';
        $newName = $body['new_name'] ?? '';

        if (!$oldPath || !$newName) {
            return Result::error('请提供原路径和新名称', 400);
        }

        $safePath = $this->getSafePath($oldPath);

        if (!file_exists($safePath)) {
            return Result::error('文件不存在', 404);
        }

        $parentDir = dirname($safePath);
        $safeName = $this->sanitizeFilename($newName);
        $newPath = $parentDir . DIRECTORY_SEPARATOR . $safeName;

        if ($safePath === $newPath) {
            return Result::success(null, '重命名成功');
        }

        if (file_exists($newPath)) {
            return Result::error('目标文件名已存在: ' . $safeName, 400);
        }

        try {
            rename($safePath, $newPath);
        } catch (\Exception $e) {
            return Result::error('重命名失败: ' . $e->getMessage(), 500);
        }

        return Result::success(null, '重命名成功');
    }

    /**
     * POST /monitor/resource/create-dir
     * 创建目录
     */
    public function createDir(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $parentPath = $body['parent_path'] ?? '';
        $dirName = $body['dir_name'] ?? '';

        if (!$dirName || !trim($dirName)) {
            return Result::error('请输入目录名称', 400);
        }

        $resourceRoot = $this->getResourceRoot();
        $parentDir = ($parentPath !== '' && $parentPath !== '/') ? $this->getSafePath($parentPath) : $resourceRoot;

        if (!is_dir($parentDir)) {
            return Result::error('父目录不存在: ' . $parentPath, 404);
        }

        $safeName = $this->sanitizeFilename(trim($dirName));
        $newDir = $parentDir . DIRECTORY_SEPARATOR . $safeName;

        if (file_exists($newDir)) {
            return Result::error('目录已存在: ' . $dirName, 400);
        }

        try {
            mkdir($newDir, 0755, true);
        } catch (\Exception $e) {
            return Result::error('创建目录失败: ' . $e->getMessage(), 500);
        }

        return Result::success(null, '创建目录成功');
    }

    /**
     * POST /monitor/resource/export
     * 导出资源列表
     */
    public function export(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        // TODO: 实现 Excel 导出
        return Result::success(null, '导出功能暂未实现');
    }

    // ========================================================================
    //  私有辅助方法
    // ========================================================================

    /**
     * 获取安全的文件系统路径，防止路径遍历攻击
     */
    private function getSafePath(string $path): string
    {
        $resourceRoot = $this->getResourceRoot();
        $resourceRootReal = realpath($resourceRoot);

        if (empty($path)) {
            return $resourceRoot;
        }

        // 移除 URL 前缀 /upload/resource/
        $path = preg_replace('#^/?(upload/)?resource/?#', '', $path);
        $path = ltrim($path, '/');

        // 防止路径遍历攻击
        if (str_contains($path, '..') || str_contains($path, "\x00")) {
            return $resourceRoot;
        }

        $safePath = $resourceRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);

        // 解析真实路径
        $dir = dirname($safePath);
        if (is_dir($dir)) {
            $safePath = realpath($dir) . DIRECTORY_SEPARATOR . basename($safePath);
        }

        // 再次确认在资源根目录内
        $checkPath = realpath(dirname($safePath)) ?: $resourceRootReal;
        $checkPathReal = $checkPath;

        if ($resourceRootReal && !str_starts_with($checkPathReal, $resourceRootReal)) {
            return $resourceRoot;
        }

        return $safePath;
    }

    /**
     * 获取文件/目录信息
     */
    private function getFileInfo(string $fullPath): ?array
    {
        if (!file_exists($fullPath)) {
            return null;
        }

        $baseUrl = $this->request->domain();
        $resourceRoot = $this->getResourceRoot();
        $relativePath = str_replace('\\', '/', ltrim(str_replace(
            str_replace('\\', '/', $resourceRoot),
            '',
            str_replace('\\', '/', $fullPath)
        ), '/'));
        $fileUrl = $baseUrl . '/upload/resource/' . $relativePath;

        $stat = @stat($fullPath);
        if ($stat === false) {
            return null;
        }

        $isFile = is_file($fullPath);
        $isDir = is_dir($fullPath);
        $name = basename($fullPath);

        return [
            'name' => $name,
            'file_url' => $fileUrl,
            'relative_path' => $relativePath,
            'is_file' => $isFile,
            'is_dir' => $isDir,
            'size' => $isFile ? $stat['size'] : null,
            'created_time' => date('Y-m-d\TH:i:s', $stat['ctime']),
            'modified_time' => date('Y-m-d\TH:i:s', $stat['mtime']),
            'is_hidden' => str_starts_with($name, '.'),
        ];
    }

    /**
     * 清理文件名，移除危险字符
     */
    private function sanitizeFilename(string $filename): string
    {
        if (empty($filename)) {
            return 'file_' . date('YmdHis');
        }

        // 检测路径遍历
        $decoded = urldecode($filename);
        if (str_contains($decoded, '..') || str_contains($decoded, '/') || str_contains($decoded, '\\')) {
            return 'file_' . date('YmdHis');
        }

        $filename = basename($filename);
        // 移除 Windows 不允许的文件名字符
        $filename = preg_replace('/[<>:"|?*\x00-\x1f]/', '', $filename);
        $filename = preg_replace('/\.{2,}/', '.', $filename);
        $filename = trim($filename, '. ');

        if (empty($filename)) {
            $filename = 'file_' . date('YmdHis');
        }

        return $filename;
    }

    /**
     * 递归删除目录
     */
    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) return;

        $entries = @scandir($dir);
        if ($entries === false) return;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $fullPath = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($fullPath) && !is_link($fullPath)) {
                $this->deleteDirectory($fullPath);
            } else {
                unlink($fullPath);
            }
        }
        rmdir($dir);
    }

    /**
     * 递归复制目录
     */
    private function copyDirectory(string $src, string $dst): void
    {
        if (!is_dir($src)) return;

        mkdir($dst, 0755, true);
        $entries = @scandir($src);
        if ($entries === false) return;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $srcPath = $src . DIRECTORY_SEPARATOR . $entry;
            $dstPath = $dst . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($srcPath) && !is_link($srcPath)) {
                $this->copyDirectory($srcPath, $dstPath);
            } else {
                copy($srcPath, $dstPath);
            }
        }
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
