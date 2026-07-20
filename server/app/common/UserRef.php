<?php
declare(strict_types=1);

namespace app\common;

use think\facade\Db;

/**
 * 用户引用批量解析工具
 *
 * 用于把 created_id / updated_id 等 int 字段批量转成 {id, name} 嵌套对象，
 * 避免 N+1 查询。所有 Controller 的 formatXxx() 都可以复用。
 */
class UserRef
{
    /**
     * 从一批行数据中提取 created_id/updated_id，批量查库，返回 id => name 映射
     *
     * @param iterable $rows 一组行数据（数组或模型对象皆可）
     * @param array $fields 需要提取的 id 字段名，默认 ['created_id','updated_id']
     * @return array<int,string> id => name
     */
    public static function collect(iterable $rows, array $fields = ['created_id', 'updated_id']): array
    {
        $ids = [];
        foreach ($rows as $r) {
            foreach ($fields as $f) {
                $v = is_array($r) ? ($r[$f] ?? null) : ($r->$f ?? null);
                if ($v) $ids[] = (int)$v;
            }
        }
        $ids = array_values(array_unique($ids));
        if (!$ids) return [];

        $map = [];
        $rows = Db::name('sys_user')->whereIn('id', $ids)->column('name', 'id');
        foreach ($rows as $id => $name) $map[(int)$id] = (string)$name;
        return $map;
    }

    /**
     * 单个 id → {id, name} 嵌套对象；找不到时返回 null
     */
    public static function object(?int $id, array $map): ?array
    {
        if (!$id) return null;
        return ['id' => $id, 'name' => (string)($map[$id] ?? '')];
    }
}
