<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class Role extends Model
{
    protected $name = 'sys_role';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    protected $hidden = ['is_deleted', 'deleted_time', 'deleted_id'];

    public function menus(): \think\model\relation\BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'sys_role_menus', 'menu_id', 'role_id');
    }
}
