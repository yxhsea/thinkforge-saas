<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 文件资源模型
 * @property int $id
 * @property string $uuid
 * @property int $tenant_id
 * @property string $name
 * @property string $parent_path
 * @property string $full_path
 * @property int $is_dir
 * @property int $size
 * @property string|null $mime_type
 * @property string|null $extension
 * @property string|null $storage_path
 * @property int $is_hidden
 * @property int $is_deleted
 * @property string $created_time
 * @property string $updated_time
 * @property int|null $created_id
 * @property int|null $updated_id
 */
class File extends Model
{
    protected $table = 'tf_sys_file';
    protected $pk = 'id';

    protected $schema = [
        'id'           => 'int',
        'uuid'         => 'string',
        'tenant_id'    => 'int',
        'name'         => 'string',
        'parent_path'  => 'string',
        'full_path'    => 'string',
        'is_dir'       => 'int',
        'size'         => 'int',
        'mime_type'    => 'string',
        'extension'    => 'string',
        'storage_path' => 'string',
        'is_hidden'    => 'int',
        'is_deleted'   => 'int',
        'created_time' => 'datetime',
        'updated_time' => 'datetime',
        'created_id'   => 'int',
        'updated_id'   => 'int',
    ];
}
