<?php
// 全局中间件
return [
    \app\middleware\Cors::class,
    \app\middleware\Rbac::class,
    \app\middleware\PluginGuard::class,
    \app\middleware\AuditLog::class,
];
