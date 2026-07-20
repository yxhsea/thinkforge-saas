<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 文章分类模型
 * 插件：module_article
 */
class ArticleCategory extends Model
{
    protected $name = 'article_category';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    /**
     * 分类下的文章
     */
    public function articles()
    {
        return $this->hasMany(Article::class, 'category_id', 'id');
    }
}
