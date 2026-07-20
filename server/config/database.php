<?php
return [
    'default' => env('database.driver', 'mysql'),
    'connections' => [
        'mysql' => [
            'type'     => env('database.type', 'mysql'),
            'hostname' => env('database.hostname', '127.0.0.1'),
            'database' => env('database.database', 'thinkforge_pro'),
            'username' => env('database.username', 'root'),
            'password' => env('database.password', ''),
            'hostport' => env('database.hostport', '3308'),
            'charset'  => env('database.charset', 'utf8mb4'),
            'prefix'   => env('database.prefix', 'tf_'),
            'debug'    => env('app_debug', false),
            'deploy'   => 0,
            'rw_separate' => false,
            'fields_strict' => true,
            'trigger_sql'   => true,
            'break_reconnect' => false,
            'params' => [],
        ],
    ],
];
