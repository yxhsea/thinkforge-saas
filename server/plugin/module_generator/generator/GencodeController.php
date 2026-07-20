<?php
declare(strict_types=1);

namespace plugin\module_generator\generator;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\GenTable;
use app\model\GenTableColumn;
use think\facade\Db;

/**
 * 代码生成控制器
 * 路径: /api/v1/generator/gencode/*
 */
class GencodeController extends BaseController
{
    /**
     * GET /generator/gencode/list
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $tableName = $this->request->get('table_name');
        $tableComment = $this->request->get('table_comment');

        $query = GenTable::where('is_deleted', 0);

        if ($tableName) {
            $query->whereLike('table_name', '%' . $tableName . '%');
        }
        if ($tableComment) {
            $query->whereLike('table_comment', '%' . $tableComment . '%');
        }

        $list = $query->order('id', 'desc')
            ->with(['columns'])
            ->paginate([
                'page' => $pageNo,
                'list_rows' => $pageSize,
            ]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = $this->formatGenTable($item);
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * GET /generator/gencode/db/list
     */
    public function dbList(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 10);
        $tableName = $this->request->get('table_name');

        try {
            $tables = Db::query('SHOW TABLE STATUS');
            $allItems = [];
            foreach ($tables as $table) {
                $name = $table['Name'] ?? '';
                $comment = $table['Comment'] ?? '';
                if ($tableName && stripos($name, $tableName) === false) {
                    continue;
                }
                $allItems[] = [
                    'table_name' => $name,
                    'table_comment' => $comment,
                    'table_type' => $table['Engine'] ?? '',
                    'database_name' => 'thinkforge_pro',
                ];
            }

            $total = count($allItems);
            $offset = ($pageNo - 1) * $pageSize;
            $items = array_slice($allItems, $offset, $pageSize);

            return Result::success([
                'items' => $items,
                'total' => $total,
                'page_no' => $pageNo,
                'page_size' => $pageSize,
            ], '');
        } catch (\Exception $e) {
            return Result::error('查询失败: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /generator/gencode/import
     */
    public function import(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tableNames = json_decode($this->request->getContent(), true) ?: [];

        foreach ($tableNames as $tableName) {
            $columns = Db::query('SHOW FULL COLUMNS FROM `' . $tableName . '`');
            $tableComment = Db::query("SELECT TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'thinkforge_pro' AND TABLE_NAME = ?", [$tableName]);
            $comment = $tableComment[0]['TABLE_COMMENT'] ?? '';

            $genTable = new GenTable();
            $genTable->table_name = $tableName;
            $genTable->table_comment = $comment;
            $genTable->class_name = $this->toCamelCase($tableName);
            $genTable->package_name = 'module_generator';
            $genTable->module_name = str_replace('tf_', '', $tableName);
            $genTable->business_name = str_replace('tf_', '', $tableName);
            $genTable->function_name = $comment ?: $tableName;
            $genTable->status = 0;
            $genTable->is_deleted = 0;
            $genTable->uuid = $this->genUuid();
            $genTable->tenant_id = $auth['tenant_id'] ?? 1;
            $genTable->save();

            $sort = 0;
            foreach ($columns as $col) {
                $field = $col['Field'];
                $type = $col['Type'];
                $null = $col['Null'] === 'YES';
                $key = $col['Key'];
                $default = $col['Default'];
                $extra = $col['Extra'];
                $colComment = $col['Comment'] ?? '';

                $genCol = new GenTableColumn();
                $genCol->table_id = $genTable->id;
                $genCol->column_name = $field;
                $genCol->column_comment = $colComment;
                $genCol->column_type = $type;
                $genCol->is_pk = $key === 'PRI';
                $genCol->is_increment = stripos($extra, 'auto_increment') !== false;
                $genCol->is_nullable = $null;
                $genCol->sort = $sort++;
                $genCol->is_deleted = 0;
                $genCol->uuid = $this->genUuid();
                $genCol->tenant_id = $auth['tenant_id'] ?? 1;
                $genCol->save();
            }
        }

        return Result::success(true, '导入表结构成功');
    }

    /**
     * GET /generator/gencode/detail/:table_id
     */
    public function detail($tableId): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $table = GenTable::where('id', (int) $tableId)->where('is_deleted', 0)->with(['columns'])->find();
        if (!$table) {
            return Result::error('表不存在', 404);
        }

        return Result::success($this->formatGenTable($table), '');
    }

    /**
     * POST /generator/gencode/create
     */
    public function create(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        return Result::success(true, '创建表结构功能(骨架)');
    }

    /**
     * PUT /generator/gencode/update/:table_id
     */
    public function update($tableId): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $body = json_decode($this->request->getContent(), true) ?: [];
        $table = GenTable::where('id', (int) $tableId)->where('is_deleted', 0)->find();
        if (!$table) return Result::error('表不存在', 404);

        if (isset($body['table_comment'])) $table->table_comment = $body['table_comment'];
        if (isset($body['class_name'])) $table->class_name = $body['class_name'];
        if (isset($body['package_name'])) $table->package_name = $body['package_name'];
        if (isset($body['module_name'])) $table->module_name = $body['module_name'];
        if (isset($body['business_name'])) $table->business_name = $body['business_name'];
        if (isset($body['function_name'])) $table->function_name = $body['function_name'];
        if (isset($body['description'])) $table->description = $body['description'];
        $table->save();

        return Result::success($this->formatGenTable($table), '编辑成功');
    }

    /**
     * DELETE /generator/gencode/delete
     */
    public function delete(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();
        return Result::success(true, '删除功能(骨架)');
    }

    /**
     * PATCH /generator/gencode/batch/output
     */
    public function batchOutput(): \think\Response
    {
        return Result::success(true, '批量生成代码(骨架)');
    }

    /**
     * POST /generator/gencode/output/:table_name
     */
    public function output($tableName): \think\Response
    {
        return Result::success(true, '生成代码(骨架)');
    }

    /**
     * GET /generator/gencode/preview/:table_id
     */
    public function preview($tableId): \think\Response
    {
        return Result::success([], '预览代码(骨架)');
    }

    /**
     * POST /generator/gencode/sync_db/:table_name
     */
    public function syncDb($tableName): \think\Response
    {
        return Result::success(true, '同步数据库(骨架)');
    }

    /**
     * GET /generator/gencode/sync_db/preview/:table_name
     */
    public function syncDbPreview($tableName): \think\Response
    {
        return Result::success([], '同步预览(骨架)');
    }

    private function formatGenTable($table): array
    {
        $columns = [];
        foreach ($table->columns ?? [] as $col) {
            $columns[] = [
                'id' => $col->id,
                'column_name' => $col->column_name,
                'column_comment' => $col->column_comment,
                'column_type' => $col->column_type,
                'is_pk' => (bool) $col->is_pk,
                'is_increment' => (bool) $col->is_increment,
                'is_nullable' => (bool) $col->is_nullable,
                'sort' => $col->sort,
                'html_type' => $col->html_type,
                'dict_type' => $col->dict_type,
                'is_insert' => (bool) ($col->is_insert ?? true),
                'is_edit' => (bool) ($col->is_edit ?? true),
                'is_list' => (bool) ($col->is_list ?? true),
                'is_query' => (bool) ($col->is_query ?? false),
                'query_type' => $col->query_type,
            ];
        }

        return [
            'id' => $table->id,
            'table_name' => $table->table_name,
            'table_comment' => $table->table_comment,
            'class_name' => $table->class_name,
            'package_name' => $table->package_name,
            'module_name' => $table->module_name,
            'business_name' => $table->business_name,
            'function_name' => $table->function_name,
            'description' => $table->description,
            'status' => $table->status ?? 0,
            'columns' => $columns,
            'created_time' => $table->created_time,
            'updated_time' => $table->updated_time,
        ];
    }

    private function toCamelCase(string $str): string
    {
        $str = str_replace(['tf_', '_'], ['', ' '], $str);
        return str_replace(' ', '', ucwords($str));
    }

    private function genUuid(): string
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff));
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
