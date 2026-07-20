<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 示例模型 - 涵盖大多数常用数据类型
 */
class Demo extends Model
{
    protected $name = 'example_demo';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '启用',
        1 => '停用',
    ];

    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }

    /**
     * JSON字段自动转换
     */
    public function getJsonValAttr($value, $data): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_array($value)) {
            return $value;
        }
        if (is_object($value)) {
            // ThinkPHP JSON 类型返回的是 Json 对象
            if (method_exists($value, 'toArray')) {
                return $value->toArray();
            }
            if (method_exists($value, 'getValue')) {
                $raw = $value->getValue();
                if (is_string($raw)) {
                    $decoded = json_decode($raw, true);
                    return is_array($decoded) ? $decoded : null;
                }
                return is_array($raw) ? $raw : null;
            }
            return null;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    public function setJsonValAttr($value): string
    {
        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return is_string($value) ? $value : '{}';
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
     * 关联租户
     */
    public function tenantBy()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }
}