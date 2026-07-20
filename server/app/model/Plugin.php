<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 插件注册模型 - 超管维护的插件市场列表
 */
class Plugin extends Model
{
    protected $name = 'platform_plugin';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    /**
     * 分类文本映射
     */
    public static array $categoryText = [
        'tool' => '工具',
        'ai' => 'AI',
        'monitor' => '监控',
        'business' => '业务',
    ];

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '启用',
        1 => '停用',
    ];

    /**
     * 获取分类文本
     */
    public function getCategoryTextAttr($value, $data): string
    {
        return self::$categoryText[$data['category']] ?? $data['category'] ?? '';
    }

    /**
     * 获取状态文本
     */
    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }

    /**
     * 价格转换为元
     */
    public function getPriceYuanAttr($value, $data): float
    {
        return round(($data['price'] ?? 0) / 100, 2);
    }
}