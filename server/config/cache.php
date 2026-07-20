<?php
return [
    'default' => 'redis',
    'stores'  => [
        'file' => [
            'type'       => 'File',
            'path'       => '',
            'prefix'     => '',
            'expire'     => 0,
            'tag_prefix' => 'tag:',
            'serialize'  => [],
        ],
        'redis' => [
            'type'       => 'redis',
            'host'       => env('redis.host', '127.0.0.1'),
            'port'       => env('redis.port', 6378),
            'password'   => env('redis.password', ''),
            'select'     => env('redis.db', 0),
            'timeout'    => 0,
            'expire'     => 0,
            'persistent' => false,
            'prefix'     => 'tfp:',
            'tag_prefix' => 'tag:',
            'serialize'  => [],
        ],
    ],
];
