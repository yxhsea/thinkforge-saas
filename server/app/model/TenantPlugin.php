<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 租户插件关联模型 - 租户已安装的插件
 */
class TenantPlugin extends Model
{
    protected $name = 'platform_tenant_plugin';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'installed_time';
    protected $updateTime = false;
    protected $deleteTime = false;

    /**
     * 关联插件
     */
    public function plugin()
    {
        return $this->belongsTo(Plugin::class, 'plugin_id', 'id');
    }

    /**
     * 关联租户
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }
}