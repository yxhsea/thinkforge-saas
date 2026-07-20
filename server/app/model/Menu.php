<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class Menu extends Model
{
    protected $name = 'platform_menu';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    protected $hidden = ['is_deleted', 'deleted_time', 'deleted_id'];

    protected $type = [
        'hidden'         => 'boolean',
        'keep_alive'     => 'boolean',
        'always_show'    => 'boolean',
        'affix'          => 'boolean',
        'is_iframe'      => 'boolean',
        'is_hide_tab'    => 'boolean',
        'show_badge'     => 'boolean',
        'params'         => 'json',
    ];
}
