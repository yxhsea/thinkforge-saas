<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class Order extends Model
{
    protected $name = 'platform_order';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;
}