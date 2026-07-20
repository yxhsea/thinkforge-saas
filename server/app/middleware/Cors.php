<?php
declare(strict_types=1);

namespace app\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * CORS 中间件 —— 允许前端 dev server 跨域
 */
class Cors
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->header('Origin') ?: '*';

        if ($request->method(true) === 'OPTIONS') {
            $response = response('', 204);
        } else {
            $response = $next($request);
        }

        return $response
            ->header([
                'Access-Control-Allow-Origin'      => $origin,
                'Access-Control-Allow-Credentials' => 'true',
                'Access-Control-Allow-Methods'     => 'GET,POST,PUT,DELETE,PATCH,OPTIONS',
                'Access-Control-Allow-Headers'     => 'Content-Type, Authorization, X-Requested-With, Accept, Origin',
                'Access-Control-Max-Age'           => '86400',
            ]);
    }
}
