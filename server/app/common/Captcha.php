<?php
declare(strict_types=1);

namespace app\common;

use think\facade\Cache;

/**
 * 简易图形验证码 —— GD 生成 png，key 存 Redis 5min
 * 返回 { enable, key, img_base }（img_base 是 data:image/png;base64,xxx）
 */
class Captcha
{
    private const TTL = 300;
    private const CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const LEN = 4;

    public static function make(): array
    {
        $code = '';
        for ($i = 0; $i < self::LEN; $i++) {
            $code .= self::CHARS[random_int(0, strlen(self::CHARS) - 1)];
        }
        $key = 'captcha:' . bin2hex(random_bytes(8));
        Cache::store('redis')->set($key, strtoupper($code), self::TTL);

        $imgBase = self::render($code);

        return [
            'enable'   => false,  // 临时关闭验证码，前端会跳过校验
            'key'      => $key,
            'img_base' => $imgBase,
        ];
    }

    /**
     * 校验并消费
     */
    public static function verify(string $key, string $input): bool
    {
        if ($key === '' || $input === '') {
            return false;
        }
        $expect = Cache::store('redis')->get($key);
        Cache::store('redis')->delete($key);
        return $expect !== null && strtoupper($input) === strtoupper((string)$expect);
    }

    private static function render(string $code): string
    {
        $w = 120;
        $h = 40;
        $img = imagecreatetruecolor($w, $h);
        $bg  = imagecolorallocate($img, 245, 247, 251);
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);

        // 干扰线
        for ($i = 0; $i < 5; $i++) {
            $lc = imagecolorallocate($img, random_int(150, 210), random_int(150, 210), random_int(200, 240));
            imageline($img, random_int(0, $w), random_int(0, $h), random_int(0, $w), random_int(0, $h), $lc);
        }
        // 干扰点
        for ($i = 0; $i < 60; $i++) {
            $dc = imagecolorallocate($img, random_int(180, 230), random_int(180, 230), random_int(200, 240));
            imagesetpixel($img, random_int(0, $w), random_int(0, $h), $dc);
        }
        // 字符
        $len = strlen($code);
        for ($i = 0; $i < $len; $i++) {
            $tc = imagecolorallocate($img, random_int(30, 120), random_int(30, 100), random_int(80, 180));
            imagestring($img, 5, 12 + $i * 25, random_int(8, 16), $code[$i], $tc);
        }

        ob_start();
        imagepng($img);
        $data = (string)ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,' . base64_encode($data);
    }
}
