<?php
/**
 * 代码生成器插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/generator
 */
use think\facade\Route;

Route::group('generator', function () {

    // 代码生成 /api/v1/generator/gencode/*
    Route::get   ('gencode/list',                         'plugin\module_generator\generator\GencodeController/list');
    Route::get   ('gencode/db/list',                      'plugin\module_generator\generator\GencodeController/dbList');
    Route::post  ('gencode/import',                       'plugin\module_generator\generator\GencodeController/import');
    Route::get   ('gencode/detail/:table_id',             'plugin\module_generator\generator\GencodeController/detail');
    Route::post  ('gencode/create',                       'plugin\module_generator\generator\GencodeController/create');
    Route::put   ('gencode/update/:table_id',             'plugin\module_generator\generator\GencodeController/update');
    Route::delete('gencode/delete',                       'plugin\module_generator\generator\GencodeController/delete');
    Route::patch ('gencode/batch/output',                 'plugin\module_generator\generator\GencodeController/batchOutput');
    Route::post  ('gencode/output/:table_name',           'plugin\module_generator\generator\GencodeController/output');
    Route::get   ('gencode/preview/:table_id',            'plugin\module_generator\generator\GencodeController/preview');
    Route::post  ('gencode/sync_db/:table_name',          'plugin\module_generator\generator\GencodeController/syncDb');
    Route::get   ('gencode/sync_db/preview/:table_name',  'plugin\module_generator\generator\GencodeController/syncDbPreview');

});
