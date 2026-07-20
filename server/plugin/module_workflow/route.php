<?php
/**
 * 工作流引擎插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/workflow
 */
use think\facade\Route;

Route::group('workflow', function () {

    // 工作流定义 /api/v1/workflow/definition/*
    Route::get   ('definition/list',      'plugin\module_workflow\workflow\WorkflowController/list');
    Route::get   ('definition/detail/:id', 'plugin\module_workflow\workflow\WorkflowController/detail');
    Route::post  ('definition/create',    'plugin\module_workflow\workflow\WorkflowController/create');
    Route::put   ('definition/update/:id','plugin\module_workflow\workflow\WorkflowController/update');
    Route::delete('definition/delete',    'plugin\module_workflow\workflow\WorkflowController/delete');
    Route::post  ('definition/publish/:id','plugin\module_workflow\workflow\WorkflowController/publish');
    Route::post  ('definition/execute',   'plugin\module_workflow\workflow\WorkflowController/execute');

    // 工作流节点类型 /api/v1/workflow/node-type/*
    Route::get   ('node-type/options',    'plugin\module_workflow\workflow\NodeTypeController/options');
    Route::get   ('node-type/select',     'plugin\module_workflow\workflow\NodeTypeController/select');
    Route::get   ('node-type/list',       'plugin\module_workflow\workflow\NodeTypeController/list');
    Route::get   ('node-type/detail/:id', 'plugin\module_workflow\workflow\NodeTypeController/detail');
    Route::post  ('node-type/create',     'plugin\module_workflow\workflow\NodeTypeController/create');
    Route::put   ('node-type/update/:id', 'plugin\module_workflow\workflow\NodeTypeController/update');
    Route::delete('node-type/delete',     'plugin\module_workflow\workflow\NodeTypeController/delete');

});
