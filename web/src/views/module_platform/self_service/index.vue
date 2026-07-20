<template>
  <div class="fa-full-height">
    <ElTabs v-model="activeTab" @tab-change="onTabChange">
      <!-- ─── 工作台 ─── -->
      <ElTabPane label="工作台" name="workspace">
        <ElScrollbar v-if="workspace" class="workspace-scroll" :view-style="{ paddingRight:'4px' }">
          <FaBasicBanner class="workspace-banner" :title="`${workspace.tenant.name}（${workspace.tenant.code}）`" :subtitle="workspace.package ? `${workspace.package.name} · ${workspace.package.period==='year'?'年付':'月付'} · 剩余 ${workspace.tenant.days_remaining} 天 · ${workspace.tenant.status_label}` : `暂无套餐 · 剩余 ${workspace.tenant.days_remaining} 天 · ${workspace.tenant.status_label}`" boxStyle="bg-theme/5!" titleColor="var(--fa-gray-900)" subtitleColor="var(--fa-gray-500)" :decoration="false" />
          <ElRow :gutter="16" class="workspace-section">
            <ElCol :xs="24" :sm="12" :md="6"><FaStatsCard icon="ri:user-line" iconStyle="bg-theme" boxStyle="bg-theme/10!" title="用户" :description="`上限 ${workspace.quota.max_users||'—'}`" :count="workspace.quota.current_users" textColor="var(--theme-color)" :showArrow="false" /></ElCol>
            <ElCol :xs="24" :sm="12" :md="6"><FaStatsCard icon="ri:shield-user-line" iconStyle="bg-success" boxStyle="bg-success/10!" title="角色" :description="`上限 ${workspace.quota.max_roles||'—'}`" :count="workspace.quota.current_roles" textColor="var(--el-color-success)" :showArrow="false" /></ElCol>
            <ElCol :xs="24" :sm="12" :md="6"><FaStatsCard icon="ri:organization-chart" iconStyle="bg-info" boxStyle="bg-info/10!" title="部门" :description="`上限 ${workspace.quota.max_depts||'—'}`" :count="workspace.quota.current_depts" textColor="var(--el-color-info)" :showArrow="false" /></ElCol>
            <ElCol :xs="24" :sm="12" :md="6"><FaStatsCard icon="ri:money-cny-box-line" iconStyle="bg-warning" boxStyle="bg-warning/10!" title="套餐价格" :description="workspace.package?`${workspace.package.period==='year'?'年付':'月付'}`:'—'" :count="workspace.package?+(workspace.package.price/100).toFixed(0):0" separator="," textColor="var(--el-color-warning)" :showArrow="false" /></ElCol>
          </ElRow>
          <ElRow :gutter="16" class="workspace-section">
            <ElCol :xs="24" :sm="8" :md="8"><FaProgressCard :percentage="workspace.quota.usage_percent.users" title="用户用量" color="var(--theme-color)" icon="ri:user-line" iconStyle="bg-theme/12 text-theme" /></ElCol>
            <ElCol :xs="24" :sm="8" :md="8"><FaProgressCard :percentage="workspace.quota.usage_percent.roles" title="角色用量" color="#67c23a" icon="ri:shield-user-line" iconStyle="bg-success/12 text-success" /></ElCol>
            <ElCol :xs="24" :sm="8" :md="8"><FaProgressCard :percentage="workspace.quota.usage_percent.depts" title="部门用量" color="#409EFF" icon="ri:organization-chart" iconStyle="bg-info/12 text-info" /></ElCol>
          </ElRow>
          <ElRow :gutter="16" class="workspace-section">
            <ElCol :span="24"><FaTimelineListCard :list="recentOrderTimeline" title="近期订单" :subtitle="`共 ${recentOrderTimeline.length} 条记录`" :maxCount="5" /></ElCol>
          </ElRow>
        </ElScrollbar>
        <div v-else-if="workspaceLoading" class="workspace-loading"><ElSkeleton :rows="10" animated /></div>
      </ElTabPane>

      <!-- ─── 选购套餐 ─── -->
      <ElTabPane label="选购套餐" name="packages">
        <div v-if="pkgs.length" class="pkg-grid">
          <div v-for="p in pkgs" :key="p.id" class="pkg-card" :class="{ 'pkg-current': p.is_current }">
            <div class="pkg-header"><h3>{{ p.name }}</h3><ElTag v-if="p.is_current" type="warning" size="small">当前套餐</ElTag></div>
            <div class="pkg-price"><span class="pkg-price-val">¥{{ (p.price/100).toFixed(2) }}</span><span class="pkg-price-unit">/{{ p.period==='year'?'年':'月' }}</span></div>
            <div class="pkg-specs">
              <div class="pkg-spec"><span>最大用户数</span><span>{{ p.max_users||'无限' }}</span></div>
              <div class="pkg-spec"><span>最大角色数</span><span>{{ p.max_roles||'无限' }}</span></div>
              <div class="pkg-spec"><span>最大部门数</span><span>{{ p.max_depts||'无限' }}</span></div>
              <div v-if="p.trial_days>0" class="pkg-spec"><span>试用天数</span><span>{{ p.trial_days }} 天</span></div>
            </div>
            <div class="pkg-actions">
              <ElButton v-for="a in p.available_actions" :key="a" :type="a==='upgrade'?'primary':'default'" @click="handleAction(a,p)">{{ {buy:'购买',renew:'续费',upgrade:'升级',downgrade:'降级'}[a]||a }}</ElButton>
            </div>
          </div>
        </div>
        <ElEmpty v-else description="暂无可用套餐" />
      </ElTabPane>

      <!-- ─── 我的订单 ─── -->
      <ElTabPane label="我的订单" name="orders">
        <ElCard class="fa-table-card">
          <FaTableHeader :loading="orderLoading" @refresh="getOrderData" />
          <FaTable :loading="orderLoading" :data="orderData" :columns="orderCols" :pagination="orderPgn" @pagination:size-change="handleOrderSize" @pagination:current-change="handleOrderPage" />
        </ElCard>
      </ElTabPane>
    </ElTabs>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from "vue";
import { useTable } from "@/hooks/core/useTable";
import FaStatsCard from "@/components/cards/fa-stats-card/index.vue";
import FaProgressCard from "@/components/cards/fa-progress-card/index.vue";
import FaTimelineListCard from "@/components/cards/fa-timeline-list-card/index.vue";
import FaBasicBanner from "@/components/banners/fa-basic-banner/index.vue";
import SelfServiceAPI, { type AvailablePackage, type SelfServiceOrderItem, type WorkspaceData } from "@/api/module_platform/self_service";
import { resolveStatusColumns } from "@utils";

defineOptions({ name: "SelfService" });
const activeTab = ref("workspace");

// ═══════ 工作台 ═══════
const workspace = ref<WorkspaceData|null>(null); const workspaceLoading = ref(false);

const recentOrderTimeline = computed(() => {
  if (!workspace.value?.recent_orders?.length) return [];
  return workspace.value.recent_orders.map(o => {
    const statusMap: Record<number,{label:string;color:string}> = {0:{label:"待支付",color:"rgb(230,162,60)"},1:{label:"已支付",color:"rgb(103,194,58)"},2:{label:"已取消",color:"rgb(144,147,153)"},3:{label:"已退款",color:"rgb(245,108,108)"}};
    const s = statusMap[o.status]||{label:"未知",color:"rgb(144,147,153)"};
    return { time:o.created_at||"—", status:s.color, content:`${o.order_no} - ¥${((o.amount||0)/100).toFixed(2)}`, code:s.label };
  });
});

async function loadWorkspace(){ workspaceLoading.value=true;try{const r=await SelfServiceAPI.getWorkspace();workspace.value=r.data.data}catch{}finally{workspaceLoading.value=false} }

// ═══════ 套餐 ═══════
const pkgs = ref<AvailablePackage[]>([]);
async function loadPackages(){ try{const r=await SelfServiceAPI.getAvailablePackages();const d=r.data.data as any;pkgs.value=d?.packages||[]}catch{} }

// ═══════ 订单 ═══════
const { columns:orderCols,data:orderData,loading:orderLoading,pagination:orderPgn,getData:getOrderData,handleSizeChange:handleOrderSize,handleCurrentChange:handleOrderPage } = useTable({
  core:{apiFn:SelfServiceAPI.listMyOrders,apiParams:{page_no:1,page_size:20},
    columnsFactory:resolveStatusColumns<SelfServiceOrderItem>(()=>[
      {type:"globalIndex",width:56,label:"序号"},{prop:"order_no",label:"订单号",minWidth:180,showOverflowTooltip:true},
      {prop:"order_type",label:"类型",width:80,formatter:(r:SelfServiceOrderItem)=>({new:'新购',renew:'续费',upgrade:'升级',downgrade:'降级'}as any)[r.order_type]||r.order_type},
      {prop:"amount",label:"金额",width:100,align:"right",formatter:(r:SelfServiceOrderItem)=>`¥${(r.amount/100).toFixed(2)}`},
      {prop:"status",label:"状态",width:80,status:{0:{type:"warning",text:"待支付"},1:{type:"success",text:"已支付"},2:{type:"info",text:"已取消"}}},
      {prop:"pay_method",label:"支付方式",width:90},{prop:"pay_time",label:"支付时间",width:150},{prop:"created_at",label:"创建时间",width:150},
    ]),
  },
});

// ═══════ 套餐操作 ═══════
async function handleAction(action: string, pkg: AvailablePackage) {
  try { await SelfServiceAPI.createOrder({ package_id: pkg.id, order_type: action as any }); } catch {}
}

function onTabChange(t: string|number) { if(t==="workspace") loadWorkspace(); else if(t==="packages") loadPackages(); else if(t==="orders") getOrderData(); }
loadWorkspace();
</script>

<style scoped lang="scss">
:deep(.el-tabs){display:flex;flex:1;flex-direction:column;min-height:0}
:deep(.el-tabs__content){flex:1;min-height:0;overflow:visible}
:deep(.el-tab-pane){display:flex;flex-direction:column;height:100%}
.workspace-scroll{flex:1;min-height:0}
.workspace-banner{margin-bottom:16px}
.workspace-section{margin-bottom:16px}
.workspace-loading{padding:24px}
.pkg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;overflow-y:auto;padding-right:4px}
/* ... rest unchanged */
.pkg-card{border:1px solid var(--el-border-color-light);border-radius:12px;padding:20px;transition:box-shadow .2s;&:hover{box-shadow:0 4px 12px rgba(0,0,0,.08)}&.pkg-current{border-color:var(--el-color-warning);background:var(--el-color-warning-light-9)}}
.pkg-header{display:flex;align-items:center;gap:8px;margin-bottom:12px;h3{margin:0;font-size:16px}}
.pkg-price{margin-bottom:16px;.pkg-price-val{font-size:28px;font-weight:700;color:var(--el-color-primary)}.pkg-price-unit{font-size:14px;color:var(--el-text-color-secondary)}}
.pkg-specs{border-top:1px solid var(--el-border-color-lighter);padding-top:12px;margin-bottom:16px}
.pkg-spec{display:flex;justify-content:space-between;padding:4px 0;font-size:13px;color:var(--el-text-color-regular)}
.pkg-actions{display:flex;gap:8px;flex-wrap:wrap}
</style>
