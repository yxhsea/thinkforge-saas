<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 定时任务模型
 * @property int $id
 * @property string $uuid
 * @property int $tenant_id
 * @property string $name
 * @property string $job_group
 * @property string $invoke_target
 * @property string $cron_expression
 * @property int $misfire_policy
 * @property int $concurrent
 * @property int $status
 * @property string|null $description
 * @property string|null $last_run_time
 * @property string|null $next_run_time
 * @property int $is_deleted
 * @property string $created_time
 * @property string $updated_time
 * @property int|null $created_id
 * @property int|null $updated_id
 */
class Job extends Model
{
    protected $table = 'tf_sys_job';
    protected $pk = 'id';
    protected $autoWriteTimestamp = false;
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $dateFormat = 'Y-m-d H:i:s';

    protected $type = [
        'id' => 'integer',
        'tenant_id' => 'integer',
        'misfire_policy' => 'integer',
        'concurrent' => 'integer',
        'status' => 'integer',
        'is_deleted' => 'integer',
        'created_id' => 'integer',
        'updated_id' => 'integer',
    ];
}
