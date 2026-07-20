<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\common\JwtUtil;
use app\common\Result;
use think\facade\Db;
use think\Response;

/**
 * 租户工作台 / 自助服务中心
 */
class SelfServiceController
{
    private static function auth(): ?array { $t=preg_replace('/^Bearer\s+/i','',(string)request()->header('Authorization',''));return $t!==''?JwtUtil::decode($t):null; }
    private static function tenantId(): int { $p=self::auth(); return $p['tenant_id']??1; }

    public function workspace(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $tid = self::tenantId();
        $tenant = Db::name('platform_tenant')->where('id',$tid)->find();
        $pkg = $tenant['package_id'] ? Db::name('platform_package')->where('id',$tenant['package_id'])->find() : null;
        $users = Db::name('sys_user')->where('is_deleted',0)->count();
        $roles = Db::name('sys_role')->where('is_deleted',0)->count();
        $depts = Db::name('sys_dept')->where('is_deleted',0)->count();
        $maxU = $pkg['max_users']??0; $maxR = $pkg['max_roles']??0; $maxD = $pkg['max_depts']??0;

        $recent = Db::name('platform_order')->where('is_deleted',0)->where('tenant_id',$tid)->order('id','desc')->limit(5)->select()->toArray();
        $statusLabels = [0=>'正常',1=>'禁用',2=>'宽限期',3=>'暂停'];

        return Result::success([
            'tenant'=>['id'=>$tid,'name'=>$tenant['name']??'','code'=>$tenant['code']??'','status'=>(int)($tenant['status']??0),'status_label'=>$statusLabels[$tenant['status']??0]??'','start_time'=>$tenant['start_time']??null,'end_time'=>$tenant['end_time']??null,'days_remaining'=>$tenant['end_time']?max(0,(int)ceil((strtotime($tenant['end_time'])-time())/86400)):0],
            'package'=>$pkg?['id'=>$pkg['id'],'name'=>$pkg['name'],'price'=>(int)$pkg['price'],'period'=>$pkg['period']]:null,
            'quota'=>['max_users'=>(int)$maxU,'max_roles'=>(int)$maxR,'max_depts'=>(int)$maxD,'current_users'=>$users,'current_roles'=>$roles,'current_depts'=>$depts,'usage_percent'=>['users'=>$maxU?min(100,round($users/$maxU*100)):0,'roles'=>$maxR?min(100,round($roles/$maxR*100)):0,'depts'=>$maxD?min(100,round($depts/$maxD*100)):0]],
            'recent_orders'=>array_map(fn($o)=>['id'=>$o['id'],'order_no'=>$o['order_no'],'amount'=>(int)$o['amount'],'order_type'=>$o['order_type'],'status'=>(int)$o['status'],'created_at'=>$o['created_time']??null],$recent),
        ]);
    }

    public function orderList(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $tid=self::tenantId();$page=max(1,(int)request()->param('page_no',1));$size=min(100,max(1,(int)request()->param('page_size',10)));
        $q=Db::name('platform_order')->where('is_deleted',0)->where('tenant_id',$tid);
        $total=(clone $q)->count();
        $list=$q->order('id','desc')->page($page,$size)->select()->toArray();
        return Result::success(['items'=>array_map(fn($o)=>['id'=>$o['id'],'order_no'=>$o['order_no'],'package_name'=>'','order_type'=>$o['order_type'],'amount'=>(int)$o['amount'],'status'=>(int)$o['status'],'pay_method'=>$o['pay_method'],'pay_time'=>$o['pay_time'],'created_at'=>$o['created_time']],$list),'total'=>$total,'page_no'=>$page,'page_size'=>$size]);
    }

    public function packageAvailable(): Response
    {
        if (!self::auth()) return Result::unauthorized();
        $pkgs=Db::name('platform_package')->where('is_deleted',0)->where('status',0)->select()->toArray();
        $tid=self::tenantId();$tenant=Db::name('platform_tenant')->find($tid);$curId=$tenant['package_id']??0;
        $list=array_map(fn($p)=>['id'=>$p['id'],'name'=>$p['name'],'price'=>(int)$p['price'],'period'=>$p['period'],'trial_days'=>(int)$p['trial_days'],'max_users'=>(int)$p['max_users'],'max_roles'=>(int)$p['max_roles'],'max_depts'=>(int)$p['max_depts'],'max_storage_mb'=>(int)$p['max_storage_mb'],'description'=>$p['description'],'is_current'=>$p['id']==$curId,'available_actions'=>['buy','upgrade']],$pkgs);
        return Result::success(['packages'=>$list]);
    }
}
