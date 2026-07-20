<?php
/**
 * 定时任务插件 - 路由定义
 *
 * 由 PluginService 在应用启动时自动加载。
 * 路由前缀: /api/v1/cronjob
 */
use think\facade\Route;

Route::group('cronjob', function () {

    // 调度器监控 /api/v1/cronjob/job/*
    Route::get   ('job/scheduler/status',       'plugin\module_cronjob\cronjob\CronjobController/schedulerStatus');
    Route::get   ('job/scheduler/jobs',         'plugin\module_cronjob\cronjob\CronjobController/schedulerJobs');
    Route::post  ('job/scheduler/start',        'plugin\module_cronjob\cronjob\CronjobController/schedulerStart');
    Route::post  ('job/scheduler/pause',        'plugin\module_cronjob\cronjob\CronjobController/schedulerPause');
    Route::post  ('job/scheduler/resume',       'plugin\module_cronjob\cronjob\CronjobController/schedulerResume');
    Route::post  ('job/scheduler/shutdown',     'plugin\module_cronjob\cronjob\CronjobController/schedulerShutdown');
    Route::delete('job/scheduler/jobs/clear',   'plugin\module_cronjob\cronjob\CronjobController/schedulerClearJobs');
    Route::get   ('job/scheduler/console',      'plugin\module_cronjob\cronjob\CronjobController/schedulerConsole');
    Route::post  ('job/scheduler/sync',         'plugin\module_cronjob\cronjob\CronjobController/schedulerSync');
    Route::post  ('job/task/pause/:job_id',     'plugin\module_cronjob\cronjob\CronjobController/taskPause');
    Route::post  ('job/task/resume/:job_id',    'plugin\module_cronjob\cronjob\CronjobController/taskResume');
    Route::post  ('job/task/run/:job_id',       'plugin\module_cronjob\cronjob\CronjobController/taskRun');
    Route::delete('job/task/remove/:job_id',    'plugin\module_cronjob\cronjob\CronjobController/taskRemove');
    Route::get   ('job/log/list',               'plugin\module_cronjob\cronjob\CronjobController/logList');
    Route::get   ('job/log/detail/:id',         'plugin\module_cronjob\cronjob\CronjobController/logDetail');
    Route::delete('job/log/delete',             'plugin\module_cronjob\cronjob\CronjobController/logDelete');

    // 节点管理 /api/v1/cronjob/node/*
    Route::get   ('node/options',               'plugin\module_cronjob\cronjob\NodeController/options');
    Route::get   ('node/list',                  'plugin\module_cronjob\cronjob\NodeController/list');
    Route::get   ('node/detail/:id',            'plugin\module_cronjob\cronjob\NodeController/detail');
    Route::post  ('node/create',                'plugin\module_cronjob\cronjob\NodeController/create');
    Route::put   ('node/update/:id',            'plugin\module_cronjob\cronjob\NodeController/update');
    Route::delete('node/delete',                'plugin\module_cronjob\cronjob\NodeController/delete');
    Route::delete('node/clear',                 'plugin\module_cronjob\cronjob\NodeController/clear');
    Route::patch ('node/status/batch',          'plugin\module_cronjob\cronjob\NodeController/statusBatch');
    Route::post  ('node/execute/:id',           'plugin\module_cronjob\cronjob\NodeController/execute');

});
