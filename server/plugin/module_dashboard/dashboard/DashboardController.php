<?php
declare(strict_types=1);

namespace plugin\module_dashboard\dashboard;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;

/**
 * 数据大屏控制器
 * 路径: /api/v1/dashboard/*
 */
class DashboardController extends BaseController
{
    /**
     * GET /dashboard/overview
     * 大屏概览数据
     */
    public function overview(): \think\Response
    {
        if (!$this->getAuth()) return Result::unauthorized();

        // 返回大屏概览数据（当前为 Mock）
        return Result::success([
            'stats' => [
                ['label' => '总订单', 'value' => '12,856', 'change' => '3.2%', 'up' => true, 'color' => 'blue'],
                ['label' => '总营收', 'value' => '¥856,432', 'change' => '5.1%', 'up' => true, 'color' => 'green'],
                ['label' => '在线用户', 'value' => '3,261', 'change' => '1.8%', 'up' => true, 'color' => 'cyan'],
                ['label' => '转化率', 'value' => '4.52%', 'change' => '0.3%', 'up' => false, 'color' => 'orange'],
                ['label' => '退款率', 'value' => '1.23%', 'change' => '0.1%', 'up' => false, 'color' => 'red'],
                ['label' => '满意度', 'value' => '96.8%', 'change' => '0.5%', 'up' => true, 'color' => 'purple'],
            ],
            'update_time' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * GET /dashboard/sales/trend
     * 销售趋势
     */
    public function salesTrend(): \think\Response
    {
        if (!$this->getAuth()) return Result::unauthorized();

        $days = ['周一', '周二', '周三', '周四', '周五', '周六', '周日'];
        return Result::success([
            'categories' => $days,
            'series' => [
                ['name' => '本周', 'data' => [120, 200, 150, 80, 70, 110, 130]],
                ['name' => '上周', 'data' => [90, 150, 120, 60, 50, 90, 100]],
            ],
        ]);
    }

    /**
     * GET /dashboard/realtime
     * 实时数据
     */
    public function realtime(): \think\Response
    {
        if (!$this->getAuth()) return Result::unauthorized();

        return Result::success([
            'online_users' => random_int(2000, 5000),
            'today_orders' => random_int(100, 500),
            'today_revenue' => random_int(10000, 50000),
            'server_load' => round(mt_rand(2000, 8000) / 100, 1),
            'timestamp' => time(),
        ]);
    }

    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}
