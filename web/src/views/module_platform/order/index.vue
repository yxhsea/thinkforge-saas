<template>
  <div class="fa-full-height">
    <ElTabs v-model="activeTab" @tab-change="onTabChange">
      <ElTabPane label="订单列表" name="orders">
        <div class="tab-content">
          <FaSearchBar v-show="orderShowSearch" v-model="orderSearch" :items="orderSearchItems" :show-expand="true" :show-reset="true" :show-search="true" :default-expanded="false" include-audit @search="onOrderSearch" @reset="onOrderReset" />
          <ElCard class="fa-table-card" :style="{ 'margin-top': orderShowSearch ? '12px' : '0' }">
            <FaTableHeader v-model:columns="orderColChecks" v-model:showSearchBar="orderShowSearch" :loading="orderLoading" @refresh="getOrderData" />
            <FaTable ref="orderTable" :loading="orderLoading" :data="orderData" :columns="orderCols" :pagination="orderPgn" @pagination:size-change="handleOrderSize" @pagination:current-change="handleOrderPage" />
          </ElCard>
        </div>
      </ElTabPane>
      <ElTabPane label="支付记录" name="payments">
        <div class="tab-content">
          <ElCard class="fa-table-card">
            <FaTableHeader :loading="payLoading" @refresh="getPayData" />
            <FaTable :loading="payLoading" :data="payData" :columns="payCols" :pagination="payPgn" @pagination:size-change="handlePaySize" @pagination:current-change="handlePayPage" />
          </ElCard>
        </div>
      </ElTabPane>
      <ElTabPane label="退款审核" name="refunds">
        <div class="tab-content">
          <FaSearchBar v-show="refundShowSearch" v-model="refundSearch" :items="refundSearchItems" :show-expand="true" :show-reset="true" :show-search="true" :default-expanded="false" @search="onRefundSearch" @reset="onRefundReset" />
          <ElCard class="fa-table-card" :style="{ 'margin-top': refundShowSearch ? '12px' : '0' }">
            <FaTableHeader v-model:columns="refundColChecks" v-model:showSearchBar="refundShowSearch" :loading="refundLoading" @refresh="getRefundData" />
            <FaTable :loading="refundLoading" :data="refundData" :columns="refundCols" :pagination="refundPgn" @pagination:size-change="handleRefundSize" @pagination:current-change="handleRefundPage" />
          </ElCard>
        </div>
      </ElTabPane>
    </ElTabs>

    <FaDialog v-model="detailVisible" title="订单详情" width="560px" :show-footer="false">
      <FaDescriptions v-if="orderDetail" :column="2" border :items="detailItems" :data="orderDetail" />
    </FaDialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed } from "vue";
import { ElMessageBox } from "element-plus";
import { useTable } from "@/hooks/core/useTable";
import { useAuth } from "@/hooks/core/useAuth";
import OrderAPI from "@/api/module_platform/order";
import type { OrderTable, PaymentRecordTable, RefundTable } from "@/api/module_platform/order";
import type { SearchFormItem } from "@/components/forms/fa-search-bar/index.vue";
import { renderTableOperationCell, type TableOperationAction, resolveStatusColumns } from "@utils";

defineOptions({ name: "Order" });
const { hasAuth } = useAuth();
const activeTab = ref("orders");

function orderTypeLabel(t: string) { const m: Record<string,string>={new:"新购",renew:"续费",upgrade:"升级",downgrade:"降级",plugin:"插件"}; return m[t]||t; }
function payMethodLabel(m: string) { const mp: Record<string,string>={alipay:"支付宝",wxpay:"微信支付"}; return mp[m]||m; }
function refundStatusLabel(s: number) { const m: Record<number,string>={1:"申请中",2:"已退款",3:"已驳回",4:"已取消"}; return m[s]||String(s); }

// ═══════ 订单 ═══════
const orderSearch = ref<{ status?: number; order_type?: string }>({});
const orderShowSearch = ref(true);
const orderSearchItems = computed<SearchFormItem[]>(() => [
  { label:"状态",key:"status",type:"select",props:{placeholder:"请选择",options:[{label:"待支付",value:0},{label:"已支付",value:1},{label:"已取消",value:2},{label:"已退款",value:3}],clearable:true},span:6 },
  { label:"类型",key:"order_type",type:"select",props:{placeholder:"请选择",options:[{label:"新购",value:"new"},{label:"续费",value:"renew"},{label:"升级",value:"upgrade"},{label:"降级",value:"downgrade"}],clearable:true},span:6 },
]);

function buildOrderRowActions(row: OrderTable): TableOperationAction[] {
  const actions: TableOperationAction[] = [
    { key:"detail",label:"详情",artType:"view",perm:"module_platform:order:query",run:()=>showOrderDetail(row) },
  ];
  if (row.status === 0) actions.push({ key:"cancel",label:"取消",artType:"delete",perm:"module_platform:order:update",run:()=>cancelOrder(row.id) });
  return actions.filter(a=>a.perm!=null&&hasAuth(a.perm!));
}

const { columns:orderCols,columnChecks:orderColChecks,data:orderData,loading:orderLoading,pagination:orderPgn,getData:getOrderData,replaceSearchParams:replaceOrderParams,resetSearchParams:resetOrderParams,handleSizeChange:handleOrderSize,handleCurrentChange:handleOrderPage } = useTable({
  core:{apiFn:OrderAPI.listOrders,apiParams:{page_no:1,page_size:10},
    columnsFactory:resolveStatusColumns<OrderTable>(()=>[
      {type:"globalIndex",width:56,label:"序号"},{prop:"order_no",label:"订单号",minWidth:180,showOverflowTooltip:true},
      {prop:"order_type",label:"类型",width:80,formatter:(r:OrderTable)=>orderTypeLabel(r.order_type)},
      {prop:"amount",label:"金额",width:100,align:"right",formatter:(r:OrderTable)=>`¥${(r.amount/100).toFixed(2)}`},
      {prop:"status",label:"状态",width:80,status:{0:{type:"warning",text:"待支付"},1:{type:"success",text:"已支付"},2:{type:"info",text:"已取消"},3:{type:"primary",text:"已退款"}}},
      {prop:"pay_method",label:"支付方式",width:90,formatter:(r:OrderTable)=>payMethodLabel(r.pay_method||"")},
      {prop:"created_time",label:"创建时间",width:150,showOverflowTooltip:true},
      {prop:"operation",label:"操作",width:160,fixed:"right",align:"center",formatter:(r:OrderTable)=>renderTableOperationCell(buildOrderRowActions(r))},
    ]),
  },
});

const detailVisible = ref(false); const orderDetail = ref<OrderTable|null>(null);
const detailItems = [ {label:"订单号",prop:"order_no"},{label:"类型",prop:"order_type",formatter:(r:OrderTable)=>orderTypeLabel(r.order_type)},{label:"金额",prop:"amount",formatter:(r:OrderTable)=>`¥${(r.amount/100).toFixed(2)}`},{label:"状态",prop:"status",tag:{map:{0:{type:"warning",text:"待支付"},1:{type:"success",text:"已支付"},2:{type:"info",text:"已取消"},3:{type:"primary",text:"已退款"}}}},{label:"支付方式",prop:"pay_method",formatter:(r:OrderTable)=>payMethodLabel(r.pay_method||"")},{label:"购买周期",prop:"period_count"},{label:"支付时间",prop:"pay_time"},{label:"过期时间",prop:"expire_time"},{label:"创建时间",prop:"created_time"},{label:"描述",prop:"description",span:2},];

async function showOrderDetail(row: OrderTable) { const r=await OrderAPI.detailOrder(row.id); orderDetail.value=r.data.data; detailVisible.value=true; }
async function cancelOrder(id: number) { try{await ElMessageBox.confirm("确定取消该订单？","提示");await OrderAPI.cancelOrder(id);getOrderData();}catch{} }

function onOrderSearch(p:any){replaceOrderParams({status:p.status,order_type:p.order_type}as any);getOrderData();}
function onOrderReset(){orderSearch.value={};resetOrderParams();}

// ═══════ 支付记录 ═══════
const { columns:payCols,data:payData,loading:payLoading,pagination:payPgn,getData:getPayData,handleSizeChange:handlePaySize,handleCurrentChange:handlePayPage } = useTable({
  core:{apiFn:OrderAPI.listPaymentRecords,apiParams:{page_no:1,page_size:10},
    columnsFactory:resolveStatusColumns<PaymentRecordTable>(()=>[
      {type:"globalIndex",width:56,label:"序号"},{prop:"order_id",label:"订单ID",width:80},
      {prop:"transaction_id",label:"交易号",minWidth:200,showOverflowTooltip:true},
      {prop:"pay_method",label:"支付方式",width:90,formatter:(r:PaymentRecordTable)=>payMethodLabel(r.pay_method)},
      {prop:"amount",label:"金额",width:100,align:"right",formatter:(r:PaymentRecordTable)=>`¥${(r.amount/100).toFixed(2)}`},
      {prop:"status",label:"状态",width:80,status:{0:{type:"warning",text:"处理中"},1:{type:"success",text:"成功"},2:{type:"danger",text:"失败"}}},
      {prop:"pay_time",label:"支付时间",width:150},{prop:"created_time",label:"创建时间",width:150},
    ]),
  },
});

// ═══════ 退款 ═══════
const refundSearch = ref<{ status?: number }>({});
const refundShowSearch = ref(true);
const refundSearchItems = computed<SearchFormItem[]>(() => [
  { label:"状态",key:"status",type:"select",props:{placeholder:"请选择",options:[{label:"申请中",value:1},{label:"已退款",value:2},{label:"已驳回",value:3},{label:"已取消",value:4}],clearable:true},span:6 },
]);

function buildRefundRowActions(row: RefundTable): TableOperationAction[] {
  const actions: TableOperationAction[] = [];
  if (row.status===1) {
    actions.push({ key:"approve",label:"批准",artType:"edit",icon:"ri:checkbox-circle-line",perm:"module_platform:order:update",run:()=>approveRefund(row.id) });
    actions.push({ key:"reject",label:"驳回",artType:"delete",icon:"ri:close-circle-line",perm:"module_platform:order:update",run:()=>rejectRefund(row.id) });
  }
  return actions.filter(a=>a.perm!=null&&hasAuth(a.perm!));
}

const { columns:refundCols,columnChecks:refundColChecks,data:refundData,loading:refundLoading,pagination:refundPgn,getData:getRefundData,replaceSearchParams:replaceRefundParams,resetSearchParams:resetRefundParams,handleSizeChange:handleRefundSize,handleCurrentChange:handleRefundPage } = useTable({
  core:{apiFn:OrderAPI.listRefunds,apiParams:{page_no:1,page_size:10},
    columnsFactory:resolveStatusColumns<RefundTable>(()=>[
      {type:"globalIndex",width:56,label:"序号"},{prop:"refund_no",label:"退款单号",minWidth:180,showOverflowTooltip:true},
      {prop:"order_id",label:"订单ID",width:80},
      {prop:"amount",label:"退款金额",width:100,align:"right",formatter:(r:RefundTable)=>`¥${(r.amount/100).toFixed(2)}`},
      {prop:"status",label:"状态",width:80,formatter:(r:RefundTable)=>refundStatusLabel(r.status),status:{1:{type:"warning",text:"申请中"},2:{type:"success",text:"已退款"},3:{type:"danger",text:"已驳回"},4:{type:"info",text:"已取消"}}},
      {prop:"reason",label:"原因",minWidth:140,showOverflowTooltip:true},
      {prop:"created_time",label:"申请时间",width:150},
      {prop:"operation",label:"操作",width:160,fixed:"right",align:"center",formatter:(r:RefundTable)=>renderTableOperationCell(buildRefundRowActions(r))},
    ]),
  },
});

async function approveRefund(id:number){try{await ElMessageBox.confirm("确定批准该退款？");await OrderAPI.approveRefund(id);getRefundData();}catch{}}
async function rejectRefund(id:number){try{const r=await ElMessageBox.prompt("请输入驳回原因","驳回退款");await OrderAPI.rejectRefund(id,{reject_reason:r.value||""});getRefundData();}catch{}}

function onTabChange(t:string|number){if(t==="orders")getOrderData();else if(t==="payments")getPayData();else if(t==="refunds")getRefundData();}
function onRefundSearch(p:any){replaceRefundParams({status:p.status}as any);getRefundData();}
function onRefundReset(){refundSearch.value={};resetRefundParams();}
</script>

<style scoped lang="scss">
:deep(.el-tabs){display:flex;flex:1;flex-direction:column;min-height:0}
:deep(.el-tabs__content){flex:1;min-height:0;overflow:visible}
:deep(.el-tab-pane){display:flex;flex-direction:column;height:100%}
.tab-content{display:flex;flex-direction:column;height:100%;min-height:0}
</style>
