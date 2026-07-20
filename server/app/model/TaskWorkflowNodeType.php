<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 工作流节点类型模型
 */
class TaskWorkflowNodeType extends Model
{
    protected $name = 'task_workflow_node_type';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';
}