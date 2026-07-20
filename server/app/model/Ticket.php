<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 工单模型 - 用户提交的建议和反馈
 * status: 0=待处理 1=处理中 2=已完成 3=已关闭
 */
class Ticket extends Model
{
    protected $name = 'sys_ticket';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    /**
     * 工单类型文本映射
     */
    public static array $typeText = [
        'suggestion' => '建议',
        'bug' => '缺陷',
        'optimize' => '优化',
        'other' => '其他',
    ];

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '待处理',
        1 => '处理中',
        2 => '已完成',
        3 => '已关闭',
    ];

    /**
     * 获取类型文本
     */
    public function getTypeTextAttr($value, $data): string
    {
        return self::$typeText[$data['ticket_type']] ?? $data['ticket_type'] ?? '';
    }

    /**
     * 获取状态文本
     */
    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }

    /**
     * 关联创建人
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_id', 'id');
    }

    /**
     * 关联更新人
     */
    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_id', 'id');
    }

    /**
     * 关联处理人
     */
    public function assignedBy()
    {
        return $this->belongsTo(User::class, 'assigned_id', 'id');
    }

    /**
     * 关联租户
     */
    public function tenantBy()
    {
        return $this->belongsTo(\app\model\Tenant::class, 'tenant_id', 'id');
    }
}