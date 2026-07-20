<?php
declare(strict_types=1);

namespace plugin\module_swagger\swagger;

use think\Response;

/**
 * Swagger/Redoc 文档控制器
 * 路径: /api/v1/swagger/*
 */
class SwaggerController
{
    /**
     * GET /swagger/docs - Swagger UI 页面
     */
    public function docs(): Response
    {
        // 将 OpenAPI 规范直接内嵌到页面中，避免 iframe 内 fetch .json 被 Vite 代理拦截
        // 注意：<script type="application/json"> 内不需要 HTML 转义（JSON 不含 </script>）
        // 但为安全起见，替换可能出现的 </script> 序列
        $spec = json_encode($this->buildOpenApiSpec(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $specSafe = str_replace('</', '<\\/', $spec);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>ThinkForge Pro - API 文档</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
  <style> body { margin: 0; } .topbar { display: none; } </style>
</head>
<body>
  <div id="swagger-ui"></div>
  <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-standalone-preset.js"></script>
  <script id="openapi-spec" type="application/json">{$specSafe}</script>
  <script>
    var spec = JSON.parse(document.getElementById('openapi-spec').textContent);
    SwaggerUIBundle({
      spec: spec,
      dom_id: "#swagger-ui",
      deepLinking: true,
      presets: [SwaggerUIBundle.presets.apis, SwaggerUIStandalonePreset],
      layout: "StandaloneLayout"
    });
  </script>
</body>
</html>
HTML;
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * GET /swagger/redoc - Redoc 页面
     */
    public function redoc(): Response
    {
        // 将 OpenAPI 规范直接内嵌到页面中，避免 iframe 内 fetch .json 被 Vite 代理拦截
        $spec = json_encode($this->buildOpenApiSpec(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $specSafe = str_replace('</', '<\\/', $spec);

        $html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
  <meta charset="UTF-8">
  <title>ThinkForge Pro - API 文档</title>
  <style> body { margin: 0; } </style>
</head>
<body>
  <div id="redoc-container"></div>
  <script src="https://cdn.jsdelivr.net/npm/redoc@2/bundles/redoc.standalone.js"></script>
  <script id="openapi-spec" type="application/json">{$specSafe}</script>
  <script>
    var spec = JSON.parse(document.getElementById('openapi-spec').textContent);
    Redoc.init(spec, {
      scrollYOffset: 0,
      hideDownloadButton: false,
      expandResponses: "200"
    }, document.getElementById("redoc-container"));
  </script>
</body>
</html>
HTML;
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /**
     * GET /swagger/openapi.json - OpenAPI 规范
     */
    public function openapi(): Response
    {
        $data = $this->buildOpenApiSpec();
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        return response($json, 200, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /**
     * GET /swagger/static/<path> - 静态文件
     */
    public function staticFile(string $path = ''): Response
    {
        $file = root_path('public') . 'static' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);
        if (!file_exists($file) || !is_file($file)) {
            return response('Not Found', 404);
        }

        $mimes = ['js' => 'application/javascript', 'css' => 'text/css', 'png' => 'image/png', 'ico' => 'image/x-icon', 'svg' => 'image/svg+xml', 'json' => 'application/json', 'woff2' => 'font/woff2'];
        $ext = pathinfo($file, PATHINFO_EXTENSION);

        return response(file_get_contents($file), 200, [
            'Content-Type' => $mimes[$ext] ?? 'application/octet-stream',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    private function buildOpenApiSpec(): array
    {
        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'ThinkForge Pro API', 'version' => '1.0.0', 'description' => 'ThinkForge Pro 管理后台接口文档'],
            'servers' => [['url' => '/api/v1', 'description' => '当前环境']],
            'tags' => [
                ['name' => '认证管理'], ['name' => '用户管理'], ['name' => '角色管理'],
                ['name' => '菜单管理'], ['name' => '部门管理'], ['name' => '字典管理'],
                ['name' => '日志管理'], ['name' => '系统监控'], ['name' => '文件管理'],
                ['name' => '租户管理'], ['name' => '插件管理'], ['name' => '代码生成'],
                ['name' => '工作流'], ['name' => 'AI助手'],
            ],
            'paths' => $this->getPaths(),
            'components' => [
                'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'JWT']],
                'schemas' => [
                    'ApiResponse' => ['type' => 'object', 'properties' => ['code' => ['type' => 'integer'], 'msg' => ['type' => 'string'], 'data' => ['type' => 'object']]],
                ],
            ],
            'security' => [['bearerAuth' => []]],
        ];
    }

    private function getPaths(): array
    {
        $p = [];

        // Auth
        $p['/system/auth/login'] = ['post' => $this->op('登录', 'auth', ['username' => 'string', 'password' => 'string'])];
        $p['/system/auth/logout'] = ['post' => $this->op('登出', 'auth')];

        // User
        $p['/system/user/list'] = ['get' => $this->opList('用户列表', 'user')];
        $p['/system/user/detail/{id}'] = ['get' => $this->opDetail('用户详情', 'user')];
        $p['/system/user/create'] = ['post' => $this->opCreate('创建用户', 'user')];
        $p['/system/user/update/{id}'] = ['put' => $this->opUpdate('更新用户', 'user')];
        $p['/system/user/delete'] = ['delete' => $this->opDelete('删除用户', 'user')];

        // Role
        $p['/system/role/list'] = ['get' => $this->opList('角色列表', 'role')];

        // Menu
        $p['/platform/menu/tree'] = ['get' => $this->op('菜单树', 'menu')];

        // Plugin
        $p['/platform/plugin/list'] = ['get' => $this->opList('插件列表', 'plugin')];
        $p['/platform/plugin/upload'] = ['post' => $this->op('上传插件', 'plugin')];

        // Monitor
        $p['/monitor/server'] = ['get' => $this->op('服务器监控', 'monitor')];
        $p['/monitor/cache/info'] = ['get' => $this->op('缓存监控', 'monitor')];

        // AI
        $p['/ai/chat/list'] = ['get' => $this->opList('AI会话列表', 'ai')];
        $p['/ai/chat/ai-chat'] = ['post' => $this->op('AI 对话', 'ai', ['message' => 'string', 'session_id' => 'string'])];

        // Generator
        $p['/generator/gencode/list'] = ['get' => $this->opList('生成表', 'gencode')];

        // Workflow
        $p['/workflow/definition/list'] = ['get' => $this->opList('工作流', 'workflow')];

        return $p;
    }

    private function op(string $s, string $t, array $props = []): array
    {
        $r = ['tags' => [$this->tn($t)], 'summary' => $s, 'responses' => ['200' => ['description' => '成功']]];
        if ($props) {
            $properties = [];
            foreach ($props as $k => $v) {
                $properties[$k] = ['type' => $v];
            }
            $r['requestBody'] = ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => $properties]]]];
        }
        return $r;
    }

    private function opList(string $s, string $t): array { return ['tags' => [$this->tn($t)], 'summary' => $s, 'parameters' => [['name' => 'page_no', 'in' => 'query', 'schema' => ['type' => 'integer']], ['name' => 'page_size', 'in' => 'query', 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => '分页']]]; }
    private function opDetail(string $s, string $t): array { return ['tags' => [$this->tn($t)], 'summary' => $s, 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => '成功']]]; }
    private function opCreate(string $s, string $t): array { return ['tags' => [$this->tn($t)], 'summary' => $s, 'responses' => ['200' => ['description' => '成功']]]; }
    private function opUpdate(string $s, string $t): array { return ['tags' => [$this->tn($t)], 'summary' => $s, 'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]], 'responses' => ['200' => ['description' => '成功']]]; }
    private function opDelete(string $s, string $t): array { return ['tags' => [$this->tn($t)], 'summary' => $s, 'responses' => ['200' => ['description' => '成功']]]; }

    private function tn(string $t): string
    {
        return ['auth' => '认证管理', 'user' => '用户管理', 'role' => '角色管理', 'menu' => '菜单管理', 'monitor' => '系统监控', 'plugin' => '插件管理', 'ai' => 'AI助手', 'gencode' => '代码生成', 'workflow' => '工作流'][$t] ?? $t;
    }
}
