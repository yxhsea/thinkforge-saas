<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class Position extends Model
{
    protected $name = 'sys_position';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    protected $hidden = ['is_deleted', 'deleted_time', 'deleted_id'];
}
