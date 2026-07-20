<?php
/**
 * 接口管理(Swagger)插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/swagger
 */
use think\facade\Route;

Route::group('swagger', function () {
    Route::get('docs',              'plugin\module_swagger\swagger\SwaggerController/docs');
    Route::get('redoc',             'plugin\module_swagger\swagger\SwaggerController/redoc');
    Route::get('openapi.json',      'plugin\module_swagger\swagger\SwaggerController/openapi');
    Route::get('static/<path>',     'plugin\module_swagger\swagger\SwaggerController/staticFile')->pattern(['path' => '.*']);
});
