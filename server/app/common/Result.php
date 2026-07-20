<?php
declare(strict_types=1);

namespace app\common;

use think\Response;

/**
 * 统一响应封装 —— 对齐 FastApiAdmin ResponseSchema
 * { code, msg, data, status_code, success }
 * SUCCESS=0  ERROR=1  EXCEPTION=-1  UNAUTHORIZED=10403  TOKEN_EXPIRED=10401
 */
class Result
{
    public const SUCCESS = 0;
    public const ERROR = 1;
    public const EXCEPTION = -1;
    public const UNAUTHORIZED = 10403;
    public const TOKEN_EXPIRED = 10401;
    public const FORBIDDEN = 10404;

    public static function success(mixed $data = null, string $msg = '操作成功', int $code = self::SUCCESS): Response
    {
        return json([
            'code'        => $code,
            'msg'         => $msg,
            'data'        => $data,
            'status_code' => 200,
            'success'     => true,
        ]);
    }

    public static function error(string $msg = '请求错误', int $code = self::ERROR, int $httpStatus = 200, mixed $data = null): Response
    {
        return json([
            'code'        => $code,
            'msg'         => $msg,
            'data'        => $data,
            'status_code' => $httpStatus,
            'success'     => false,
        ], $httpStatus);
    }

    public static function unauthorized(string $msg = '未授权访问'): Response
    {
        return self::error($msg, self::UNAUTHORIZED, 401);
    }

    public static function tokenExpired(string $msg = '令牌已过期'): Response
    {
        return self::error($msg, self::TOKEN_EXPIRED, 401);
    }

    public static function forbidden(string $msg = '无权访问'): Response
    {
        return self::error($msg, self::FORBIDDEN, 403);
    }
}
