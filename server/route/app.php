<?php
use think\facade\Route;

/**
 * /api/v1/*  —— 对齐 FastApiAdmin 前端契约
 */
Route::group('api/v1', function () {

    Route::group('system', function () {
        // Auth
        Route::post('auth/login',           'api.v1.system.Auth/login');
        Route::get ('auth/captcha/get',     'api.v1.system.Auth/captcha');
        Route::post('auth/token/refresh',   'api.v1.system.Auth/refresh');
        Route::post('auth/logout',          'api.v1.system.Auth/logout');
        Route::get ('auth/tenants',         'api.v1.system.Auth/tenants');
        Route::post('auth/select-tenant',   'api.v1.system.Auth/selectTenant');

        // User
        Route::get   ('user/current/info',              'api.v1.system.UserController/currentInfo');
        Route::put   ('user/current/info/update',       'api.v1.system.UserController/updateCurrentInfo');
        Route::put   ('user/current/password/change',   'api.v1.system.UserController/changeCurrentPassword');
        Route::get   ('user/list',                      'api.v1.system.UserController/list');
        Route::get   ('user/detail/:id',                'api.v1.system.UserController/detail');
        Route::post  ('user/create',                    'api.v1.system.UserController/create');
        Route::put   ('user/update/:id',                'api.v1.system.UserController/update');
        Route::delete('user/delete',                    'api.v1.system.UserController/delete');
        Route::patch ('user/status/batch',              'api.v1.system.UserController/statusBatch');
        Route::put   ('user/password/reset/:id',        'api.v1.system.UserController/resetPassword');

        // Params（系统参数配置）
        Route::get   ('param/info',                'api.v1.system.ParamController/info');
        Route::get   ('param/list',                'api.v1.system.ParamController/list');
        Route::get   ('param/detail/:id',          'api.v1.system.ParamController/detail');
        Route::post  ('param/create',              'api.v1.system.ParamController/create');
        Route::put   ('param/update/:id',          'api.v1.system.ParamController/update');
        Route::delete('param/delete',              'api.v1.system.ParamController/delete');
        Route::patch ('param/status/batch',        'api.v1.system.ParamController/statusBatch');

        // Role
        Route::get   ('role/list',                       'api.v1.system.RoleController/list');
        Route::get   ('role/detail/:id',                 'api.v1.system.RoleController/detail');
        Route::post  ('role/create',                     'api.v1.system.RoleController/create');
        Route::put   ('role/update/:id',                 'api.v1.system.RoleController/update');
        Route::delete('role/delete',                     'api.v1.system.RoleController/delete');
        Route::patch ('role/status/batch',               'api.v1.system.RoleController/statusBatch');
        Route::put   ('role/permission',                 'api.v1.system.RoleController/permission');

        // Notice（骨架版：先支持顶栏铃铛）
        Route::get   ('notice/panel',         'api.v1.system.NoticeController/panel');
        Route::get   ('notice/unread-count',  'api.v1.system.NoticeController/unreadCount');
        Route::get   ('notice/list',          'api.v1.system.NoticeController/list');
        Route::get   ('notice/available',     'api.v1.system.NoticeController/available');
        Route::get   ('notice/detail/:id',    'api.v1.system.NoticeController/detail');
        Route::post  ('notice/create',        'api.v1.system.NoticeController/create');
        Route::put   ('notice/update/:id',    'api.v1.system.NoticeController/update');
        Route::delete('notice/delete',        'api.v1.system.NoticeController/delete');
        Route::patch ('notice/status/batch',  'api.v1.system.NoticeController/statusBatch');
        Route::post  ('notice/read/:id',      'api.v1.system.NoticeController/read');
        Route::post  ('notice/read-all',      'api.v1.system.NoticeController/readAll');
        Route::post  ('notice/export',        'api.v1.system.NoticeController/export');

        // Position
        Route::get   ('position/list',              'api.v1.system.PositionController/list');
        Route::get   ('position/detail/:id',        'api.v1.system.PositionController/detail');
        Route::post  ('position/create',            'api.v1.system.PositionController/create');
        Route::put   ('position/update/:id',        'api.v1.system.PositionController/update');
        Route::delete('position/delete',            'api.v1.system.PositionController/delete');
        Route::patch ('position/status/batch',      'api.v1.system.PositionController/statusBatch');

        // Ticket（工单管理）
        Route::get   ('ticket/list',                'api.v1.system.TicketController/list');
        Route::get   ('ticket/detail/:id',          'api.v1.system.TicketController/detail');
        Route::post  ('ticket/create',              'api.v1.system.TicketController/create');
        Route::put   ('ticket/update/:id',          'api.v1.system.TicketController/update');
        Route::delete('ticket/delete',              'api.v1.system.TicketController/delete');
        Route::get   ('ticket/export',              'api.v1.system.TicketController/export');
        Route::put   ('ticket/batch',               'api.v1.system.TicketController/batch');

        // Dept
        Route::get   ('dept/tree',                 'api.v1.system.DeptController/tree');
        Route::get   ('dept/detail/:id',           'api.v1.system.DeptController/detail');
        Route::post  ('dept/create',               'api.v1.system.DeptController/create');
        Route::put   ('dept/update/:id',           'api.v1.system.DeptController/update');
        Route::delete('dept/delete',               'api.v1.system.DeptController/delete');
        Route::patch ('dept/status/batch',         'api.v1.system.DeptController/statusBatch');

        // Dict Type
        Route::get   ('dict/type/list',            'api.v1.system.DictController/typeList');
        Route::get   ('dict/type/optionselect',    'api.v1.system.DictController/typeOptionSelect');
        Route::get   ('dict/type/detail/:id',      'api.v1.system.DictController/typeDetail');
        Route::post  ('dict/type/create',          'api.v1.system.DictController/typeCreate');
        Route::put   ('dict/type/update/:id',      'api.v1.system.DictController/typeUpdate');
        Route::delete('dict/type/delete',          'api.v1.system.DictController/typeDelete');
        Route::patch ('dict/type/status/batch',    'api.v1.system.DictController/typeStatusBatch');

        // Dict Data
        Route::get   ('dict/data/list',            'api.v1.system.DictController/dataList');
        Route::get   ('dict/data/detail/:id',      'api.v1.system.DictController/dataDetail');
        Route::post  ('dict/data/create',          'api.v1.system.DictController/dataCreate');
        Route::put   ('dict/data/update/:id',      'api.v1.system.DictController/dataUpdate');
        Route::delete('dict/data/delete',          'api.v1.system.DictController/dataDelete');
        Route::patch ('dict/data/status/batch',    'api.v1.system.DictController/dataStatusBatch');
        Route::get   ('dict/data/info/:dict_type', 'api.v1.system.DictController/dataInfo');

        // Log - Operation
        Route::get   ('log/operation/list',        'api.v1.system.LogController/operationList');
        Route::get   ('log/operation/detail/:id',  'api.v1.system.LogController/operationDetail');
        Route::delete('log/operation/delete',      'api.v1.system.LogController/operationDelete');

        // Log - Login
        Route::get   ('log/login/list',            'api.v1.system.LogController/loginList');
        Route::get   ('log/login/detail/:id',      'api.v1.system.LogController/loginDetail');
        Route::delete('log/login/delete',          'api.v1.system.LogController/loginDelete');
    });

    // 示例中心：/api/v1/example/demo/*
    Route::group('example', function () {
        Route::get   ('demo/detail/:id',          'api.v1.example.DemoController/detail');
        Route::get   ('demo/list',                'api.v1.example.DemoController/list');
        Route::post  ('demo/create',              'api.v1.example.DemoController/create');
        Route::put   ('demo/update/:id',          'api.v1.example.DemoController/update');
        Route::delete('demo/delete',              'api.v1.example.DemoController/delete');
        Route::patch ('demo/available/setting',   'api.v1.example.DemoController/statusBatch');
        Route::post  ('demo/export',              'api.v1.example.DemoController/export');
        Route::post  ('demo/import',              'api.v1.example.DemoController/import');
        Route::post  ('demo/download/template',   'api.v1.example.DemoController/downloadTemplate');
    });

    // 任务管理（cronjob）已拆为独立插件 plugin/module_cronjob
    // 路由前缀: /api/v1/cronjob/*（详见 plugin/module_cronjob/route.php）

    // 菜单：/api/v1/platform/menu
    Route::group('platform', function () {
        Route::get   ('menu/tree',            'api.v1.platform.MenuController/tree');
        Route::post  ('menu/list',            'api.v1.platform.MenuController/list');
        Route::get   ('menu/detail/:id',      'api.v1.platform.MenuController/detail');
        Route::post  ('menu/create',          'api.v1.platform.MenuController/create');
        Route::put   ('menu/update/:id',      'api.v1.platform.MenuController/update');
        Route::delete('menu/delete',          'api.v1.platform.MenuController/delete');
        Route::patch ('menu/status/batch',    'api.v1.platform.MenuController/statusBatch');

        // 租户管理
        Route::get   ('tenant/list',          'api.v1.platform.TenantController/list');
        Route::get   ('tenant/detail/:id',    'api.v1.platform.TenantController/detail');
        Route::post  ('tenant/create',        'api.v1.platform.TenantController/create');
        Route::put   ('tenant/update/:id',    'api.v1.platform.TenantController/update');
        Route::delete('tenant/delete',        'api.v1.platform.TenantController/delete');
        Route::patch ('tenant/status/batch',  'api.v1.platform.TenantController/statusBatch');
        Route::put   ('tenant/status/:id',    'api.v1.platform.TenantController/toggleStatus');
        // 租户工作台
        Route::get   ('tenant/workspace',           'api.v1.platform.SelfServiceController/workspace');
        Route::get   ('tenant/order/list',           'api.v1.platform.SelfServiceController/orderList');
        Route::get   ('tenant/package/available',    'api.v1.platform.SelfServiceController/packageAvailable');

        // 套餐管理
        Route::get   ('package/list',         'api.v1.platform.PackageController/list');
        Route::get   ('package/detail/:id',   'api.v1.platform.PackageController/detail');
        Route::post  ('package/create',       'api.v1.platform.PackageController/create');
        Route::put   ('package/update/:id',   'api.v1.platform.PackageController/update');
        Route::delete('package/delete',       'api.v1.platform.PackageController/delete');
        Route::patch ('package/status/batch', 'api.v1.platform.PackageController/statusBatch');
        Route::get   ('package/menus/<packageId>',      'api.v1.platform.PackageController/menus');
        Route::post  ('package/menus/<packageId>/set',  'api.v1.platform.PackageController/setMenus');

        // 邮件管理
        Route::get   ('email/config/list',          'api.v1.platform.EmailController/configList');
        Route::get   ('email/config/detail/:id',    'api.v1.platform.EmailController/configDetail');
        Route::post  ('email/config/create',        'api.v1.platform.EmailController/configCreate');
        Route::put   ('email/config/update/:id',    'api.v1.platform.EmailController/configUpdate');
        Route::delete('email/config/delete',        'api.v1.platform.EmailController/configDelete');
        Route::get   ('email/template/list',         'api.v1.platform.EmailController/templateList');
        Route::get   ('email/template/detail/:id',   'api.v1.platform.EmailController/templateDetail');
        Route::post  ('email/template/create',       'api.v1.platform.EmailController/templateCreate');
        Route::put   ('email/template/update/:id',   'api.v1.platform.EmailController/templateUpdate');
        Route::delete('email/template/delete',       'api.v1.platform.EmailController/templateDelete');
        Route::get   ('email/log/list',              'api.v1.platform.EmailController/logList');

        // 订单管理
        Route::get   ('order/list',            'api.v1.platform.OrderController/list');
        Route::get   ('order/detail/:id',      'api.v1.platform.OrderController/detail');
        Route::post  ('order/cancel/:id',      'api.v1.platform.OrderController/cancel');
        // 支付记录
        Route::get   ('payment/record/list',   'api.v1.platform.OrderController/paymentList');
        // 退款
        Route::get   ('refund/list',           'api.v1.platform.OrderController/refundList');
        Route::put   ('refund/approve/:id',    'api.v1.platform.OrderController/refundApprove');
        Route::put   ('refund/reject/:id',     'api.v1.platform.OrderController/refundReject');

        // 发票管理
        Route::get   ('invoice/list',          'api.v1.platform.InvoiceController/list');
        Route::put   ('invoice/issue/:id',     'api.v1.platform.InvoiceController/issue');
        Route::put   ('invoice/void/:id',      'api.v1.platform.InvoiceController/void');

        // 租户端发票
        Route::get   ('tenant/invoice/list',           'api.v1.platform.TenantInvoiceController/list');
        Route::post  ('tenant/invoice/apply',          'api.v1.platform.TenantInvoiceController/apply');
        Route::get   ('tenant/invoice/:id/download',   'api.v1.platform.TenantInvoiceController/download');

        // 插件市场
        Route::get   ('plugin/list',           'api.v1.platform.PluginController/list');
        Route::get   ('plugin/detail/:id',     'api.v1.platform.PluginController/detail');
        Route::post  ('plugin/create',         'api.v1.platform.PluginController/create');
        Route::put   ('plugin/update/:id',     'api.v1.platform.PluginController/update');
        Route::delete('plugin/delete',         'api.v1.platform.PluginController/delete');
        Route::get   ('plugin/marketplace',    'api.v1.platform.PluginController/marketplace');
        Route::post  ('plugin/install',        'api.v1.platform.PluginController/install');
        Route::post  ('plugin/uninstall',      'api.v1.platform.PluginController/uninstall');
        Route::post  ('plugin/toggle',         'api.v1.platform.PluginController/toggle');
        Route::get   ('plugin/my',             'api.v1.platform.PluginController/my');
        Route::post  ('plugin/reload',         'api.v1.platform.PluginController/reload');
        Route::post  ('plugin/download',       'api.v1.platform.PluginController/download');
        Route::post  ('plugin/upload',         'api.v1.platform.PluginController/upload');
        Route::post  ('plugin/verify',         'api.v1.platform.PluginController/verify');
    });

    // ============================================================
    // 插件路由（自动扫描 plugin/module_*/route.php）
    // ============================================================
    \app\service\PluginService::registerPluginRoutes();
});

// 健康检查
Route::get('/', function () {
    return json(['name' => 'ThinkForge Pro API', 'version' => '1.0.0', 'ts' => time()]);
});
