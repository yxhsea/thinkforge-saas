<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;
use think\Response;

/**
 * 邮件管理控制器
 * 路径：/api/v1/platform/email/*
 * 包含 SMTP 配置、邮件模板、发送日志 CRUD
 */
class EmailController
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

    private static function baseFields(): array
    {
        return ['uuid' => self::uuid(), 'is_deleted' => 0, 'created_time' => date('Y-m-d H:i:s'), 'updated_time' => date('Y-m-d H:i:s')];
    }

    // ══════════════════ SMTP 配置 ════════════════════

    public function configList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page = max(1, (int)request()->param('page_no', 1));
        $size = max(1, min(100, (int)request()->param('page_size', 10)));
        $name = request()->param('name', '');

        $query = Db::name('platform_email_config')->where('is_deleted', 0);
        if ($name !== '' && $name !== null) $query->whereLike('name', "%{$name}%");

        $total = (clone $query)->count();
        $list = $query->order('id', 'asc')->page($page, $size)->select()->toArray();
        return Result::success(['items' => $list, 'total' => $total, 'page_no' => $page, 'page_size' => $size]);
    }

    public function configDetail(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = Db::name('platform_email_config')->where('id', $id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('配置不存在');
        return Result::success($row);
    }

    public function configCreate(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $data = self::jsonBody() ?: request()->param();
        $data = array_merge($data, self::baseFields());
        $data['smtp_password'] = $data['smtp_password'] ?? '';

        $id = Db::name('platform_email_config')->insertGetId($data);
        return Result::success(Db::name('platform_email_config')->find($id), '创建成功');
    }

    public function configUpdate(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        if (!Db::name('platform_email_config')->where('id', $id)->where('is_deleted', 0)->find()) return Result::error('配置不存在');

        $data = self::jsonBody() ?: request()->param();
        unset($data['id']);
        if (empty($data['smtp_password'])) unset($data['smtp_password']);
        $data['updated_time'] = date('Y-m-d H:i:s');

        Db::name('platform_email_config')->where('id', $id)->update($data);
        return Result::success(Db::name('platform_email_config')->find($id), '更新成功');
    }

    public function configDelete(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $ids = self::jsonBody() ?: request()->param('ids', []);
        if (!is_array($ids)) $ids = [];
        if (empty($ids)) return Result::error('请提供 ID 列表');

        Db::name('platform_email_config')->whereIn('id', $ids)->update(['is_deleted' => 1, 'deleted_time' => date('Y-m-d H:i:s')]);
        return Result::success(null, '删除成功');
    }

    // ══════════════════ 邮件模板 ════════════════════

    public function templateList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page = max(1, (int)request()->param('page_no', 1));
        $size = max(1, min(100, (int)request()->param('page_size', 10)));
        $name = request()->param('name', '');
        $code = request()->param('template_code', '');

        $query = Db::name('platform_email_template')->where('is_deleted', 0);
        if ($name !== '' && $name !== null) $query->whereLike('name', "%{$name}%");
        if ($code !== '' && $code !== null) $query->whereLike('template_code', "%{$code}%");

        $total = (clone $query)->count();
        $list = $query->order('id', 'asc')->page($page, $size)->select()->toArray();
        return Result::success(['items' => $list, 'total' => $total, 'page_no' => $page, 'page_size' => $size]);
    }

    public function templateDetail(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $row = Db::name('platform_email_template')->where('id', $id)->where('is_deleted', 0)->find();
        if (!$row) return Result::error('模板不存在');
        return Result::success($row);
    }

    public function templateCreate(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $data = self::jsonBody() ?: request()->param();
        $data = array_merge($data, self::baseFields());

        $id = Db::name('platform_email_template')->insertGetId($data);
        return Result::success(Db::name('platform_email_template')->find($id), '创建成功');
    }

    public function templateUpdate(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        if (!Db::name('platform_email_template')->where('id', $id)->where('is_deleted', 0)->find()) return Result::error('模板不存在');

        $data = self::jsonBody() ?: request()->param();
        unset($data['id']);
        $data['updated_time'] = date('Y-m-d H:i:s');

        Db::name('platform_email_template')->where('id', $id)->update($data);
        return Result::success(Db::name('platform_email_template')->find($id), '更新成功');
    }

    public function templateDelete(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $ids = self::jsonBody() ?: request()->param('ids', []);
        if (!is_array($ids)) $ids = [];
        if (empty($ids)) return Result::error('请提供 ID 列表');

        Db::name('platform_email_template')->whereIn('id', $ids)->update(['is_deleted' => 1, 'deleted_time' => date('Y-m-d H:i:s')]);
        return Result::success(null, '删除成功');
    }

    // ══════════════════ 发送日志 ════════════════════

    public function logList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page = max(1, (int)request()->param('page_no', 1));
        $size = max(1, min(100, (int)request()->param('page_size', 10)));
        $toEmail = request()->param('to_email', '');
        $code = request()->param('template_code', '');
        $status = request()->param('status');

        $query = Db::name('platform_email_log')->where('is_deleted', 0);
        if ($toEmail !== '' && $toEmail !== null) $query->whereLike('to_email', "%{$toEmail}%");
        if ($code !== '' && $code !== null) $query->whereLike('template_code', "%{$code}%");
        if ($status !== null && $status !== '') $query->where('status', (int)$status);

        $total = (clone $query)->count();
        $list = $query->order('id', 'desc')->page($page, $size)->select()->toArray();
        return Result::success(['items' => $list, 'total' => $total, 'page_no' => $page, 'page_size' => $size]);
    }
}
