<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 节点类型模型 - 动态定义节点类型
 */
class TaskNode extends Model
{
    protected $name = 'task_node';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    public static array $statusText = [0 => '启用', 1 => '停用'];

    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }
}