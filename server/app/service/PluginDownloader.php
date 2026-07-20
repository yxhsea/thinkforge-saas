<?php
declare(strict_types=1);

namespace app\service;

use app\model\Plugin;
use think\facade\Db;
use ZipArchive;

/**
 * 插件下载器
 *
 * 从远端 URL 下载插件包（.zip），校验签名，解压到对应目录。
 *
 * 插件包目录结构（.zip 内部）：
 *   ├── plugin.json          ← 元数据
 *   ├── backend/
 *   │   ├── route.php         ← API 路由
 *   │   ├── PluginHook.php    ← 安装/卸载钩子
 *   │   └── ...               ← 其他 PHP 文件（按插件自定义结构）
 *   └── frontend/
 *       ├── plugin.ts         ← 前端路由配置
 *       ├── views/            ← Vue 页面（子目录结构）
 *       │   ├── category/
 *       │   │   └── index.vue
 *       │   └── article/
 *       │       └── index.vue
 *       └── api/              ← API 请求层
 *           ├── category.ts
 *           └── article.ts
 */
class PluginDownloader
{
    /** 后端插件目录 */
    protected string $pluginPath;
    /** 前端项目根 */
    protected string $frontendPath;
    /** 临时下载目录 */
    protected string $tmpPath;

    public function __construct()
    {
        $this->pluginPath   = root_path('plugin');
        $this->frontendPath = root_path('../web/src');
        $this->tmpPath      = runtime_path('plugin_download');
        $this->ensureDir($this->tmpPath);
    }

    /**
     * 从远端下载并安装插件（完整流程）
     *
     * @param string $url         插件包 .zip 下载地址
     * @param string $expectedHash 期望的 SHA256（可选，为空则跳过校验）
     * @return string 插件 code
     */
    public function downloadAndInstall(string $url, string $expectedHash = ''): string
    {
        // 1. 下载 .zip
        $zipFile = $this->download($url);

        // 2. 校验 SHA256（可选）
        if ($expectedHash) {
            $this->verifyHash($zipFile, $expectedHash);
        }

        // 3. 解压
        $extractDir = $this->extract($zipFile);

        // 4. 读取 plugin.json 获取插件 code
        $config = $this->readPluginConfig($extractDir);

        // 5. 安装后端文件
        $this->installBackend($extractDir, $config['name']);

        // 6. 安装前端文件
        $this->installFrontend($extractDir, $config['name']);

        // 7. 重新生成 autoload
        $this->dumpAutoload();

        // 8. 清理临时文件
        $this->cleanup([$zipFile, $extractDir]);

        return $config['name'];
    }

    /**
     * 仅下载远端插件包（不解压安装，用于预下载或版本检查）
     */
    public function downloadOnly(string $url): string
    {
        return $this->download($url);
    }

    /**
     * 从本地 ZIP 文件安装插件（用于上传安装）
     *
     * @param string $zipFile 本地 zip 文件路径
     * @return string 插件 code
     */
    public function installFromLocalZip(string $zipFile): string
    {
        // 1. 校验是否为有效的 ZIP
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException('无效的 ZIP 文件');
        }
        $zip->close();

        // 2. 解压
        $extractDir = $this->extract($zipFile);

        // 3. 读取 plugin.json 获取插件 code
        $config = $this->readPluginConfig($extractDir);

        // 4. 安装后端文件
        $this->installBackend($extractDir, $config['name']);

        // 5. 安装前端文件
        $this->installFrontend($extractDir, $config['name']);

        // 6. 重新生成 autoload
        $this->dumpAutoload();

        // 7. 清理临时文件（不删除原始上传的 zip）
        $this->cleanup([$extractDir]);

        return $config['name'];
    }

    /**
     * 验证已下载的插件包签名
     */
    public function verifyPackage(string $filePath, string $expectedHash): bool
    {
        $actual = hash_file('sha256', $filePath);
        return hash_equals($expectedHash, $actual);
    }

    // ────────────────────────────────────────────
    // Private methods
    // ────────────────────────────────────────────

    /**
     * 下载文件
     */
    private function download(string $url): string
    {
        $filename = 'plugin_' . md5($url) . '_' . time() . '.zip';
        $dest = $this->tmpPath . '/' . $filename;

        $content = file_get_contents($url, false, stream_context_create([
            'http' => [
                'timeout' => 300,
                'user_agent' => 'ThinkForge-PluginDownloader/1.0',
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]));

        if ($content === false) {
            throw new \RuntimeException("下载失败: {$url}");
        }

        file_put_contents($dest, $content);

        // 快速校验是否为有效的 ZIP
        $zip = new ZipArchive();
        if ($zip->open($dest) !== true) {
            unlink($dest);
            throw new \RuntimeException('下载的文件不是有效的 ZIP 包');
        }
        $zip->close();

        return $dest;
    }

    /**
     * 校验文件 SHA256
     */
    private function verifyHash(string $filePath, string $expectedHash): void
    {
        $actual = hash_file('sha256', $filePath);
        if (!hash_equals($expectedHash, $actual)) {
            unlink($filePath);
            throw new \RuntimeException("签名校验失败，期望: {$expectedHash}");
        }
    }

    /**
     * 解压
     */
    private function extract(string $zipFile): string
    {
        $extractDir = $this->tmpPath . '/extract_' . basename($zipFile, '.zip');

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            throw new \RuntimeException('无法打开 ZIP 包');
        }

        $this->ensureDir($extractDir);
        $zip->extractTo($extractDir);
        $zip->close();

        return $extractDir;
    }

    /**
     * 读取插件的 plugin.json
     */
    private function readPluginConfig(string $extractDir): array
    {
        $configFile = $extractDir . '/plugin.json';
        if (!file_exists($configFile)) {
            throw new \RuntimeException('插件包缺少 plugin.json');
        }

        $config = json_decode(file_get_contents($configFile), true);
        if (empty($config['name'])) {
            throw new \RuntimeException('plugin.json 缺少 name 字段');
        }

        // 校验 code 不包含非法字符
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $config['name'])) {
            throw new \RuntimeException('插件 code 格式不合法');
        }

        return $config;
    }

    /**
     * 安装后端文件：复制到 plugin/module_xxx/
     * 覆盖已有文件（用于升级），首次安装需保留原有配置
     */
    private function installBackend(string $extractDir, string $code): void
    {
        $src  = $extractDir . '/backend';
        $dest = $this->pluginPath . "/module_{$code}";

        if (!is_dir($src)) {
            throw new \RuntimeException('插件包缺少 backend/ 目录');
        }

        // 备份旧的 plugin.json（如果有的话，保留用户的配置修改）
        $oldConfig = null;
        $oldConfigFile = $dest . '/plugin.json';
        if (file_exists($oldConfigFile)) {
            $oldConfig = json_decode(file_get_contents($oldConfigFile), true);
        }

        // 复制
        $this->copyDir($src, $dest);

        // 如果之前有旧配置且包含用户自定义字段，合并回去
        if ($oldConfig && isset($oldConfig['_user_config'])) {
            $newConfig = json_decode(file_get_contents($oldConfigFile), true);
            $newConfig['_user_config'] = $oldConfig['_user_config'];
            file_put_contents($oldConfigFile, json_encode($newConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
    }

    /**
     * 安装前端文件：复制到 web/src/views/module_xxx/ 和 api/module_xxx/
     */
    private function installFrontend(string $extractDir, string $code): void
    {
        $src = $extractDir . '/frontend';
        if (!is_dir($src)) return; // 可选，无前端文件也允许

        // 复制 views
        $viewsSrc = $src . '/views';
        if (is_dir($viewsSrc)) {
            $this->ensureDir($this->frontendPath . "/views/module_{$code}");
            $this->copyDir($viewsSrc, $this->frontendPath . "/views/module_{$code}");
        }

        // 复制 api
        $apiSrc = $src . '/api';
        if (is_dir($apiSrc)) {
            $this->ensureDir($this->frontendPath . "/api/module_{$code}");
            $this->copyDir($apiSrc, $this->frontendPath . "/api/module_{$code}");
        }

        // 复制 plugin.ts（路由配置），如果 frontend 根下有的话
        $pluginTs = $src . '/plugin.ts';
        if (file_exists($pluginTs)) {
            copy($pluginTs, $this->frontendPath . "/views/module_{$code}/plugin.ts");
        }
    }

    /**
     * 执行 composer dump-autoload
     */
    private function dumpAutoload(): void
    {
        $composer = $this->findComposer();
        $projectRoot = root_path(); // server/ 目录（composer.json 所在位置）
        $cmd = 'cd ' . escapeshellarg($projectRoot) . ' && ' . escapeshellcmd($composer) . ' dump-autoload 2>&1';
        exec($cmd, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new \RuntimeException('composer dump-autoload 失败: ' . implode("\n", $output));
        }
    }

    /**
     * 触发前端重新构建
     *
     * 注意：此操作可能耗时较长（1-3 分钟），建议通过队列异步执行。
     * 完成后前端下次刷新即可加载新插件的页面。
     */
    public function triggerFrontendRebuild(): array
    {
        $frontendRoot = root_path('../web');
        $npm = $this->findNpm();

        // 异步执行构建（避免阻塞 HTTP 响应）
        $cmd = sprintf(
            'cd %s && %s run build > /dev/null 2>&1 &',
            escapeshellarg($frontendRoot),
            escapeshellcmd($npm)
        );
        exec($cmd);

        return [
            'status' => 'building',
            'message' => '前端正在重新构建，大约需要 1-3 分钟。构建完成后刷新页面即可使用新插件。',
        ];
    }

    /**
     * 卸载插件：删除后端+前端文件
     */
    public function uninstallFiles(string $code): void
    {
        // 后端
        $backendDir = $this->pluginPath . "/module_{$code}";
        if (is_dir($backendDir)) {
            $this->removeDir($backendDir);
        }

        // 前端 views
        $viewsDir = $this->frontendPath . "/views/module_{$code}";
        if (is_dir($viewsDir)) {
            $this->removeDir($viewsDir);
        }

        // 前端 api
        $apiDir = $this->frontendPath . "/api/module_{$code}";
        if (is_dir($apiDir)) {
            $this->removeDir($apiDir);
        }

        // 重新 autoload
        $this->dumpAutoload();
    }

    // ────────────────────────────────────────────
    // 工具方法
    // ────────────────────────────────────────────

    private function ensureDir(string $path): void
    {
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
    }

    private function copyDir(string $src, string $dest): void
    {
        $this->ensureDir($dest);
        $dir = opendir($src);
        while (($file = readdir($dir)) !== false) {
            if ($file === '.' || $file === '..') continue;
            $srcFile  = $src . '/' . $file;
            $destFile = $dest . '/' . $file;
            if (is_dir($srcFile)) {
                $this->copyDir($srcFile, $destFile);
            } else {
                copy($srcFile, $destFile);
            }
        }
        closedir($dir);
    }

    private function removeDir(string $path): void
    {
        if (!is_dir($path)) return;
        $items = scandir($path);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $itemPath = $path . '/' . $item;
            is_dir($itemPath) ? $this->removeDir($itemPath) : unlink($itemPath);
        }
        rmdir($path);
    }

    private function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_dir($path)) {
                $this->removeDir($path);
            } elseif (file_exists($path)) {
                unlink($path);
            }
        }
    }

    private function findComposer(): string
    {
        // 尝试多个可能的 composer 路径
        $candidates = [
            '/usr/local/bin/composer',
            '/usr/bin/composer',
            root_path('composer.phar'),
        ];
        foreach ($candidates as $c) {
            if (file_exists($c) || is_executable($c)) return $c;
        }
        return 'composer'; // fallback: 依赖 PATH
    }

    private function findNpm(): string
    {
        $candidates = ['/usr/local/bin/npm', '/usr/bin/npm', '/opt/homebrew/bin/npm'];
        foreach ($candidates as $c) {
            if (file_exists($c)) return $c;
        }
        return 'npm';
    }
}
