<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 代码生成表字段模型
 */
class GenTableColumn extends Model
{
    protected $name = 'gen_table_column';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';

    public function table()
    {
        return $this->belongsTo(GenTable::class, 'table_id', 'id');
    }
}