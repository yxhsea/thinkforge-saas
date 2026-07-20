<?php
/**
 * 数据大屏插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/dashboard
 */
use think\facade\Route;

Route::group('dashboard', function () {

    // 大屏数据 /api/v1/dashboard/*
    Route::get('overview',      'plugin\module_dashboard\dashboard\DashboardController/overview');
    Route::get('sales/trend',   'plugin\module_dashboard\dashboard\DashboardController/salesTrend');
    Route::get('realtime',      'plugin\module_dashboard\dashboard\DashboardController/realtime');

});
