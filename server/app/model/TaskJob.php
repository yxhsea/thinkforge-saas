<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 任务执行日志模型
 */
class TaskJob extends Model
{
    protected $name = 'task_job';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '待执行',
        1 => '执行中',
        2 => '成功',
        3 => '失败',
        4 => '超时',
        5 => '已取消',
    ];

    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }
}