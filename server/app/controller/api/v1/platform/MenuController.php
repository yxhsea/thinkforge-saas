<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use app\model\Menu;
use think\Response;

/**
 * 菜单控制器
 * 路径：/api/v1/platform/menu/*
 * 前端契约：web/src/api/module_platform/menu.ts
 */
class MenuController
{
    /** 允许写入 Menu 表的字段白名单 */
    private const FIELDS = [
        'name', 'type', 'icon', 'order', 'permission',
        'route_name', 'route_path', 'component_path', 'redirect',
        'parent_id', 'keep_alive', 'hidden', 'always_show', 'title',
        'params', 'affix', 'client', 'link', 'is_iframe', 'is_hide_tab',
        'active_path', 'show_badge', 'show_text_badge', 'scope',
        'status', 'description',
    ];

    /**
     * GET /platform/menu/tree
     */
    public function tree(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $q = request()->get();
        $query = Menu::where('is_deleted', 0);

        // 前端字段 menu_client → DB 字段 client
        $client = (string)($q['menu_client'] ?? $q['client'] ?? '');
        if ($client !== '') $query = $query->where('client', $client);

        foreach (['status', 'type', 'scope'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->where($k, $q[$k]);
            }
        }
        foreach (['name', 'permission', 'route_path', 'component_path', 'description'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }

        $flat = $query->order('order', 'asc')->select()->toArray();
        $flat = self::fillParentName($flat);
        
        return Result::success(self::buildTree($flat));
    }

    /** 回填 parent_name（供前端父级菜单显示） */
    private static function fillParentName(array $rows): array
    {
        $nameMap = [];
        // 优先用当前查询集内的映射
        foreach ($rows as $r) $nameMap[(int)$r['id']] = (string)($r['title'] ?: $r['name'] ?? '');
        // 补上父节点可能不在结果集中的情况（跨筛选）
        $missing = [];
        foreach ($rows as $r) {
            $pid = $r['parent_id'] !== null ? (int)$r['parent_id'] : 0;
            if ($pid && !isset($nameMap[$pid])) $missing[] = $pid;
        }
        if ($missing) {
            $extra = Menu::whereIn('id', array_unique($missing))
                ->column('title,name,id', 'id');
            foreach ($extra as $id => $r) {
                $nameMap[(int)$id] = (string)($r['title'] ?: $r['name'] ?? '');
            }
        }
        foreach ($rows as &$r) {
            $pid = $r['parent_id'] !== null ? (int)$r['parent_id'] : 0;
            $r['parent_name'] = $pid && isset($nameMap[$pid]) ? $nameMap[$pid] : '';
        }
        return $rows;
    }

    /**
     * POST /platform/menu/list
     * 平铺分页列表（前端表格需要）
     */
    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $pageNo   = max(1, (int)($data['page_no'] ?? $data['pageNo'] ?? 1));
        $pageSize = max(1, min(500, (int)($data['page_size'] ?? $data['pageSize'] ?? 20)));

        $q = $data;
        $query = Menu::where('is_deleted', 0);

        $client = (string)($q['menu_client'] ?? $q['client'] ?? '');
        if ($client !== '') $query = $query->where('client', $client);

        foreach (['status', 'type', 'scope', 'parent_id'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->where($k, $q[$k]);
            }
        }
        foreach (['name', 'permission', 'route_path', 'title'] as $k) {
            if (isset($q[$k]) && $q[$k] !== '') {
                $query = $query->whereLike($k, '%' . $q[$k] . '%');
            }
        }

        $total = $query->count();
        $items = $query->order('order', 'asc')
            ->order('id', 'asc')
            ->limit(($pageNo - 1) * $pageSize, $pageSize)
            ->select()
            ->toArray();
        $items = self::fillParentName($items);

        return Result::success([
            'items'     => $items,
            'total'     => $total,
            'page_no'   => $pageNo,
            'page_size' => $pageSize,
            'has_next'  => $pageNo * $pageSize < $total,
        ]);
    }

    /**
     * GET /platform/menu/detail/:id
     */
    public function detail($id): Response
    {
        if (!self::auth()) return Result::unauthorized();

        $menu = Menu::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$menu) return Result::error('菜单不存在');

        return Result::success($menu->toArray());
    }

    /**
     * POST /platform/menu/create
     */
    public function create(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        if (!$data) return Result::error('参数不能为空');
        if (empty($data['name'])) return Result::error('菜单名称不能为空');

        $row = self::pickFields($data);
        $row['uuid'] = self::uuid();

        $menu = Menu::create($row);
        return Result::success(['id' => $menu->id]);
    }

    /**
     * PUT /platform/menu/update/{id}
     */
    public function update($id): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $menu = Menu::where('id', (int)$id)->where('is_deleted', 0)->find();
        if (!$menu) return Result::error('菜单不存在');

        $data = json_decode(request()->getContent(), true) ?: request()->put();
        if (!$data) return Result::error('参数不能为空');

        if (isset($data['parent_id']) && (int)$data['parent_id'] === (int)$id) {
            return Result::error('父菜单不能是自身');
        }

        $row = self::pickFields($data);
        $menu->save($row);

        return Result::success();
    }

    /**
     * DELETE /platform/menu/delete  body: [1,2,3]
     */
    public function delete(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $raw = request()->getContent();
        $decoded = json_decode($raw, true);
        $ids = is_array($decoded) ? $decoded : request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)$ids)));
        if (!$ids) return Result::error('参数错误：ids 不能为空');

        // 递归收集所有子节点，父子一并软删
        $allIds = self::collectDescendants($ids);

        Menu::whereIn('id', $allIds)->update([
            'is_deleted'   => 1,
            'deleted_time' => date('Y-m-d H:i:s'),
        ]);

        return Result::success(['deleted' => count($allIds)]);
    }

    /**
     * PATCH /platform/menu/status/batch  body: {ids:[], status:0|1}
     */
    public function statusBatch(): Response
    {
        $payload = self::auth();
        if (!$payload) return Result::unauthorized();

        $data = json_decode(request()->getContent(), true) ?: request()->post();
        $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
        $status = (int)($data['status'] ?? 0);
        if (!$ids) return Result::error('参数错误');

        Menu::whereIn('id', $ids)->update([
            'status' => $status,
        ]);

        return Result::success(['updated' => count($ids)]);
    }

    // ==================== 辅助方法 ====================

    /** 扁平数组 → parent_id 树 */
    private static function buildTree(array $flat, ?int $parentId = null): array
    {
        $tree = [];
        foreach ($flat as $item) {
            $itemParent = $item['parent_id'] !== null ? (int)$item['parent_id'] : null;
            if ($itemParent === $parentId) {
                $children = self::buildTree($flat, (int)$item['id']);
                if (!empty($children)) $item['children'] = $children;
                $tree[] = $item;
            }
        }
        return $tree;
    }

    /** 收集 id 及其所有后代节点（防止孤儿菜单） */
    private static function collectDescendants(array $ids): array
    {
        $result = $ids;
        $queue = $ids;
        while ($queue) {
            $children = Menu::whereIn('parent_id', $queue)
                ->where('is_deleted', 0)
                ->column('id');
            if (!$children) break;
            $result = array_merge($result, $children);
            $queue = $children;
        }
        return array_values(array_unique(array_map('intval', $result)));
    }

    /** 请求数据 → 白名单字段（过滤前端多余字段） */
    private static function pickFields(array $data): array
    {
        $row = [];
        foreach (self::FIELDS as $f) {
            if (array_key_exists($f, $data)) {
                $val = $data[$f];
                // 布尔字段规范化
                if (in_array($f, ['hidden','keep_alive','always_show','affix','is_iframe','is_hide_tab','show_badge'], true)) {
                    $val = (bool)$val;
                }
                // parent_id 允许 null（顶级菜单）
                if ($f === 'parent_id' && ($val === '' || $val === 0)) $val = null;
                $row[$f] = $val;
            }
        }
        return $row;
    }

    /** 简易 UUID */
    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /** 认证：Authorization: Bearer *** */
    private static function auth(): ?array
    {
        $auth = (string)request()->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
