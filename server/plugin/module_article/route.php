<?php
/**
 * 文章管理插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/article
 */
use think\facade\Route;

Route::group('article', function () {

    // 分类管理 /api/v1/article/category/*
    Route::get   ('category/list',          'plugin\module_article\category\CategoryController/list');
    Route::get   ('category/options',       'plugin\module_article\category\CategoryController/options');
    Route::get   ('category/detail/:id',    'plugin\module_article\category\CategoryController/detail');
    Route::post  ('category/create',        'plugin\module_article\category\CategoryController/create');
    Route::put   ('category/update/:id',    'plugin\module_article\category\CategoryController/update');
    Route::delete('category/delete',        'plugin\module_article\category\CategoryController/delete');
    Route::patch ('category/status/batch',  'plugin\module_article\category\CategoryController/statusBatch');

    // 文章管理 /api/v1/article/article/*
    Route::get   ('article/list',           'plugin\module_article\article\ArticleController/list');
    Route::get   ('article/detail/:id',     'plugin\module_article\article\ArticleController/detail');
    Route::post  ('article/create',         'plugin\module_article\article\ArticleController/create');
    Route::put   ('article/update/:id',     'plugin\module_article\article\ArticleController/update');
    Route::delete('article/delete',         'plugin\module_article\article\ArticleController/delete');
    Route::patch ('article/status/batch',   'plugin\module_article\article\ArticleController/statusBatch');

});
