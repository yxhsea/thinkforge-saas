<!-- 定时任务：Fa 布局 + useTable；抽屉包含 编辑表单 + 执行日志（分页） -->
<template>
  <div class="fa-full-height">
    <FaSearchBar
      v-show="showSearchBar"
      ref="searchBarRef"
      v-model="searchForm"
      :items="jobSearchItems"
      :rules="searchBarRules"
      :is-expand="false"
      :show-expand="true"
      :show-reset="true"
      :show-search="true"
      :default-expanded="false"
      @search="handleSearchBarSearch"
      @reset="onResetSearch"
    />

    <ElCard class="fa-table-card" :style="{ 'margin-top': showSearchBar ? '12px' : '0' }">
      <FaTableHeader
        v-model:columns="columnChecks"
        v-model:showSearchBar="showSearchBar"
        :loading="loading"
        @refresh="refreshData"
      >
        <template #left>
          <FaTableHeaderLeft
            :remove-ids="selectedIds"
            :perm-create="['module_monitor:job:create']"
            :perm-delete="['module_monitor:job:delete']"
            :perm-patch="['module_monitor:job:patch']"
            :delete-loading="batchDeleting"
            :create-loading="createLoading"
            :more-loading="moreLoading"
            @add="handleAdd"
            @delete="handleBatchDelete"
            @more="handleMoreClick"
          />
        </template>
      </FaTableHeader>

      <FaTable
        ref="faTableRef"
        :loading="loading"
        :data="data"
        :columns="columns"
        :pagination="pagination"
        @selection-change="onTableSelectionChange"
        @pagination:size-change="handleSizeChange"
        @pagination:current-change="handleCurrentChange"
      />
    </ElCard>

    <!-- 抽屉：编辑任务 + 执行日志 -->
    <FaDrawer
      v-model="drawerVisible"
      :title="drawerTitle"
      size="720px"
      direction="rtl"
    >
      <div class="job-drawer">
        <ElTabs v-model="activeTab" class="job-drawer__tabs">
          <ElTabPane label="任务信息" name="form">
            <FaForm
              :key="jobFormRenderKey"
              ref="dataFormRef"
              v-model="formData"
              :items="jobFormItems"
              :rules="rules"
              label-suffix=":"
              :label-width="110"
              label-position="right"
              :span="24"
              :gutter="16"
              :show-reset="false"
              :show-submit="false"
              scrollbar
              max-height="calc(100vh - 260px)"
              class="crud-dialog-art-form"
            >
              <template #status>
                <ElRadioGroup v-model="formData.status">
                  <ElRadio :value="0">启用</ElRadio>
                  <ElRadio :value="1">暂停</ElRadio>
                </ElRadioGroup>
              </template>
              <template #concurrent>
                <ElRadioGroup v-model="formData.concurrent">
                  <ElRadio :value="0">禁止并发</ElRadio>
                  <ElRadio :value="1">允许并发</ElRadio>
                </ElRadioGroup>
              </template>
              <template #misfire_policy>
                <ElRadioGroup v-model="formData.misfire_policy">
                  <ElRadio :value="1">立即执行</ElRadio>
                  <ElRadio :value="2">执行一次</ElRadio>
                  <ElRadio :value="3">放弃执行</ElRadio>
                </ElRadioGroup>
              </template>
            </FaForm>
          </ElTabPane>

          <ElTabPane :disabled="!currentJobId" name="log">
            <template #label>
              <span>执行日志</span>
              <ElTag v-if="logPagination.total" size="small" round class="ml-2">
                {{ logPagination.total }}
              </ElTag>
            </template>
            <div class="job-drawer__log">
              <div class="job-drawer__log-toolbar">
                <ElSelect
                  v-model="logStatusFilter"
                  placeholder="全部状态"
                  clearable
                  size="small"
                  style="width: 140px"
                  @change="handleLogFilterChange"
                >
                  <ElOption :value="0" label="成功" />
                  <ElOption :value="1" label="失败" />
                </ElSelect>
                <ElButton size="small" :icon="Refresh" @click="fetchLogList">刷新</ElButton>
              </div>
              <ElTable
                v-loading="logLoading"
                :data="logList"
                border
                stripe
                empty-text="暂无执行记录"
                max-height="calc(100vh - 340px)"
              >
                <ElTableColumn label="序号" type="index" width="60" align="center" />
                <ElTableColumn label="状态" width="90" align="center">
                  <template #default="{ row }">
                    <ElTag
                      size="small"
                      :type="row.status === 0 ? 'success' : 'danger'"
                    >
                      {{ row.status === 0 ? "成功" : "失败" }}
                    </ElTag>
                  </template>
                </ElTableColumn>
                <ElTableColumn label="耗时" width="100" align="center">
                  <template #default="{ row }">
                    {{ row.elapsed_ms }} ms
                  </template>
                </ElTableColumn>
                <ElTableColumn
                  prop="job_message"
                  label="执行信息"
                  min-width="220"
                  show-overflow-tooltip
                />
                <ElTableColumn
                  prop="created_time"
                  label="执行时间"
                  width="170"
                  show-overflow-tooltip
                />
                <ElTableColumn label="异常" width="80" align="center">
                  <template #default="{ row }">
                    <ElPopover
                      v-if="row.exception_info"
                      trigger="click"
                      placement="left"
                      width="420"
                    >
                      <template #reference>
                        <ElButton link type="danger" size="small">查看</ElButton>
                      </template>
                      <pre class="job-drawer__exception">{{ row.exception_info }}</pre>
                    </ElPopover>
                    <span v-else class="text-g-400">—</span>
                  </template>
                </ElTableColumn>
              </ElTable>
              <div class="job-drawer__log-pagination">
                <ElPagination
                  v-model:current-page="logPagination.page_no"
                  v-model:page-size="logPagination.page_size"
                  :page-sizes="[10, 20, 50]"
                  :total="logPagination.total"
                  background
                  layout="total, sizes, prev, pager, next"
                  @size-change="fetchLogList"
                  @current-change="fetchLogList"
                />
              </div>
            </div>
          </ElTabPane>
        </ElTabs>
      </div>

      <template #footer>
        <div class="fa-drawer-footer" style="padding-right: var(--el-drawer-padding-primary)">
          <ElButton @click="drawerVisible = false">关闭</ElButton>
          <ElButton
            v-if="activeTab === 'form'"
            type="primary"
            :loading="submitLoading"
            @click="handleSubmit"
          >
            保存
          </ElButton>
        </div>
      </template>
    </FaDrawer>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, nextTick, h, onMounted } from "vue";
import { ElMessage } from "element-plus";
import { Refresh } from "@element-plus/icons-vue";
import { useTable } from "@/hooks/core/useTable";
import { useTableSelection } from "@/hooks/core/useTableSelection";
import {
  confirmDelete,
  confirmBatchDelete,
  confirmToggleStatus,
  confirmAction,
} from "@/hooks/core/useConfirm";
import { useAuth } from "@/hooks/core/useAuth";
import {
  renderTableOperationCell,
  type TableOperationAction,
  resolveStatusColumns,
} from "@utils";
import JobAPI, {
  type JobForm,
  type JobTable,
  type JobLogTable,
  type JobPageQuery,
} from "@/api/module_monitor/job";
import type { SearchFormItem } from "@/components/forms/fa-search-bar/index.vue";
import type FaSearchBar from "@/components/forms/fa-search-bar/index.vue";
import type { FormItem } from "@/components/forms/fa-form/index.vue";
import type FaForm from "@/components/forms/fa-form/index.vue";

defineOptions({ name: "MonitorJob", inheritAttrs: false });

const { hasAuth } = useAuth();

// ─── 搜索 ───
type JobSearchForm = {
  name?: string;
  status?: number;
};
const searchForm = ref<JobSearchForm>({ name: undefined, status: undefined });
const searchBarRules: Record<string, unknown> = {};
const showSearchBar = ref(true);
const searchBarRef = ref<InstanceType<typeof FaSearchBar> | null>(null);

const statusOptions = [
  { label: "启用", value: 0 },
  { label: "暂停", value: 1 },
];

const jobSearchItems = computed<SearchFormItem[]>(() => [
  {
    label: "任务名称",
    key: "name",
    type: "input",
    placeholder: "请输入任务名称",
    clearable: true,
    span: 6,
  },
  {
    label: "状态",
    key: "status",
    type: "select",
    props: {
      placeholder: "请选择状态",
      options: statusOptions,
      clearable: true,
    },
    span: 6,
  },
]);

// ─── 表格多选 ───
const faTableRef = ref<{ elTableRef?: { clearSelection: () => void } } | null>(null);
const { selectedIds, batchDeleting, onTableSelectionChange } = useTableSelection<JobTable>();
const createLoading = ref(false);
const moreLoading = ref(false);

// ─── 抽屉 & 表单 ───
const drawerVisible = ref(false);
const drawerMode = ref<"create" | "update">("create");
const activeTab = ref<"form" | "log">("form");
const currentJobId = ref<number | null>(null);

const drawerTitle = computed(() =>
  drawerMode.value === "create" ? "新增定时任务" : "编辑定时任务"
);

const initialFormData: JobForm = {
  id: undefined,
  name: "",
  job_group: "default",
  invoke_target: "",
  cron_expression: "",
  misfire_policy: 1,
  concurrent: 0,
  status: 0,
  description: "",
};

const formData = ref<JobForm>({ ...initialFormData });
const dataFormRef = ref<InstanceType<typeof FaForm> | null>(null);
const jobFormRenderKey = ref(0);
const submitLoading = ref(false);

const rules = reactive({
  name: [{ required: true, message: "请输入任务名称", trigger: "blur" }],
  invoke_target: [{ required: true, message: "请输入调用目标", trigger: "blur" }],
  cron_expression: [{ required: true, message: "请输入 Cron 表达式", trigger: "blur" }],
});

const jobFormItems = computed<FormItem[]>(() => [
  {
    label: "任务名称",
    key: "name",
    type: "input",
    span: 24,
    props: { placeholder: "请输入任务名称", maxlength: 60 },
  },
  {
    label: "任务分组",
    key: "job_group",
    type: "input",
    span: 24,
    props: { placeholder: "任务分组，如 default", maxlength: 30 },
  },
  {
    label: "调用目标",
    key: "invoke_target",
    type: "input",
    span: 24,
    props: {
      placeholder: "如 app.jobs.demo:hello 或 类@method",
      maxlength: 120,
    },
  },
  {
    label: "Cron 表达式",
    key: "cron_expression",
    type: "input",
    span: 24,
    props: {
      placeholder: "如 */5 * * * *（每 5 分钟）",
      maxlength: 60,
    },
  },
  {
    label: "失败策略",
    key: "misfire_policy",
    type: "input",
    span: 24,
    placeholder: "",
  },
  {
    label: "并发",
    key: "concurrent",
    type: "input",
    span: 24,
    placeholder: "",
  },
  {
    label: "状态",
    key: "status",
    type: "input",
    span: 24,
    placeholder: "",
  },
  {
    label: "描述",
    key: "description",
    type: "input",
    span: 24,
    props: {
      type: "textarea",
      rows: 3,
      maxlength: 200,
      showWordLimit: true,
      placeholder: "任务描述",
    },
  },
]);

function resetFormState() {
  formData.value = { ...initialFormData };
  jobFormRenderKey.value += 1;
}

async function handleAdd() {
  createLoading.value = true;
  try {
    resetFormState();
    drawerMode.value = "create";
    currentJobId.value = null;
    activeTab.value = "form";
    drawerVisible.value = true;
  } finally {
    createLoading.value = false;
  }
}

async function handleEdit(row: JobTable) {
  if (row.id == null) return;
  drawerMode.value = "update";
  currentJobId.value = row.id;
  activeTab.value = "form";
  try {
    const res = await JobAPI.detailJob(row.id);
    const detail = res.data.data;
    if (detail) {
      formData.value = {
        id: detail.id,
        name: detail.name,
        job_group: detail.job_group,
        invoke_target: detail.invoke_target,
        cron_expression: detail.cron_expression,
        misfire_policy: detail.misfire_policy ?? 1,
        concurrent: detail.concurrent ?? 0,
        status: detail.status ?? 0,
        description: detail.description ?? "",
      };
    }
    jobFormRenderKey.value += 1;
    drawerVisible.value = true;
    await nextTick();
    // 预取日志
    logStatusFilter.value = undefined;
    logPagination.page_no = 1;
    void fetchLogList();
  } catch (err) {
    console.error("[MonitorJob] detailJob error", err);
    ElMessage.error("获取任务详情失败");
  }
}

async function handleSubmit() {
  const form = dataFormRef.value;
  if (form && typeof (form as { validate?: () => Promise<boolean> }).validate === "function") {
    try {
      await (form as unknown as { validate: () => Promise<boolean> }).validate();
    } catch {
      return;
    }
  }
  submitLoading.value = true;
  try {
    if (drawerMode.value === "create") {
      await JobAPI.createJob(formData.value);
      ElMessage.success("新增成功");
      await refreshCreate();
    } else if (formData.value.id != null) {
      await JobAPI.updateJob(formData.value.id, formData.value);
      ElMessage.success("修改成功");
      await refreshUpdate();
    }
    drawerVisible.value = false;
  } catch (err) {
    console.error("[MonitorJob] submit error", err);
  } finally {
    submitLoading.value = false;
  }
}

// ─── 表格 ───
const {
  columns,
  columnChecks,
  data,
  loading,
  pagination,
  getData,
  replaceSearchParams,
  resetSearchParams,
  handleSizeChange,
  handleCurrentChange,
  refreshData,
  refreshCreate,
  refreshUpdate,
  refreshRemove,
} = useTable({
  core: {
    apiFn: JobAPI.listJob,
    apiParams: { page_no: 1, page_size: 10 } as JobPageQuery,
    columnsFactory: resolveStatusColumns<JobTable>(() => [
      { type: "selection", width: 48, fixed: "left" },
      { type: "globalIndex", width: 56, label: "序号" },
      { prop: "name", label: "任务名称", minWidth: 160, showOverflowTooltip: true },
      { prop: "job_group", label: "分组", width: 110, showOverflowTooltip: true },
      {
        prop: "invoke_target",
        label: "调用目标",
        minWidth: 200,
        showOverflowTooltip: true,
      },
      { prop: "cron_expression", label: "Cron 表达式", width: 160, showOverflowTooltip: true },
      {
        prop: "status",
        label: "状态",
        width: 90,
        status: {
          0: { type: "success", text: "启用" },
          1: { type: "info", text: "暂停" },
        },
      },
      { prop: "last_run_time", label: "上次执行", width: 168, showOverflowTooltip: true },
      { prop: "next_run_time", label: "下次执行", width: 168, showOverflowTooltip: true },
      {
        prop: "operation",
        label: "操作",
        width: 240,
        fixed: "right",
        align: "center",
        formatter: (row: JobTable) => formatJobOperationCell(row),
      },
    ]),
  },
});

async function handleSearchBarSearch(params: JobSearchForm) {
  await searchBarRef.value?.validate?.();
  replaceSearchParams({
    name: params.name,
    status: params.status,
  });
  getData();
}

function onResetSearch() {
  searchForm.value = { name: undefined, status: undefined };
  void resetSearchParams();
}

// ─── 单行操作：启动 / 暂停 / 立即执行 / 编辑 / 删除 ───
async function toggleStatus(row: JobTable, target: 0 | 1) {
  if (row.id == null) return;
  try {
    await confirmToggleStatus(target);
    await JobAPI.statusBatch([row.id], target);
    ElMessage.success(target === 0 ? "已启动" : "已暂停");
    await refreshData();
  } catch {
    // 用户取消
  }
}

async function runOnce(row: JobTable) {
  if (row.id == null) return;
  try {
    await confirmAction(`确认立即执行【${row.name}】吗？`, "立即执行");
  } catch {
    return;
  }
  try {
    const res = await JobAPI.runJob(row.id);
    const info = res.data.data;
    if (info) {
      ElMessage.success(`执行完成，耗时 ${info.elapsed_ms} ms`);
    } else {
      ElMessage.success("任务已触发");
    }
    await refreshData();
  } catch (err) {
    console.error("[MonitorJob] runJob error", err);
  }
}

async function deleteRow(row: JobTable) {
  if (row.id == null) return;
  try {
    await confirmDelete();
    await JobAPI.deleteJob([row.id]);
    faTableRef.value?.elTableRef?.clearSelection();
    await refreshRemove();
    ElMessage.success("删除成功");
  } catch {
    // 用户取消
  }
}

function buildJobRowActions(row: JobTable): TableOperationAction[] {
  const actions: TableOperationAction[] = [];

  if (row.status === 1) {
    actions.push({
      key: "start",
      label: "启动",
      artType: "edit",
      icon: "ri:play-line",
      iconColor: "var(--el-color-success)",
      perm: "module_monitor:job:patch",
      run: () => toggleStatus(row, 0),
    });
  } else {
    actions.push({
      key: "pause",
      label: "暂停",
      artType: "edit",
      icon: "ri:pause-line",
      iconColor: "var(--el-color-warning)",
      perm: "module_monitor:job:patch",
      run: () => toggleStatus(row, 1),
    });
  }

  actions.push({
    key: "run",
    label: "立即执行",
    artType: "edit",
    icon: "ri:rocket-line",
    iconColor: "var(--el-color-primary)",
    perm: "module_monitor:job:run",
    run: () => runOnce(row),
  });

  actions.push({
    key: "edit",
    label: "编辑",
    artType: "edit",
    icon: "ri:edit-2-line",
    perm: "module_monitor:job:update",
    run: () => handleEdit(row),
  });

  actions.push({
    key: "delete",
    label: "删除",
    artType: "delete",
    icon: "ri:delete-bin-4-line",
    perm: "module_monitor:job:delete",
    run: () => deleteRow(row),
  });

  return actions.filter((a) => a.perm != null && hasAuth(a.perm));
}

function formatJobOperationCell(row: JobTable) {
  return renderTableOperationCell(buildJobRowActions(row), {
    wrapperClass: "inline-flex flex-wrap items-center justify-end gap-1 job-table-actions",
  });
}

async function handleBatchDelete() {
  const ids = selectedIds.value;
  if (ids.length === 0) return;
  try {
    await confirmBatchDelete(ids.length);
    batchDeleting.value = true;
    await JobAPI.deleteJob(ids);
    faTableRef.value?.elTableRef?.clearSelection();
    await refreshRemove();
    ElMessage.success("批量删除成功");
  } catch {
    // 用户取消
  } finally {
    batchDeleting.value = false;
  }
}

async function handleMoreClick(status: number) {
  const ids = selectedIds.value;
  if (!ids.length) {
    ElMessage.warning("请先选择要操作的数据");
    return;
  }
  try {
    await confirmToggleStatus(status);
    moreLoading.value = true;
    await JobAPI.statusBatch(ids, status);
    await refreshData();
    ElMessage.success("操作成功");
  } catch {
    // 用户取消
  } finally {
    moreLoading.value = false;
  }
}

// ─── 执行日志 ───
const logList = ref<JobLogTable[]>([]);
const logLoading = ref(false);
const logStatusFilter = ref<number | undefined>(undefined);
const logPagination = reactive({
  page_no: 1,
  page_size: 10,
  total: 0,
});

async function fetchLogList() {
  if (currentJobId.value == null) return;
  logLoading.value = true;
  try {
    const res = await JobAPI.listJobLog({
      page_no: logPagination.page_no,
      page_size: logPagination.page_size,
      job_id: currentJobId.value,
      status: logStatusFilter.value,
    });
    const page = res.data.data;
    logList.value = page?.items ?? [];
    logPagination.total = page?.total ?? 0;
  } catch (err) {
    console.error("[MonitorJob] listJobLog error", err);
    ElMessage.error("获取执行日志失败");
  } finally {
    logLoading.value = false;
  }
}

function handleLogFilterChange() {
  logPagination.page_no = 1;
  void fetchLogList();
}

onMounted(() => {
  // no-op：useTable 会自动加载
});
</script>

<style scoped lang="scss">
.job-drawer {
  display: flex;
  flex-direction: column;
  height: 100%;

  &__tabs {
    flex: 1;
    min-height: 0;
  }

  &__log {
    display: flex;
    flex-direction: column;
    gap: 12px;
  }

  &__log-toolbar {
    display: flex;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
  }

  &__log-pagination {
    display: flex;
    justify-content: flex-end;
  }

  &__exception {
    max-height: 320px;
    padding: 8px;
    margin: 0;
    overflow: auto;
    font-family:
      ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: 12px;
    color: var(--el-color-danger);
    background: var(--el-fill-color-light);
    border-radius: 6px;
    white-space: pre-wrap;
    word-break: break-word;
  }
}

.text-g-400 {
  color: var(--el-text-color-placeholder);
}
</style>
