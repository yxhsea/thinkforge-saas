<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class DictType extends Model
{
    protected $name = 'sys_dict_type';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    protected $hidden = ['is_deleted', 'deleted_time', 'deleted_id'];
}
