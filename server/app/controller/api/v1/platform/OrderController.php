<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;
use think\Response;

/**
 * 订单管理控制器 + 支付记录 + 退款
 * 路径：/api/v1/platform/order/* , /payment/* , /refund/*
 */
class OrderController
{
    private static function auth(): ?array { $t=preg_replace('/^Bearer\s+/i','',(string)request()->header('Authorization',''));return $t!==''?JwtUtil::decode($t):null; }
    private static function jsonBody(): array { $r=file_get_contents('php://input');$d=json_decode($r,true);return is_array($d)?$d:[]; }

    // ═══════════ 订单 ═══════════

    public function list(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page=max(1,(int)request()->param('page_no',1));
        $size=max(1,min(100,(int)request()->param('page_size',10)));
        $q=Db::name('platform_order')->where('is_deleted',0);
        if(($t=request()->param('order_type',''))) $q->where('order_type',$t);
        if(($s=request()->param('status'))!==null&&$s!=='') $q->where('status',(int)$s);
        $total=(clone $q)->count();
        $list=$q->order('id','desc')->page($page,$size)->select()->toArray();
        return Result::success(['items'=>$list,'total'=>$total,'page_no'=>$page,'page_size'=>$size]);
    }

    public function detail(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $r=Db::name('platform_order')->where('id',$id)->where('is_deleted',0)->find();
        if(!$r) return Result::error('订单不存在');
        return Result::success($r);
    }

    public function cancel(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $r=Db::name('platform_order')->where('id',$id)->find();
        if(!$r) return Result::error('订单不存在');
        if($r['status']!=0) return Result::error('仅待支付订单可取消');
        Db::name('platform_order')->where('id',$id)->update(['status'=>2,'updated_time'=>date('Y-m-d H:i:s')]);
        return Result::success(['message'=>'订单已取消']);
    }

    // ═══════════ 支付记录 ═══════════

    public function paymentList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page=max(1,(int)request()->param('page_no',1));
        $size=max(1,min(100,(int)request()->param('page_size',10)));
        $q=Db::name('platform_payment_record')->where('is_deleted',0);
        $total=(clone $q)->count();
        $list=$q->order('id','desc')->page($page,$size)->select()->toArray();
        return Result::success(['items'=>$list,'total'=>$total,'page_no'=>$page,'page_size'=>$size]);
    }

    // ═══════════ 退款 ═══════════

    public function refundList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $page=max(1,(int)request()->param('page_no',1));
        $size=max(1,min(100,(int)request()->param('page_size',10)));
        $q=Db::name('platform_refund')->where('is_deleted',0);
        if(($s=request()->param('status'))!==null&&$s!=='') $q->where('status',(int)$s);
        $total=(clone $q)->count();
        $list=$q->order('id','desc')->page($page,$size)->select()->toArray();
        return Result::success(['items'=>$list,'total'=>$total,'page_no'=>$page,'page_size'=>$size]);
    }

    public function refundApprove(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $r=Db::name('platform_refund')->where('id',$id)->find();
        if(!$r) return Result::error('退款记录不存在');
        if($r['status']!=1) return Result::error('仅可审核申请中的退款');
        Db::name('platform_refund')->where('id',$id)->update(['status'=>2,'review_time'=>date('Y-m-d H:i:s'),'updated_time'=>date('Y-m-d H:i:s')]);
        Db::name('platform_order')->where('id',$r['order_id'])->update(['status'=>3,'updated_time'=>date('Y-m-d H:i:s')]);
        return Result::success(['message'=>'退款已批准']);
    }

    public function refundReject(int $id): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $body=self::jsonBody();
        $r=Db::name('platform_refund')->where('id',$id)->find();
        if(!$r) return Result::error('退款记录不存在');
        if($r['status']!=1) return Result::error('仅可审核申请中的退款');
        Db::name('platform_refund')->where('id',$id)->update(['status'=>3,'reject_reason'=>$body['reject_reason']??'','review_time'=>date('Y-m-d H:i:s'),'updated_time'=>date('Y-m-d H:i:s')]);
        return Result::success(['message'=>'退款已驳回']);
    }
}
