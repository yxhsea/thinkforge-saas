<?php
/**
 * 系统监控插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/monitor
 */
use think\facade\Route;

// 服务器/在线用户/缓存监控
Route::group('monitor', function () {
    Route::get   ('server',                                         'plugin\module_monitor\monitor\MonitorController/server');
    Route::get   ('online/list',                                    'plugin\module_monitor\monitor\MonitorController/onlineList');
    Route::delete('online/kick/:sid',                               'plugin\module_monitor\monitor\MonitorController/kickOnline');
    Route::get   ('cache/info',                                     'plugin\module_monitor\monitor\MonitorController/cacheInfo');
    Route::get   ('cache/get/names',                                'plugin\module_monitor\monitor\MonitorController/cacheGetNames');
    Route::get   ('cache/get/keys/:cache_name',                     'plugin\module_monitor\monitor\MonitorController/cacheGetKeys');
    Route::get   ('cache/get/value/:cache_name/:cache_key',         'plugin\module_monitor\monitor\MonitorController/cacheGetValue');
    Route::delete('cache/delete/name/:cache_name',                  'plugin\module_monitor\monitor\MonitorController/deleteCacheName');
    Route::delete('cache/delete/key/:cache_key',                    'plugin\module_monitor\monitor\MonitorController/deleteCacheKey2');
    Route::delete('cache/delete/all',                               'plugin\module_monitor\monitor\MonitorController/deleteCacheAll');

    // 定时任务监控
    Route::get   ('job/list',           'plugin\module_monitor\monitor\JobController/list');
    Route::get   ('job/detail/:id',     'plugin\module_monitor\monitor\JobController/detail');
    Route::post  ('job/create',         'plugin\module_monitor\monitor\JobController/create');
    Route::put   ('job/update/:id',     'plugin\module_monitor\monitor\JobController/update');
    Route::delete('job/delete',         'plugin\module_monitor\monitor\JobController/delete');
    Route::patch ('job/status',         'plugin\module_monitor\monitor\JobController/status');
    Route::post  ('job/run/:id',        'plugin\module_monitor\monitor\JobController/run');
    Route::get   ('job/log/list',       'plugin\module_monitor\monitor\JobController/logList');

    // 文件管理（DB 版）
    Route::get   ('file/list',           'plugin\module_monitor\monitor\FileController/list');
    Route::post  ('file/upload',         'plugin\module_monitor\monitor\FileController/upload');
    Route::post  ('file/mkdir',          'plugin\module_monitor\monitor\FileController/mkdir');
    Route::delete('file/delete',         'plugin\module_monitor\monitor\FileController/delete');
    Route::get   ('file/download/:id',   'plugin\module_monitor\monitor\FileController/download');

    // 资源管理（文件系统版）
    Route::get   ('resource/list',       'plugin\module_monitor\monitor\ResourceController/list');
    Route::post  ('resource/upload',     'plugin\module_monitor\monitor\ResourceController/upload');
    Route::get   ('resource/download',   'plugin\module_monitor\monitor\ResourceController/download');
    Route::delete('resource/delete',     'plugin\module_monitor\monitor\ResourceController/delete');
    Route::post  ('resource/move',       'plugin\module_monitor\monitor\ResourceController/move');
    Route::post  ('resource/copy',       'plugin\module_monitor\monitor\ResourceController/copy');
    Route::post  ('resource/rename',     'plugin\module_monitor\monitor\ResourceController/rename');
    Route::post  ('resource/create-dir', 'plugin\module_monitor\monitor\ResourceController/createDir');
    Route::post  ('resource/export',     'plugin\module_monitor\monitor\ResourceController/export');
});
