<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;
use think\Response;

/**
 * 套餐管理控制器
 * 路径：/api/v1/platform/package/*
 * 对齐 FastapiAdmin 接口契约
 */
class PackageController
{
    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }

    private static function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private static function uuid(): string
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * GET /platform/package/list
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $page = max(1, (int)request()->param('page_no', 1));
        $size = max(1, min(100, (int)request()->param('page_size', 10)));
        $name = request()->param('name', '');
        $code = request()->param('code', '');
        $status = request()->param('status');

        $query = Db::name('platform_package')->where('is_deleted', 0);
        if ($name !== '' && $name !== null) $query->whereLike('name', "%{$name}%");
        if ($code !== '' && $code !== null) $query->whereLike('code', "%{$code}%");
        if ($status !== null && $status !== '') $query->where('status', (int)$status);

        $total = (clone $query)->count();
        $list = $query->order('sort', 'asc')->order('id', 'asc')->page($page, $size)->select()->toArray();

        return Result::success(['items' => $list, 'total' => $total, 'page_no' => $page, 'page_size' => $size]);
    }

    /**
     * GET /platform/package/detail/:id
     */
    public function detail(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = Db::name('platform_package')->where('id', $id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('套餐不存在');
        return Result::success($row);
    }

    /**
     * POST /platform/package/create
     */
    public function create(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $data = self::jsonBody();
        if (empty($data)) $data = request()->param();

        $data['uuid'] = $data['uuid'] ?? self::uuid();
        $data['sort'] = $data['sort'] ?? 0;
        $data['is_deleted'] = 0;
        $data['created_time'] = date('Y-m-d H:i:s');
        $data['updated_time'] = date('Y-m-d H:i:s');

        $id = Db::name('platform_package')->insertGetId($data);
        return Result::success(Db::name('platform_package')->find($id), '创建套餐成功');
    }

    /**
     * PUT /platform/package/update/:id
     */
    public function update(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        if (!Db::name('platform_package')->where('id', $id)->where('is_deleted', 0)->find()) return Result::error('套餐不存在');

        $data = self::jsonBody();
        if (empty($data)) $data = request()->param();
        unset($data['id']);
        $data['updated_time'] = date('Y-m-d H:i:s');

        Db::name('platform_package')->where('id', $id)->update($data);
        return Result::success(Db::name('platform_package')->find($id), '修改套餐成功');
    }

    /**
     * DELETE /platform/package/delete
     */
    public function delete(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $ids = request()->param('ids', []);
        if (empty($ids)) { $body = self::jsonBody(); $ids = is_array($body) ? $body : ($body['ids'] ?? []); }
        if (empty($ids)) return Result::error('请提供要删除的套餐ID列表');

        $now = date('Y-m-d H:i:s');
        Db::name('platform_package')->whereIn('id', $ids)->update(['is_deleted' => 1, 'deleted_time' => $now]);
        return Result::success(null, '删除套餐成功');
    }

    /**
     * PATCH /platform/package/status/batch
     */
    public function statusBatch(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $body = self::jsonBody();
        $ids = $body['ids'] ?? [];
        $status = $body['status'] ?? null;
        if (empty($ids)) return Result::error('请提供ID列表');

        Db::name('platform_package')->whereIn('id', $ids)->update(['status' => (int)$status, 'updated_time' => date('Y-m-d H:i:s')]);
        return Result::success(null, '批量修改状态成功');
    }

    /**
     * GET /platform/package/menus/:packageId
     * 获取套餐关联的菜单ID列表
     */
    public function menus(int $packageId): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $ids = Db::name('platform_package_menu')->where('package_id', $packageId)->column('menu_id');
        return Result::success($ids);
    }

    /**
     * POST /platform/package/menus/:packageId/set
     * 设置套餐菜单
     */
    public function setMenus(int $packageId): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $body = self::jsonBody();
        $menuIds = $body['menu_ids'] ?? [];
        if (!is_array($menuIds)) return Result::error('menu_ids 格式错误');

        // 先删后插
        Db::name('platform_package_menu')->where('package_id', $packageId)->delete();
        $rows = array_map(fn($mid) => ['package_id' => $packageId, 'menu_id' => $mid], $menuIds);
        if (!empty($rows)) Db::name('platform_package_menu')->insertAll($rows);

        return Result::success(null, '设置套餐菜单成功');
    }
}
