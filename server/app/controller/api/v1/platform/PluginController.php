<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\Plugin;
use app\model\TenantPlugin;
use app\service\PluginDownloader;
use app\service\PluginService;
use think\Request;

/**
 * 插件市场控制器
 * 路径: /api/v1/platform/plugin/*
 */
class PluginController extends BaseController
{
    /**
     * GET /platform/plugin/list
     * 超管：插件列表
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 12);
        $name = $this->request->get('name');
        $category = $this->request->get('category');
        $status = $this->request->get('status');

        $query = Plugin::where('is_deleted', 0);

        if ($name) {
            $query->whereLike('name', '%' . $name . '%');
        }
        if ($category) {
            $query->where('category', $category);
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

        // 超管视角：根据 tenant_plugin 安装记录判断 installed 和 enabled
        $tenantId = (int) ($auth['tenant_id'] ?? 0);
        $installedMap = []; // [plugin_id => enabled]
        if ($tenantId) {
            $installedMap = TenantPlugin::where('tenant_id', $tenantId)
                ->column('enabled', 'plugin_id');
        }

        $items = [];
        foreach ($list->items() as $item) {
            $data = $this->formatPlugin($item);
            $isInstalled = isset($installedMap[$item->id]);
            $data['installed'] = $isInstalled;
            $data['enabled'] = $isInstalled ? (int) $installedMap[$item->id] : 0;
            $items[] = $data;
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * GET /platform/plugin/detail/:id
     * 超管：插件详情
     */
    public function detail($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $plugin = Plugin::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$plugin) {
            return Result::error('插件不存在', 404);
        }

        return Result::success($this->formatPlugin($plugin), '');
    }

    /**
     * POST /platform/plugin/create
     * 超管：创建插件
     */
    public function create(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];

        // 验证必填字段
        $name = trim($body['name'] ?? '');
        $code = trim($body['code'] ?? '');
        $category = $body['category'] ?? 'tool';

        if (!$name) {
            return Result::error('请输入插件名称', 400);
        }
        if (!$code) {
            return Result::error('请输入插件编码', 400);
        }

        // 检查唯一性
        if (Plugin::where('name', $name)->where('is_deleted', 0)->find()) {
            return Result::error('插件名称已存在', 400);
        }
        if (Plugin::where('code', $code)->where('is_deleted', 0)->find()) {
            return Result::error('插件编码已存在', 400);
        }

        $plugin = new Plugin();
        $plugin->name = $name;
        $plugin->code = $code;
        $plugin->category = $category;
        $plugin->version = $body['version'] ?? '1.0.0';
        $plugin->author = trim($body['author'] ?? '');
        $plugin->icon = trim($body['icon'] ?? '');
        $plugin->price = (int) ($body['price'] ?? 0);
        $plugin->menu_path = trim($body['menu_path'] ?? '');
        $plugin->permission_prefix = trim($body['permission_prefix'] ?? '');
        $plugin->dependencies = $body['dependencies'] ?? '';
        $plugin->sort = (int) ($body['sort'] ?? 0);
        $plugin->status = (int) ($body['status'] ?? 0);
        $plugin->description = trim($body['description'] ?? '');
        $plugin->is_deleted = 0;
        $plugin->uuid = $this->generateUuid();
        $plugin->save();

        return Result::success($this->formatPlugin($plugin), '插件创建成功');
    }

    /**
     * PUT /platform/plugin/update/:id
     * 超管：更新插件
     */
    public function update($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $plugin = Plugin::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$plugin) {
            return Result::error('插件不存在', 404);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        $name = trim($body['name'] ?? '');
        $code = trim($body['code'] ?? '');

        if ($name && $name !== $plugin->name) {
            if (Plugin::where('name', $name)->where('is_deleted', 0)->where('id', '<>', $id)->find()) {
                return Result::error('插件名称已存在', 400);
            }
            $plugin->name = $name;
        }
        if ($code && $code !== $plugin->code) {
            if (Plugin::where('code', $code)->where('is_deleted', 0)->where('id', '<>', $id)->find()) {
                return Result::error('插件编码已存在', 400);
            }
            $plugin->code = $code;
        }

        $plugin->category = $body['category'] ?? $plugin->category;
        $plugin->version = $body['version'] ?? $plugin->version;
        $plugin->author = trim($body['author'] ?? $plugin->author);
        $plugin->icon = trim($body['icon'] ?? $plugin->icon);
        $plugin->price = (int) ($body['price'] ?? $plugin->price);
        $plugin->menu_path = trim($body['menu_path'] ?? $plugin->menu_path);
        $plugin->permission_prefix = trim($body['permission_prefix'] ?? $plugin->permission_prefix);
        $plugin->dependencies = $body['dependencies'] ?? $plugin->dependencies;
        $plugin->sort = (int) ($body['sort'] ?? $plugin->sort);
        $plugin->status = (int) ($body['status'] ?? $plugin->status);
        $plugin->description = trim($body['description'] ?? $plugin->description);
        $plugin->save();

        return Result::success($this->formatPlugin($plugin), '插件更新成功');
    }

    /**
     * DELETE /platform/plugin/delete
     * 超管：删除插件（软删除记录 + 删除前后端代码文件）
     */
    public function delete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $ids = $body ?? [];

        if (!is_array($ids) || empty($ids)) {
            return Result::error('请选择要删除的插件', 400);
        }

        $downloader = app()->make(PluginDownloader::class);

        foreach ($ids as $id) {
            $plugin = Plugin::where('id', (int) $id)->find();
            if ($plugin) {
                // 删除前后端代码文件
                if ($plugin->code) {
                    try {
                        $downloader->uninstallFiles($plugin->code);
                    } catch (\Throwable $e) {
                        // 文件删除失败不阻断流程，记录日志继续
                    }
                }

                // 软删除数据库记录
                $plugin->is_deleted = 1;
                $plugin->save();
            }
        }

        return Result::success(true, '插件删除成功');
    }

    /**
     * GET /platform/plugin/marketplace
     * 租户：插件市场
     */
    public function marketplace(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 12);
        $category = $this->request->get('category');

        $query = Plugin::where('is_deleted', 0)->where('status', 0);

        if ($category) {
            $query->where('category', $category);
        }

        $list = $query->order('sort', 'asc')
            ->order('id', 'desc')
            ->paginate([
                'page' => $pageNo,
                'list_rows' => $pageSize,
            ]);

        // 检查租户是否已安装
        $installedIds = [];
        if ($tenantId) {
            $installedIds = TenantPlugin::where('tenant_id', $tenantId)
                ->column('plugin_id');
        }

        $items = [];
        foreach ($list->items() as $item) {
            $data = $this->formatPlugin($item);
            $data['installed'] = in_array($item->id, $installedIds);
            $items[] = $data;
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * POST /platform/plugin/install
     * 租户：安装插件
     */
    public function install(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];
        $pluginId = (int) ($body['plugin_id'] ?? 0);

        if (!$pluginId) {
            return Result::error('请选择要安装的插件', 400);
        }

        try {
            $service = app()->make(PluginService::class);
            $service->install($pluginId, $tenantId);
            return Result::success(true, '插件安装成功');
        } catch (\RuntimeException $e) {
            return Result::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            return Result::error('安装失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /platform/plugin/uninstall
     * 租户：卸载插件
     */
    public function uninstall(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];
        $pluginId = (int) ($body['plugin_id'] ?? 0);

        if (!$pluginId) {
            return Result::error('请选择要卸载的插件', 400);
        }

        try {
            $service = app()->make(PluginService::class);
            $service->uninstall($pluginId, $tenantId);
            return Result::success(true, '插件卸载成功');
        } catch (\RuntimeException $e) {
            return Result::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            return Result::error('卸载失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /platform/plugin/toggle
     * 租户：启用/禁用插件
     */
    public function toggle(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];
        $pluginId = (int) ($body['plugin_id'] ?? 0);

        if (!$pluginId) {
            return Result::error('请选择要操作的插件', 400);
        }

        try {
            $service = app()->make(PluginService::class);
            $service->toggle($pluginId, $tenantId);
            return Result::success(true, '操作成功');
        } catch (\RuntimeException $e) {
            return Result::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            return Result::error('操作失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /platform/plugin/my
     * 租户：我的插件
     */
    public function my(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $tenantPlugins = TenantPlugin::where('tenant_id', $tenantId)
            ->with(['plugin'])
            ->select();

        $items = [];
        foreach ($tenantPlugins as $tp) {
            if ($tp->plugin) {
                $data = $this->formatPlugin($tp->plugin);
                $data['enabled'] = $tp->enabled;
                $data['installed'] = true;
                $items[] = $data;
            }
        }

        return Result::success($items, '');
    }

    /**
     * POST /platform/plugin/reload
     * 超管：重新扫描插件目录
     */
    public function reload(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        try {
            $service = app()->make(PluginService::class);
            $plugins = $service->reloadAll();
            $count = count($plugins);
            return Result::success(
                ['count' => $count, 'plugins' => array_keys($plugins)],
                "插件重载完成，共发现 {$count} 个插件"
            );
        } catch (\Throwable $e) {
            return Result::error('重载失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /platform/plugin/download
     * 超管：从远端 URL 下载并安装插件
     */
    public function download(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $url  = trim($body['url'] ?? '');
        $hash = trim($body['sha256'] ?? '');
        $rebuildFrontend = (bool) ($body['rebuild'] ?? true);

        if (!$url) {
            return Result::error('请输入插件包下载地址', 400);
        }

        try {
            $downloader = app()->make(PluginDownloader::class);
            $pluginCode = $downloader->downloadAndInstall($url, $hash);

            $result = ['plugin_code' => $pluginCode, 'backend_ready' => true];

            // 触发前端重新构建
            if ($rebuildFrontend) {
                $buildResult = $downloader->triggerFrontendRebuild();
                $result['frontend'] = $buildResult;
            }

            return Result::success($result, "插件 {$pluginCode} 安装成功"
                . ($rebuildFrontend ? '，前端正在重新构建...' : ''));
        } catch (\RuntimeException $e) {
            return Result::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            return Result::error('下载失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /platform/plugin/upload
     * 超管：上传 ZIP 插件包并解压安装代码
     *
     * 接收 multipart/form-data 上传的 file 字段（.zip 文件），
     * 解压安装后端+前端代码到对应目录，返回插件 code。
     * 安装后需再调用 /platform/plugin/install 写入数据库记录。
     */
    public function upload(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $file = $this->request->file('file');
        if (!$file) {
            return Result::error('请上传插件 ZIP 包', 400);
        }

        $originalName = $file->getOriginalName();
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension !== 'zip') {
            return Result::error('只支持 .zip 格式的插件包', 400);
        }

        // 限制文件大小（50MB）
        if ($file->getSize() > 50 * 1024 * 1024) {
            return Result::error('插件包不能超过 50MB', 400);
        }

        // 移动到临时目录
        $tmpDir = runtime_path('plugin_upload');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0755, true);
        }
        $tmpFile = $tmpDir . '/upload_' . time() . '_' . uniqid() . '.zip';
        // $file 是 \think\file\UploadedFile（继承 SplFileInfo），直接拷贝临时文件
        copy($file->getPathname(), $tmpFile);

        try {
            $downloader = app()->make(PluginDownloader::class);
            $pluginCode = $downloader->installFromLocalZip($tmpFile);

            // 清理上传的临时文件
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }

            // 读取 plugin.json 写入数据库（存在则更新，不存在则创建）
            $configFile = root_path('plugin') . "module_{$pluginCode}/plugin.json";
            $config = file_exists($configFile) ? json_decode(file_get_contents($configFile), true) : [];

            // 查找已有记录（含已软删除的，避免唯一索引冲突）
            $existing = Plugin::where('code', $pluginCode)->find();
            if ($existing) {
                // 更新已有记录（包括恢复软删除的）
                $existing->name = $config['title'] ?? $config['name'] ?? $existing->name;
                $existing->version = $config['version'] ?? $existing->version;
                $existing->description = $config['description'] ?? $existing->description;
                $existing->status = 0;
                $existing->is_deleted = 0; // 恢复
                $existing->save();
                $pluginId = $existing->id;
            } else {
                // 创建新记录
                $plugin = new Plugin();
                $plugin->name = $config['title'] ?? $pluginCode;
                $plugin->code = $pluginCode;
                $plugin->category = $config['category'] ?? 'tool';
                $plugin->version = $config['version'] ?? '1.0.0';
                $plugin->author = $config['author'] ?? '';
                $plugin->icon = $config['icon'] ?? '';
                $plugin->price = 0;
                $plugin->permission_prefix = 'module_' . $pluginCode;
                $plugin->description = $config['description'] ?? '';
                $plugin->sort = (int) ($config['sort'] ?? 0);
                $plugin->status = 0;
                $plugin->is_deleted = 0;
                $plugin->uuid = $this->generateUuid();
                $plugin->save();
                $pluginId = $plugin->id;
            }

            return Result::success(
                ['plugin_code' => $pluginCode, 'plugin_id' => $pluginId, 'backend_ready' => true],
                "插件包 {$pluginCode} 上传成功，代码已部署"
            );
        } catch (\RuntimeException $e) {
            if (file_exists($tmpFile)) unlink($tmpFile);
            return Result::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            if (file_exists($tmpFile)) unlink($tmpFile);
            return Result::error('上传安装失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /platform/plugin/verify
     * 验证下载的插件包签名（安全预检）
     */
    public function verify(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $url  = trim($body['url'] ?? '');
        $hash = trim($body['sha256'] ?? '');

        if (!$url) {
            return Result::error('请输入插件包下载地址', 400);
        }

        try {
            $downloader = app()->make(PluginDownloader::class);
            $filePath = $downloader->downloadOnly($url);

            $verified = $hash ? $downloader->verifyPackage($filePath, $hash) : true;

            return Result::success([
                'verified' => $verified,
                'file_size' => filesize($filePath),
            ], $verified ? '签名校验通过' : '签名校验失败');
        } catch (\Throwable $e) {
            return Result::error('验证失败：' . $e->getMessage(), 500);
        }
    }

    /**
     * 格式化插件数据输出
     */
    private function formatPlugin($plugin): array
    {
        return [
            'id' => $plugin->id,
            'uuid' => $plugin->uuid,
            'name' => $plugin->name,
            'code' => $plugin->code,
            'category' => $plugin->category,
            'icon' => $plugin->icon,
            'version' => $plugin->version,
            'author' => $plugin->author,
            'price' => $plugin->price,
            'menu_path' => $plugin->menu_path,
            'permission_prefix' => $plugin->permission_prefix,
            'dependencies' => $plugin->dependencies,
            'sort' => $plugin->sort,
            'status' => $plugin->status,
            'description' => $plugin->description,
            'created_time' => $plugin->created_time,
            'updated_time' => $plugin->updated_time,
        ];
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