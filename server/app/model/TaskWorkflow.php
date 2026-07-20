<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 工作流定义模型 - Vue Flow 画布序列化
 */
class TaskWorkflow extends Model
{
    protected $name = 'task_workflow';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    public static array $statusText = [
        0 => '草稿',
        1 => '已发布',
        2 => '已归档',
    ];

    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }

    /**
     * JSON 字段自动转换
     */
    public function getNodesAttr($value): ?array
    {
        return $this->jsonDecode($value);
    }

    public function getEdgesAttr($value): ?array
    {
        return $this->jsonDecode($value);
    }

    public function setNodesAttr($value): string
    {
        return $this->jsonEncode($value);
    }

    public function setEdgesAttr($value): string
    {
        return $this->jsonEncode($value);
    }

    private function jsonDecode($value): ?array
    {
        if ($value === null || $value === '') return null;
        if (is_array($value)) return $value;
        if (is_string($value)) {
            $d = json_decode($value, true);
            return is_array($d) ? $d : null;
        }
        return null;
    }

    private function jsonEncode($value): string
    {
        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return is_string($value) ? $value : '[]';
    }
}