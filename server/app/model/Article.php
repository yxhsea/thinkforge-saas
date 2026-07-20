<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 文章模型
 * 插件：module_article
 */
class Article extends Model
{
    protected $name = 'article';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    /**
     * 所属分类
     */
    public function category()
    {
        return $this->belongsTo(ArticleCategory::class, 'category_id', 'id');
    }

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '草稿',
        1 => '已发布',
        2 => '已下架',
    ];

    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }
}
