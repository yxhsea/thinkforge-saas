<?php
/**
 * AI 智能助手插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/ai
 */
use think\facade\Route;

Route::group('ai', function () {
    Route::get   ('chat/list',                'plugin\module_ai\chat\ChatController/list');
    Route::get   ('chat/detail/:session_id',  'plugin\module_ai\chat\ChatController/detail');
    Route::post  ('chat/create',              'plugin\module_ai\chat\ChatController/create');
    Route::put   ('chat/update/:session_id',  'plugin\module_ai\chat\ChatController/update');
    Route::delete('chat/delete',              'plugin\module_ai\chat\ChatController/delete');
    Route::post  ('chat/ai-chat',             'plugin\module_ai\chat\ChatController/aiChat');
    Route::get   ('chat/model',               'plugin\module_ai\chat\ChatController/model');
    Route::post  ('chat/model',               'plugin\module_ai\chat\ChatController/modelCreate');
    Route::put   ('chat/model/:id',           'plugin\module_ai\chat\ChatController/modelUpdate');
    Route::delete('chat/model/:id',           'plugin\module_ai\chat\ChatController/modelDelete');
    Route::post  ('chat/model/:id/activate',  'plugin\module_ai\chat\ChatController/modelActivate');
});
