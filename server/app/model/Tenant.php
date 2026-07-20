<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 租户模型
 */
class Tenant extends Model
{
    protected $name = 'platform_tenant';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '正常',
        1 => '停用',
    ];

    /**
     * 获取状态文本
     */
    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }
}