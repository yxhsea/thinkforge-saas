<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 任务执行日志模型
 * @property int $id
 * @property int $job_id
 * @property string $job_name
 * @property string $invoke_target
 * @property string|null $job_message
 * @property int $status
 * @property string|null $exception_info
 * @property int $elapsed_ms
 * @property int $is_deleted
 * @property string $created_time
 */
class JobLog extends Model
{
    protected $table = 'tf_sys_job_log';
    protected $pk = 'id';
    protected $autoWriteTimestamp = false;
    protected $createTime = 'created_time';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $type = [
        'id' => 'integer',
        'job_id' => 'integer',
        'status' => 'integer',
        'elapsed_ms' => 'integer',
        'is_deleted' => 'integer',
    ];
}
