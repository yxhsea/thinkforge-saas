<template>
  <div class="fa-full-height">
    <!-- 搜索栏 -->
    <FaSearchBar
      v-model="searchForm"
      :items="searchItems"
      @search="handleSearch"
      @reset="onResetSearch"
    />

    <!-- 表格区 -->
    <ElCard class="fa-table-card">
      <FaTableHeader
        v-model:columns="columnChecks"
        v-model:showSearchBar="showSearchBar"
        :loading="loading"
        @refresh="fetchData"
      >
        <template #left>
          <FaTableHeaderLeft
            :remove-ids="selectedIds"
            :perm-create="['module_article:category:create']"
            :perm-delete="['module_article:category:delete']"
            @add="openAddDialog"
            @delete="handleBatchDelete"
          />
        </template>
      </FaTableHeader>

      <FaTable
        v-loading="loading"
        :data="data"
        :columns="columns"
        :pagination="pagination"
        @selection-change="onTableSelectionChange"
        @pagination:size-change="handleSizeChange"
        @pagination:current-change="handleCurrentChange"
      />
    </ElCard>

    <!-- 新增/编辑弹窗 -->
    <FaDialog
      v-model="dialogVisible"
      :title="dialogTitle"
      :form-mode="dialogMode"
      :width="560"
      @cancel="dialogVisible = false"
      @confirm="handleSubmit"
    >
      <ElForm
        ref="formRef"
        :model="formData"
        :rules="rules"
        label-width="80px"
      >
        <ElFormItem label="分类名称" prop="name">
          <ElInput v-model="formData.name" placeholder="请输入分类名称" maxlength="64" />
        </ElFormItem>
        <ElFormItem label="分类编码" prop="code">
          <ElInput v-model="formData.code" placeholder="请输入分类编码" maxlength="32" />
        </ElFormItem>
        <ElFormItem label="排序" prop="sort">
          <ElInputNumber v-model="formData.sort" :min="0" :max="9999" />
        </ElFormItem>
        <ElFormItem label="状态" prop="status">
          <ElSelect v-model="formData.status" placeholder="请选择状态">
            <ElOption label="启用" :value="1" />
            <ElOption label="禁用" :value="0" />
          </ElSelect>
        </ElFormItem>
        <ElFormItem label="备注" prop="description">
          <ElInput
            v-model="formData.description"
            type="textarea"
            :rows="3"
            placeholder="请输入备注"
            maxlength="255"
          />
        </ElFormItem>
      </ElForm>
    </FaDialog>

    <!-- 详情弹窗 -->
    <FaDialog
      v-model="detailVisible"
      title="分类详情"
      :form-mode="'detail'"
      :width="560"
      @confirm="detailVisible = false"
    >
      <ElDescriptions :column="1" border size="small">
        <ElDescriptionsItem label="分类名称">{{ detailData.name }}</ElDescriptionsItem>
        <ElDescriptionsItem label="分类编码">{{ detailData.code || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="排序">{{ detailData.sort }}</ElDescriptionsItem>
        <ElDescriptionsItem label="状态">
          <ElTag :type="detailData.status === 1 ? 'success' : 'info'" size="small">
            {{ detailData.status === 1 ? '启用' : '禁用' }}
          </ElTag>
        </ElDescriptionsItem>
        <ElDescriptionsItem label="备注">{{ detailData.description || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="创建时间">{{ detailData.created_time }}</ElDescriptionsItem>
        <ElDescriptionsItem label="更新时间">{{ detailData.updated_time }}</ElDescriptionsItem>
      </ElDescriptions>
    </FaDialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive } from "vue";
import { ElMessage, ElMessageBox, ElTag, ElDescriptions, ElDescriptionsItem, type FormInstance, type FormRules } from "element-plus";
import CategoryAPI from "@/api/module_article/category";
import type { CategoryTable, CategoryForm } from "@/api/module_article/category";
import { renderTableOperationCell } from "@utils";

// ==================== 搜索 ====================
const searchForm = ref({
  name: "",
  status: undefined as number | undefined,
});
const showSearchBar = ref(true);

const searchItems = [
  { label: "分类名称", key: "name", type: "input", span: 6 },
  {
    label: "状态",
    key: "status",
    type: "select",
    span: 6,
    props: {
      options: [
        { label: "全部", value: undefined },
        { label: "启用", value: 1 },
        { label: "禁用", value: 0 },
      ],
      clearable: true,
    },
  },
];

const STATUS_MAP: Record<number, { type: string; text: string }> = {
  0: { type: "info", text: "禁用" },
  1: { type: "success", text: "启用" },
};

// ==================== 表格 ====================
const loading = ref(false);
const data = ref<CategoryTable[]>([]);
const selectedIds = ref<number[]>([]);
const selectedRows = ref<CategoryTable[]>([]);
const columnChecks = ref<any[]>([]);

const pagination = reactive({
  currentPage: 1,
  pageSize: 12,
  total: 0,
  pageSizes: [12, 24, 48],
});

const columns = [
  { type: "selection", width: 48 },
  { type: "index", label: "#", width: 56 },
  { prop: "name", label: "分类名称", minWidth: 150 },
  { prop: "code", label: "分类编码", width: 150 },
  { prop: "sort", label: "排序", width: 80 },
  {
    prop: "status",
    label: "状态",
    width: 80,
    status: STATUS_MAP,
  },
  { prop: "created_time", label: "创建时间", width: 170 },
  { prop: "updated_time", label: "更新时间", width: 170 },
  { prop: "operation", label: "操作", width: 200, fixed: "right" },
];

// ==================== 新增/编辑弹窗 ====================
const dialogVisible = ref(false);
const dialogTitle = ref("");
const dialogMode = ref<"create" | "update">("create");
const editId = ref<number | null>(null);
const formRef = ref<FormInstance>();

const formData = reactive<CategoryForm>({
  name: "",
  code: "",
  sort: 0,
  status: 1,
  description: "",
});

const rules: FormRules = {
  name: [{ required: true, message: "请输入分类名称", trigger: "blur" }],
  status: [{ required: true, message: "请选择状态", trigger: "change" }],
};

// ==================== 详情弹窗 ====================
const detailVisible = ref(false);
const detailData = reactive<CategoryTable>({
  id: 0,
  name: "",
  code: "",
  sort: 0,
  status: 1,
  description: "",
  created_time: "",
  updated_time: "",
});

// ==================== 数据获取 ====================
async function fetchData() {
  loading.value = true;
  try {
    const res = await CategoryAPI.getList({
      page_no: pagination.currentPage,
      page_size: pagination.pageSize,
      ...searchForm.value,
    });
    const d = res.data.data;
    data.value = d.items || [];
    pagination.total = d.total || 0;
  } catch {
    data.value = [];
  } finally {
    loading.value = false;
  }
}

function handleSearch() {
  pagination.currentPage = 1;
  fetchData();
}

function onResetSearch() {
  searchForm.value = { name: "", status: undefined };
  handleSearch();
}

function handleSizeChange(size: number) {
  pagination.pageSize = size;
  fetchData();
}

function handleCurrentChange(page: number) {
  pagination.currentPage = page;
  fetchData();
}

function onTableSelectionChange(rows: CategoryTable[]) {
  selectedRows.value = rows;
  selectedIds.value = rows.map((r) => r.id);
}

// ==================== CRUD ====================
function openAddDialog() {
  editId.value = null;
  dialogTitle.value = "新增分类";
  dialogMode.value = "create";
  formData.name = "";
  formData.code = "";
  formData.sort = 0;
  formData.status = 1;
  formData.description = "";
  dialogVisible.value = true;
}

function openEditDialog(row: CategoryTable) {
  editId.value = row.id;
  dialogTitle.value = "编辑分类";
  dialogMode.value = "update";
  formData.name = row.name;
  formData.code = row.code;
  formData.sort = row.sort;
  formData.status = row.status;
  formData.description = row.description;
  dialogVisible.value = true;
}

function openDetailDialog(row: CategoryTable) {
  Object.assign(detailData, row);
  detailVisible.value = true;
}

async function handleSubmit() {
  const valid = await formRef.value?.validate().catch(() => false);
  if (!valid) return;

  try {
    if (editId.value) {
      await CategoryAPI.update(editId.value, { ...formData });
      ElMessage.success("修改成功");
    } else {
      await CategoryAPI.create({ ...formData });
      ElMessage.success("新增成功");
    }
    dialogVisible.value = false;
    fetchData();
  } catch (e: any) {
    ElMessage.error(e?.data?.msg || "操作失败");
  }
}

async function handleDelete(row: CategoryTable) {
  try {
    await ElMessageBox.confirm(`确定删除分类「${row.name}」吗？`, "删除确认", {
      type: "warning",
    });
    await CategoryAPI.delete([row.id]);
    ElMessage.success("删除成功");
    fetchData();
  } catch {
    // 取消
  }
}

async function handleBatchDelete() {
  const names = selectedRows.value.map((r) => r.name).join("、");
  try {
    await ElMessageBox.confirm(`确定删除选中的分类吗？\n${names}`, "批量删除", {
      type: "warning",
    });
    await CategoryAPI.delete(selectedIds.value);
    ElMessage.success("删除成功");
    selectedIds.value = [];
    selectedRows.value = [];
    fetchData();
  } catch {
    // 取消
  }
}

// 操作列渲染
function formatOperationCell(row: CategoryTable) {
  return renderTableOperationCell([
    { key: "detail", label: "详情", artType: "view", run: () => openDetailDialog(row) },
    { key: "edit", label: "编辑", artType: "edit", run: () => openEditDialog(row) },
    { key: "delete", label: "删除", artType: "delete", run: () => handleDelete(row) },
  ]);
}

columns.find((c) => c.prop === "operation")!.formatter = formatOperationCell;

// ==================== 初始化 ====================
fetchData();
</script>
