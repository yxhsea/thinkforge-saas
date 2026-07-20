<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 代码生成表模型
 */
class GenTable extends Model
{
    protected $name = 'gen_table';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    /**
     * 关联字段
     */
    public function columns()
    {
        return $this->hasMany(GenTableColumn::class, 'table_id', 'id')->order('sort', 'asc');
    }
}