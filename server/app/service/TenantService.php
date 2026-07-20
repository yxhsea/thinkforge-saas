<?php
declare(strict_types=1);

namespace app\service;

use think\facade\Db;

/**
 * 租户生命周期服务
 *
 * 职责：
 *  - 创建租户（建租户 + 初始化管理员 + 初始化默认角色 + 分配套餐菜单）
 *  - 禁用/启用租户
 *  - 分配套餐
 *  - 查询配额使用情况
 *
 * 依赖表：tf_platform_tenant / tf_sys_user / tf_sys_role / tf_platform_package
 */
class TenantService
{
    /**
     * admin123 的 bcrypt 哈希（与 seed.sql 的 super 一致）
     */
    private const DEFAULT_PASSWORD_HASH = '$2y$10$q//Vxms9gUz6VIgiBJJpA.YrjMfn06fpmGq.rLgTJ4V4pQulF3k0m';

    /**
     * 创建租户并完成初始化
     *
     * 步骤：
     *  1. 插入 tf_platform_tenant 记录
     *  2. 创建租户管理员账号（username=admin，密码=admin123，is_superuser=1）
     *  3. 创建租户默认角色（租户管理员 + 普通用户）
     *  4. 若指定 package_id，复制套餐菜单权限到租户管理员角色
     *
     * @param array $data 租户字段：name, code, contact_name?, package_id?, ...
     * @return array ['tenant_id' => int, 'admin_user_id' => int, 'admin_username' => string]
     * @throws \Exception
     */
    public function createTenant(array $data): array
    {
        // 参数校验
        $name = trim((string)($data['name'] ?? ''));
        $code = trim((string)($data['code'] ?? ''));
        if ($name === '' || $code === '') {
            throw new \InvalidArgumentException('租户名称和编码不能为空');
        }

        // 检查 code 唯一
        $exists = Db::name('platform_tenant')
            ->where('code', $code)
            ->where('is_deleted', 0)
            ->find();
        if ($exists) {
            throw new \RuntimeException("租户编码 [{$code}] 已存在");
        }

        $now = date('Y-m-d H:i:s');

        Db::startTrans();
        try {
            // 1. 插入租户记录
            $tenantInsert = [
                'name'         => $name,
                'code'         => $code,
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone'=> $data['contact_phone'] ?? null,
                'contact_email'=> $data['contact_email'] ?? null,
                'domain'       => $data['domain'] ?? null,
                'sort'         => (int)($data['sort'] ?? 0),
                'package_id'   => isset($data['package_id']) ? (int)$data['package_id'] : null,
                'start_time'   => $data['start_time'] ?? $now,
                'end_time'     => $data['end_time'] ?? null,
                'status'       => 0,
                'description'  => $data['description'] ?? null,
                'uuid'         => $this->uuid(),
                'is_deleted'   => 0,
                'created_time' => $now,
                'updated_time' => $now,
            ];
            $tenantId = Db::name('platform_tenant')->insertGetId($tenantInsert);

            // 2. 创建租户管理员账号
            $adminUsername = $data['admin_username'] ?? 'admin';
            $adminUserId = Db::name('sys_user')->insertGetId([
                'tenant_id'     => $tenantId,
                'username'      => $adminUsername,
                'password'      => self::DEFAULT_PASSWORD_HASH,
                'name'          => ($name) . '管理员',
                'email'         => $data['contact_email'] ?? null,
                'mobile'        => $data['contact_phone'] ?? null,
                'gender'        => '0',
                'is_superuser'  => 1,
                'status'        => 0,
                'uuid'          => $this->uuid(),
                'is_deleted'    => 0,
                'created_time'  => $now,
                'updated_time'  => $now,
            ]);

            // 3. 创建租户默认角色
            $adminRoleId = Db::name('sys_role')->insertGetId([
                'tenant_id'    => $tenantId,
                'name'         => $name . '管理员',
                'code'         => strtoupper($code) . '_ADMIN',
                'order'        => 1,
                'status'       => 0,
                'data_scope'   => 1,
                'description'  => '租户管理员（自动创建）',
                'uuid'         => $this->uuid(),
                'is_deleted'   => 0,
                'created_time' => $now,
                'updated_time' => $now,
            ]);
            $staffRoleId = Db::name('sys_role')->insertGetId([
                'tenant_id'    => $tenantId,
                'name'         => $name . '员工',
                'code'         => strtoupper($code) . '_STAFF',
                'order'        => 2,
                'status'       => 0,
                'data_scope'   => 2,
                'description'  => '普通员工（自动创建）',
                'uuid'         => $this->uuid(),
                'is_deleted'   => 0,
                'created_time' => $now,
                'updated_time' => $now,
            ]);

            // 4. 绑定管理员 → 管理员角色
            Db::name('sys_user_roles')->insert([
                'user_id'  => $adminUserId,
                'role_id'  => $adminRoleId,
            ]);

            // 5. 若指定套餐，复制套餐菜单权限到管理员角色
            $packageId = $tenantInsert['package_id'];
            if ($packageId) {
                $this->copyPackageMenusToRole($packageId, $adminRoleId);
            }

            Db::commit();

            return [
                'tenant_id'      => $tenantId,
                'admin_user_id'  => $adminUserId,
                'admin_username' => $adminUsername,
                'admin_role_id'  => $adminRoleId,
                'staff_role_id'  => $staffRoleId,
            ];
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
    }

    /**
     * 禁用租户（冻结数据，不删除）
     * 禁用后该租户用户无法登录，已登录用户的 token 仍有效到过期
     */
    public function disableTenant(int $tenantId): void
    {
        Db::name('platform_tenant')
            ->where('id', $tenantId)
            ->update([
                'status'       => 1,
                'updated_time' => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * 启用租户
     */
    public function enableTenant(int $tenantId): void
    {
        Db::name('platform_tenant')
            ->where('id', $tenantId)
            ->update([
                'status'       => 0,
                'updated_time' => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * 为租户分配套餐
     * 同时更新 tf_platform_tenant.package_id 并复制菜单权限到租户管理员角色
     *
     * @param int $tenantId
     * @param int $packageId
     * @param bool $syncMenus 是否同步菜单权限到租户管理员角色（默认 true）
     */
    public function assignPackage(int $tenantId, int $packageId, bool $syncMenus = true): void
    {
        $package = Db::name('platform_package')
            ->where('id', $packageId)
            ->where('is_deleted', 0)
            ->find();
        if (!$package) {
            throw new \RuntimeException("套餐 [{$packageId}] 不存在");
        }

        Db::name('platform_tenant')
            ->where('id', $tenantId)
            ->update([
                'package_id'   => $packageId,
                'updated_time' => date('Y-m-d H:i:s'),
            ]);

        if ($syncMenus) {
            // 找到该租户的管理员角色（code 以 _ADMIN 结尾）
            $adminRole = Db::name('sys_role')
                ->where('tenant_id', $tenantId)
                ->where('code', 'like', '%_ADMIN')
                ->where('is_deleted', 0)
                ->find();
            if ($adminRole) {
                $this->copyPackageMenusToRole($packageId, (int)$adminRole['id']);
            }
        }
    }

    /**
     * 查询租户配额使用情况
     *
     * @return array {package, usage: {users, roles, depts}}
     */
    public function getQuotaUsage(int $tenantId): array
    {
        $tenant = Db::name('platform_tenant')->where('id', $tenantId)->find();
        $package = null;
        if ($tenant && $tenant['package_id']) {
            $package = Db::name('platform_package')
                ->where('id', $tenant['package_id'])
                ->find();
        }

        $userCount = Db::name('sys_user')->where('tenant_id', $tenantId)->where('is_deleted', 0)->count();
        $roleCount = Db::name('sys_role')->where('tenant_id', $tenantId)->where('is_deleted', 0)->count();
        $deptCount = Db::name('sys_dept')->where('tenant_id', $tenantId)->where('is_deleted', 0)->count();

        return [
            'package' => $package,
            'usage'   => [
                'users' => $userCount,
                'roles' => $roleCount,
                'depts' => $deptCount,
                'max_users' => $package ? (int)$package['max_users'] : null,
                'max_roles' => $package ? (int)$package['max_roles'] : null,
                'max_depts' => $package ? (int)$package['max_depts'] : null,
            ],
        ];
    }

    /**
     * 将套餐关联的菜单 ID 复制为角色的菜单权限（先清后插）
     */
    private function copyPackageMenusToRole(int $packageId, int $roleId): void
    {
        $menuIds = Db::name('platform_package_menu')
            ->where('package_id', $packageId)
            ->column('menu_id');

        // 先清空角色现有菜单
        Db::name('sys_role_menus')->where('role_id', $roleId)->delete();

        // 再插入套餐菜单
        if (!empty($menuIds)) {
            $rows = array_map(fn($mid) => ['role_id' => $roleId, 'menu_id' => $mid], $menuIds);
            Db::name('sys_role_menus')->insertAll($rows);
        }
    }

    /**
     * 生成 UUID v4
     */
    private function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
