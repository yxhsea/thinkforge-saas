<!-- 邮件管理：3 Tab（SMTP配置/模板/日志） -->
<template>
  <div class="fa-full-height">
    <ElTabs v-model="activeTab" @tab-change="onTabChange">
      <ElTabPane label="SMTP 配置" name="config">
        <div class="tab-content">
          <FaSearchBar v-show="cfgShowSearch" v-model="cfgSearch" :items="cfgSearchItems" :show-expand="true" :show-reset="true" :show-search="true" :default-expanded="false" include-audit @search="onCfgSearch" @reset="onCfgReset" />
          <ElCard class="fa-table-card" :style="{ 'margin-top': cfgShowSearch ? '12px' : '0' }">
            <FaTableHeader v-model:columns="cfgColChecks" v-model:showSearchBar="cfgShowSearch" :loading="cfgLoading" @refresh="refreshCfg">
              <template #left>
                <FaTableHeaderLeft :remove-ids="cfgSelIds" :perm-create="['module_platform:email:update']" :perm-delete="['module_platform:email:update']" :delete-loading="cfgBatchDel" :create-loading="cfgCreateLoading" @add="handleCfgAdd" @delete="handleCfgBatchDel" />
              </template>
            </FaTableHeader>
            <FaTable ref="cfgTable" :loading="cfgLoading" :data="cfgData" :columns="cfgCols" :pagination="cfgPgn" @selection-change="onCfgSel" @pagination:size-change="handleCfgSize" @pagination:current-change="handleCfgPage" />
          </ElCard>
        </div>
      </ElTabPane>
      <ElTabPane label="邮件模板" name="template">
        <div class="tab-content">
          <FaSearchBar v-show="tplShowSearch" v-model="tplSearch" :items="tplSearchItems" :show-expand="true" :show-reset="true" :show-search="true" :default-expanded="false" include-audit @search="onTplSearch" @reset="onTplReset" />
          <ElCard class="fa-table-card" :style="{ 'margin-top': tplShowSearch ? '12px' : '0' }">
            <FaTableHeader v-model:columns="tplColChecks" v-model:showSearchBar="tplShowSearch" :loading="tplLoading" @refresh="refreshTpl">
              <template #left>
                <FaTableHeaderLeft :remove-ids="tplSelIds" :perm-create="['module_platform:email:update']" :perm-delete="['module_platform:email:update']" :delete-loading="tplBatchDel" :create-loading="tplCreateLoading" @add="handleTplAdd" @delete="handleTplBatchDel" />
              </template>
            </FaTableHeader>
            <FaTable ref="tplTable" :loading="tplLoading" :data="tplData" :columns="tplCols" :pagination="tplPgn" @selection-change="onTplSel" @pagination:size-change="handleTplSize" @pagination:current-change="handleTplPage" />
          </ElCard>
        </div>
      </ElTabPane>
      <ElTabPane label="发送日志" name="log">
        <div class="tab-content">
          <FaSearchBar v-show="logShowSearch" v-model="logSearch" :items="logSearchItems" :show-expand="true" :show-reset="true" :show-search="true" :default-expanded="false" include-audit @search="onLogSearch" @reset="onLogReset" />
          <ElCard class="fa-table-card" :style="{ 'margin-top': logShowSearch ? '12px' : '0' }">
            <FaTableHeader v-model:columns="logColChecks" v-model:showSearchBar="logShowSearch" :loading="logLoading" @refresh="refreshLog" />
            <FaTable :loading="logLoading" :data="logData" :columns="logCols" :pagination="logPgn" @pagination:size-change="handleLogSize" @pagination:current-change="handleLogPage" />
          </ElCard>
        </div>
      </ElTabPane>
    </ElTabs>

    <!-- SMTP 配置弹窗 -->
    <FaDialog v-model="cfgDlg.visible" :title="cfgDlg.title" width="640px" :form-mode="cfgDlg.type" :confirm-loading="cfgSub" @cancel="closeCfgDlg" @confirm="submitCfg">
      <FaForm :key="cfgRenderKey" scrollbar max-height="70vh" ref="cfgFormRef" v-model="cfgFormData" :items="cfgFormItems" :rules="cfgRules" label-suffix=":" :label-width="110" label-position="right" :span="24" :gutter="16" :show-reset="false" :show-submit="false" />
    </FaDialog>

    <!-- 模板弹窗 -->
    <FaDialog v-model="tplDlg.visible" :title="tplDlg.title" width="680px" :form-mode="tplDlg.type" :confirm-loading="tplSub" @cancel="closeTplDlg" @confirm="submitTpl">
      <FaForm :key="tplRenderKey" scrollbar max-height="70vh" ref="tplForm" v-model="tplForm" :items="tplFormItems" :rules="tplRules" label-suffix=":" :label-width="110" label-position="right" :span="24" :gutter="16" :show-reset="false" :show-submit="false" />
    </FaDialog>
  </div>
</template>

<script setup lang="ts">
import { h, ref, computed } from "vue";
import { useTable } from "@/hooks/core/useTable";
import { useTableSelection } from "@/hooks/core/useTableSelection";
import { useCrudDialog } from "@/hooks/core/useCrudDialog";
import { confirmDelete, confirmBatchDelete } from "@/hooks/core/useConfirm";
import { renderTableOperationCell, type TableOperationAction, resolveStatusColumns } from "@utils";
import { useAuth } from "@/hooks/core/useAuth";
import EmailAPI, { type EmailConfigTable, type EmailConfigCreateForm, type EmailConfigUpdateForm, type EmailTemplateTable, type EmailTemplateCreateForm, type EmailTemplateUpdateForm, type EmailLogTable } from "@/api/module_platform/email";
import type { SearchFormItem } from "@/components/forms/fa-search-bar/index.vue";
import type { FormItem } from "@/components/forms/fa-form/index.vue";
import type FaForm from "@/components/forms/fa-form/index.vue";
import { ElTag } from "element-plus";

defineOptions({ name: "Email" });
const { hasAuth } = useAuth();
const activeTab = ref("config");

// ═══════════ SMTP 配置 ═══════════
const cfgSearch = ref<{ name?: string }>({});
const cfgShowSearch = ref(true);
const cfgSearchItems = computed<SearchFormItem[]>(() => [
  { label: "配置名称", key: "name", type: "input", placeholder: "请输入配置名称", clearable: true, span: 6 },
]);
const cfgTable = ref<{ elTableRef?: { clearSelection: () => void } } | null>(null);
const { selectedIds: cfgSelIds, batchDeleting: cfgBatchDel, onTableSelectionChange: onCfgSel } = useTableSelection<EmailConfigTable>();
const cfgCreateLoading = ref(false);

const { columns: cfgCols, columnChecks: cfgColChecks, data: cfgData, loading: cfgLoading, pagination: cfgPgn, getData: getCfg, replaceSearchParams: replaceCfgParams, resetSearchParams: resetCfgParams, handleSizeChange: handleCfgSize, handleCurrentChange: handleCfgPage, refreshData: refreshCfg, refreshCreate: refreshCfgCreate, refreshUpdate: refreshCfgUpdate, refreshRemove: refreshCfgRemove } = useTable({
  core: { apiFn: EmailAPI.listConfig, apiParams: { page_no: 1, page_size: 10 },
    columnsFactory: resolveStatusColumns<EmailConfigTable>(() => [
      { type: "selection", width: 48, fixed: "left" }, { type: "globalIndex", width: 56, label: "序号" },
      { prop: "name", label: "配置名称", minWidth: 140, showOverflowTooltip: true },
      { prop: "smtp_host", label: "SMTP 服务器", minWidth: 160, showOverflowTooltip: true },
      { prop: "smtp_port", label: "端口", width: 70 },
      { prop: "smtp_user", label: "用户名", minWidth: 140, showOverflowTooltip: true },
      { prop: "from_name", label: "发件人", width: 100, showOverflowTooltip: true },
      { prop: "use_tls", label: "SSL/TLS", width: 90, status: { true: { type: "success", text: "启用" }, false: { type: "info", text: "禁用" } } },
      { prop: "is_default", label: "默认", width: 70, status: { true: { type: "warning", text: "默认" }, false: { type: "info", text: "—" } } },
      { prop: "status", label: "状态", width: 70, status: { "0": { type: "success", text: "正常" }, "1": { type: "danger", text: "禁用" } } },
      { prop: "operation", label: "操作", width: 240, fixed: "right", align: "center",
        formatter: (row: EmailConfigTable) => renderTableOperationCell(
          [{ key: "edit", label: "编辑", artType: "edit", perm: "module_platform:email:update", run: () => openCfgDlg("update", row) },
           { key: "delete", label: "删除", artType: "delete", perm: "module_platform:email:update", run: () => delCfg(row) }].filter(a => hasAuth(a.perm!))) },
    ]),
  },
});

// ═══════════ 邮件模板 ═══════════
const tplSearch = ref<{ name?: string; template_code?: string }>({});
const tplShowSearch = ref(true);
const tplSearchItems = computed<SearchFormItem[]>(() => [
  { label: "模板名称", key: "name", type: "input", placeholder: "请输入模板名称", clearable: true, span: 6 },
  { label: "模板编码", key: "template_code", type: "input", placeholder: "请输入模板编码", clearable: true, span: 6 },
]);
const tplTable = ref<{ elTableRef?: { clearSelection: () => void } } | null>(null);
const { selectedIds: tplSelIds, batchDeleting: tplBatchDel, onTableSelectionChange: onTplSel } = useTableSelection<EmailTemplateTable>();
const tplCreateLoading = ref(false);

const { columns: tplCols, columnChecks: tplColChecks, data: tplData, loading: tplLoading, pagination: tplPgn, getData: getTpl, replaceSearchParams: replaceTplParams, resetSearchParams: resetTplParams, handleSizeChange: handleTplSize, handleCurrentChange: handleTplPage, refreshData: refreshTpl, refreshCreate: refreshTplCreate, refreshUpdate: refreshTplUpdate, refreshRemove: refreshTplRemove } = useTable({
  core: { apiFn: EmailAPI.listTemplate, apiParams: { page_no: 1, page_size: 10 },
    columnsFactory: resolveStatusColumns<EmailTemplateTable>(() => [
      { type: "selection", width: 48, fixed: "left" }, { type: "globalIndex", width: 56, label: "序号" },
      { prop: "name", label: "模板名称", minWidth: 140, showOverflowTooltip: true },
      { prop: "template_code", label: "模板编码", width: 140, formatter: (row: EmailTemplateTable) => h(ElTag, { type: "info", size: "small" }, () => row.template_code) },
      { prop: "subject", label: "邮件主题", minWidth: 200, showOverflowTooltip: true },
      { prop: "status", label: "状态", width: 70, status: { "0": { type: "success", text: "正常" }, "1": { type: "danger", text: "禁用" } } },
      { prop: "description", label: "备注", minWidth: 120, showOverflowTooltip: true },
      { prop: "operation", label: "操作", width: 160, fixed: "right", align: "center",
        formatter: (row: EmailTemplateTable) => renderTableOperationCell(
          [{ key: "edit", label: "编辑", artType: "edit", perm: "module_platform:email:update", run: () => openTplDlg("update", row) },
           { key: "delete", label: "删除", artType: "delete", perm: "module_platform:email:update", run: () => delTpl(row) }].filter(a => hasAuth(a.perm!))) },
    ]),
  },
});

// ═══════════ 发送日志 ═══════════
const logSearch = ref<{ to_email?: string; template_code?: string }>({});
const logShowSearch = ref(true);
const logSearchItems = computed<SearchFormItem[]>(() => [
  { label: "收件人", key: "to_email", type: "input", placeholder: "请输入邮箱", clearable: true, span: 6 },
  { label: "模板编码", key: "template_code", type: "input", placeholder: "请输入模板编码", clearable: true, span: 6 },
]);

const { columns: logCols, columnChecks: logColChecks, data: logData, loading: logLoading, pagination: logPgn, getData: getLog, replaceSearchParams: replaceLogParams, resetSearchParams: resetLogParams, handleSizeChange: handleLogSize, handleCurrentChange: handleLogPage, refreshData: refreshLog } = useTable({
  core: { apiFn: EmailAPI.listLog, apiParams: { page_no: 1, page_size: 10 },
    columnsFactory: resolveStatusColumns<EmailLogTable>(() => [
      { type: "globalIndex", width: 56, label: "序号" },
      { prop: "to_email", label: "收件人", minWidth: 180, showOverflowTooltip: true },
      { prop: "subject", label: "主题", minWidth: 200, showOverflowTooltip: true },
      { prop: "template_code", label: "模板", width: 120, formatter: (row: EmailLogTable) => row.template_code ? h(ElTag, { type: "info", size: "small" }, () => row.template_code!) : h("span", { class: "text-g-400" }, "—") },
      { prop: "biz_type", label: "业务类型", width: 110 },
      { prop: "status", label: "发送状态", width: 90, status: { 1: { type: "success", text: "成功" }, 0: { type: "danger", text: "失败" } } },
      { prop: "retry_count", label: "重试", width: 60 },
      { prop: "error_msg", label: "错误信息", minWidth: 160, showOverflowTooltip: true, formatter: (row: EmailLogTable) => row.error_msg || h("span", { class: "text-g-400" }, "—") },
      { prop: "created_time", label: "发送时间", width: 168, showOverflowTooltip: true },
    ]),
  },
});

// ═══════════ SMTP 配置弹窗 ═══════════
const { dialogVisible: cfgDlg } = useCrudDialog();
const cfgFormData = ref<EmailConfigCreateForm & { id?: number }>({ name: "", smtp_host: "", smtp_port: 465, smtp_user: "", smtp_password: "", from_name: "", use_tls: true, is_default: false, timeout: 30, description: "" });
const cfgFormRef = ref<InstanceType<typeof FaForm> | null>(null);
const cfgSub = ref(false); const cfgRenderKey = ref(0);
const cfgRules = { name: [{ required: true, message: "请输入配置名称", trigger: "blur" }], smtp_host: [{ required: true, message: "请输入 SMTP 服务器", trigger: "blur" }], smtp_port: [{ required: true, message: "请输入端口", trigger: "blur" }], smtp_user: [{ required: true, message: "请输入用户名", trigger: "blur" }] };
const cfgFormItems = computed<FormItem[]>(() => [
  { label: "配置名称", key: "name", type: "input", span: 24, props: { placeholder: "如：企业邮箱", maxlength: 100 } },
  { label: "SMTP 服务器", key: "smtp_host", type: "input", span: 24, props: { placeholder: "smtp.qq.com", maxlength: 255 } },
  { label: "SMTP 端口", key: "smtp_port", type: "number", span: 12, props: { min: 1, max: 65535 } },
  { label: "超时(秒)", key: "timeout", type: "number", span: 12, props: { min: 5, max: 120 } },
  { label: "用户名", key: "smtp_user", type: "input", span: 24, props: { placeholder: "SMTP 登录用户名", maxlength: 255 } },
  { label: "授权密码", key: "smtp_password", type: "input", span: 24, props: { type: "password", showPassword: true, placeholder: "SMTP 授权码" } },
  { label: "发件人名称", key: "from_name", type: "input", span: 24, props: { placeholder: "发件人显示名称", maxlength: 100 } },
  { label: "SSL/TLS", key: "use_tls", type: "switch", span: 12 },
  { label: "设为默认", key: "is_default", type: "switch", span: 12 },
  { label: "备注", key: "description", type: "textarea", span: 24, props: { rows: 2, maxlength: 255, placeholder: "可选" } },
]);

async function handleCfgAdd() { cfgCreateLoading.value = true; try { await openCfgDlg("create"); } finally { cfgCreateLoading.value = false; } }
async function openCfgDlg(type: "create" | "update", row?: EmailConfigTable) {
  cfgDlg.type = type;
  if (type === "create") { cfgDlg.title = "新增 SMTP 配置"; cfgFormData.value = { name: "", smtp_host: "", smtp_port: 465, smtp_user: "", smtp_password: "", from_name: "", use_tls: true, is_default: false, timeout: 30, description: "" }; }
  else if (row) { cfgDlg.title = "编辑 SMTP 配置"; const r = await EmailAPI.detailConfig(row.id!); Object.assign(cfgFormData.value, r.data.data); cfgFormData.value.smtp_password = ""; }
  cfgRenderKey.value++; cfgDlg.visible = true;
}
async function submitCfg() {
  if (!cfgFormRef.value) return;
  const valid = await (cfgFormRef.value as any).validate?.().catch(() => false);
  if (!valid) return; cfgSub.value = true;
  try {
    const id = cfgFormData.value.id;
    if (id) { const b: EmailConfigUpdateForm = { ...cfgFormData.value }; if (!b.smtp_password) delete b.smtp_password; await EmailAPI.updateConfig(id, b); await refreshCfgUpdate(); }
    else { await EmailAPI.createConfig(cfgFormData.value); await refreshCfgCreate(); }
    cfgDlg.visible = false;
  } catch {} finally { cfgSub.value = false; }
}
function closeCfgDlg() { cfgDlg.visible = false; }
async function delCfg(row: EmailConfigTable) { try { await confirmDelete(`确定删除「${row.name}」？`); await EmailAPI.deleteConfig([row.id!]); cfgTable.value?.elTableRef?.clearSelection(); await refreshCfgRemove(); } catch {} }
async function handleCfgBatchDel() { if (!cfgSelIds.value.length) return; try { await confirmBatchDelete(cfgSelIds.value.length); cfgBatchDel.value = true; await EmailAPI.deleteConfig(cfgSelIds.value); cfgTable.value?.elTableRef?.clearSelection(); await refreshCfgRemove(); } catch {} finally { cfgBatchDel.value = false; } }

// ═══════════ 模板弹窗 ═══════════
const { dialogVisible: tplDlg } = useCrudDialog();
const tplForm = ref<EmailTemplateCreateForm & { id?: number }>({ name: "", template_code: "", subject: "", body_html: "", body_text: "", variables: "", description: "" });
const tplSub = ref(false); const tplRenderKey = ref(0); const tplFormRef = ref<InstanceType<typeof FaForm> | null>(null);
const tplRules = { name: [{ required: true, message: "请输入模板名称", trigger: "blur" }], template_code: [{ required: true, message: "请输入模板编码", trigger: "blur" }], subject: [{ required: true, message: "请输入邮件主题", trigger: "blur" }], body_html: [{ required: true, message: "请输入 HTML 正文", trigger: "blur" }] };
const tplFormItems = computed<FormItem[]>(() => [
  { label: "模板名称", key: "name", type: "input", span: 24, props: { placeholder: "如：注册欢迎邮件", maxlength: 100 } },
  { label: "模板编码", key: "template_code", type: "input", span: 24, props: { placeholder: "如：register", maxlength: 100 } },
  { label: "邮件主题", key: "subject", type: "input", span: 24, props: { placeholder: "支持 {{ variable }} 变量替换", maxlength: 255 } },
  { label: "HTML 正文", key: "body_html", type: "textarea", span: 24, props: { rows: 8, placeholder: "Jinja2 模板语法的 HTML 内容" } },
  { label: "纯文本版本", key: "body_text", type: "textarea", span: 24, props: { rows: 3, placeholder: "纯文本降级版本，可选" } },
  { label: "变量说明", key: "variables", type: "input", span: 24, props: { placeholder: 'JSON 格式，如 {"username":"用户名"}', maxlength: 500 } },
  { label: "备注", key: "description", type: "textarea", span: 24, props: { rows: 2, maxlength: 255, placeholder: "可选" } },
]);

async function handleTplAdd() { tplCreateLoading.value = true; try { await openTplDlg("create"); } finally { tplCreateLoading.value = false; } }
async function openTplDlg(type: "create" | "update", row?: EmailTemplateTable) {
  tplDlg.type = type;
  if (type === "create") { tplDlg.title = "新增邮件模板"; tplForm.value = { name: "", template_code: "", subject: "", body_html: "", body_text: "", variables: "", description: "" }; }
  else if (row) { tplDlg.title = "编辑邮件模板"; const r = await EmailAPI.detailTemplate(row.id!); Object.assign(tplForm.value, r.data.data); }
  tplRenderKey.value++; tplDlg.visible = true;
}
async function submitTpl() {
  if (!tplFormRef.value) return;
  const valid = await (tplFormRef.value as any).validate?.().catch(() => false);
  if (!valid) return; tplSub.value = true;
  try {
    const id = tplForm.value.id;
    if (id) { await EmailAPI.updateTemplate(id, tplForm.value as any); await refreshTplUpdate(); }
    else { await EmailAPI.createTemplate(tplForm.value); await refreshTplCreate(); }
    tplDlg.visible = false;
  } catch {} finally { tplSub.value = false; }
}
function closeTplDlg() { tplDlg.visible = false; }
async function delTpl(row: EmailTemplateTable) { try { await confirmDelete(`确定删除「${row.name}」？`); await EmailAPI.deleteTemplate([row.id!]); tplTable.value?.elTableRef?.clearSelection(); await refreshTplRemove(); } catch {} }
async function handleTplBatchDel() { if (!tplSelIds.value.length) return; try { await confirmBatchDelete(tplSelIds.value.length); tplBatchDel.value = true; await EmailAPI.deleteTemplate(tplSelIds.value); tplTable.value?.elTableRef?.clearSelection(); await refreshTplRemove(); } catch {} finally { tplBatchDel.value = false; } }

// ═══════════ Tab & Search ═══════════
function onTabChange(t: string | number) { if (t === "config") getCfg(); else if (t === "template") getTpl(); else if (t === "log") getLog(); }
function onCfgSearch(p: any) { replaceCfgParams({ name: p.name || undefined } as any); getCfg(); }
function onCfgReset() { cfgSearch.value = {}; resetCfgParams(); }
function onTplSearch(p: any) { replaceTplParams({ name: p.name || undefined, template_code: p.template_code || undefined } as any); getTpl(); }
function onTplReset() { tplSearch.value = {}; resetTplParams(); }
function onLogSearch(p: any) { replaceLogParams({ to_email: p.to_email || undefined, template_code: p.template_code || undefined } as any); getLog(); }
function onLogReset() { logSearch.value = {}; resetLogParams(); }
</script>

<style scoped lang="scss">
:deep(.el-tabs) { display: flex; flex: 1; flex-direction: column; min-height: 0; }
:deep(.el-tabs__content) { flex: 1; min-height: 0; overflow: visible; }
:deep(.el-tab-pane) { display: flex; flex-direction: column; height: 100%; }
.tab-content { display: flex; flex-direction: column; height: 100%; min-height: 0; }
</style>
