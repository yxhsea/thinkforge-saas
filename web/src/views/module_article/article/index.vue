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
            :perm-create="['module_article:article:create']"
            :perm-delete="['module_article:article:delete']"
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
      :width="800"
      @cancel="dialogVisible = false"
      @confirm="handleSubmit"
    >
      <ElForm
        ref="formRef"
        :model="formData"
        :rules="rules"
        label-width="100px"
      >
        <ElRow :gutter="16">
          <ElCol :span="12">
            <ElFormItem label="文章标题" prop="title">
              <ElInput v-model="formData.title" placeholder="请输入文章标题" maxlength="255" />
            </ElFormItem>
          </ElCol>
          <ElCol :span="12">
            <ElFormItem label="所属分类" prop="category_id">
              <ElSelect v-model="formData.category_id" placeholder="请选择分类" clearable>
                <ElOption
                  v-for="cat in categoryOptions"
                  :key="cat.id"
                  :label="cat.name"
                  :value="cat.id"
                />
              </ElSelect>
            </ElFormItem>
          </ElCol>
        </ElRow>

        <ElRow :gutter="16">
          <ElCol :span="8">
            <ElFormItem label="来源" prop="source">
              <ElInput v-model="formData.source" placeholder="来源名称" maxlength="64" />
            </ElFormItem>
          </ElCol>
          <ElCol :span="8">
            <ElFormItem label="来源链接" prop="source_url">
              <ElInput v-model="formData.source_url" placeholder="来源URL" maxlength="512" />
            </ElFormItem>
          </ElCol>
          <ElCol :span="8">
            <ElFormItem label="排序" prop="sort">
              <ElInputNumber v-model="formData.sort" :min="0" :max="9999" />
            </ElFormItem>
          </ElCol>
        </ElRow>

        <ElRow :gutter="16">
          <ElCol :span="12">
            <ElFormItem label="状态" prop="status">
              <ElSelect v-model="formData.status" placeholder="请选择状态">
                <ElOption label="草稿" :value="0" />
                <ElOption label="已发布" :value="1" />
                <ElOption label="已下架" :value="2" />
              </ElSelect>
            </ElFormItem>
          </ElCol>
          <ElCol :span="12">
            <ElFormItem label="发布时间" prop="publish_time">
              <ElDatePicker
                v-model="formData.publish_time"
                type="datetime"
                placeholder="选择发布时间"
                format="YYYY-MM-DD HH:mm:ss"
                value-format="YYYY-MM-DD HH:mm:ss"
              />
            </ElFormItem>
          </ElCol>
        </ElRow>

        <ElFormItem label="封面图" prop="cover_image">
          <ElInput v-model="formData.cover_image" placeholder="封面图URL" maxlength="512" />
        </ElFormItem>

        <ElFormItem label="摘要" prop="summary">
          <ElInput
            v-model="formData.summary"
            type="textarea"
            :rows="2"
            placeholder="请输入文章摘要"
            maxlength="512"
          />
        </ElFormItem>

        <ElFormItem label="内容" prop="content">
          <ElInput
            v-model="formData.content"
            type="textarea"
            :rows="8"
            placeholder="请输入文章内容"
          />
        </ElFormItem>
      </ElForm>
    </FaDialog>

    <!-- 详情弹窗 -->
    <FaDialog
      v-model="detailVisible"
      title="文章详情"
      :form-mode="'detail'"
      :width="800"
      @confirm="detailVisible = false"
    >
      <ElDescriptions :column="2" border size="small">
        <ElDescriptionsItem label="文章标题" :span="2">{{ detailData.title }}</ElDescriptionsItem>
        <ElDescriptionsItem label="所属分类">{{ detailData.category_name || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="状态">
          <ElTag :type="STATUS_MAP[detailData.status]?.type ?? 'info'" size="small">
            {{ STATUS_MAP[detailData.status]?.text ?? '未知' }}
          </ElTag>
        </ElDescriptionsItem>
        <ElDescriptionsItem label="排序">{{ detailData.sort }}</ElDescriptionsItem>
        <ElDescriptionsItem label="浏览量">{{ detailData.view_count }}</ElDescriptionsItem>
        <ElDescriptionsItem label="来源">{{ detailData.source || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="来源链接" :span="1">{{ detailData.source_url || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="发布时间">{{ detailData.publish_time || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="创建时间">{{ detailData.created_time }}</ElDescriptionsItem>
        <ElDescriptionsItem label="更新时间">{{ detailData.updated_time }}</ElDescriptionsItem>
        <ElDescriptionsItem label="封面图" :span="2">
          <ElImage
            v-if="detailData.cover_image"
            :src="detailData.cover_image"
            style="width: 200px; height: 120px"
            fit="cover"
            preview-teleported
            :preview-src-list="[detailData.cover_image]"
          />
          <span v-else>-</span>
        </ElDescriptionsItem>
        <ElDescriptionsItem label="摘要" :span="2">{{ detailData.summary || '-' }}</ElDescriptionsItem>
        <ElDescriptionsItem label="内容" :span="2">
          <div style="max-height:300px;overflow-y:auto;white-space:pre-wrap;line-height:1.8;">
            {{ detailData.content || '-' }}
          </div>
        </ElDescriptionsItem>
      </ElDescriptions>
    </FaDialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive } from "vue";
import { ElMessage, ElMessageBox, ElTag, ElDescriptions, ElDescriptionsItem, ElImage, type FormInstance, type FormRules } from "element-plus";
import ArticleAPI from "@/api/module_article/article";
import CategoryAPI from "@/api/module_article/category";
import type { ArticleTable, ArticleForm } from "@/api/module_article/article";
import { renderTableOperationCell } from "@utils";

// ==================== 分类选项 ====================
const categoryOptions = ref<{ id: number; name: string }[]>([]);

async function fetchCategoryOptions() {
  try {
    const res = await CategoryAPI.getOptions();
    categoryOptions.value = res.data.data || [];
  } catch {
    categoryOptions.value = [];
  }
}

// ==================== 搜索 ====================
const searchForm = ref({
  title: "",
  category_id: undefined as number | undefined,
  status: undefined as number | undefined,
});
const showSearchBar = ref(true);

const searchItems = [
  { label: "文章标题", key: "title", type: "input", span: 6 },
  {
    label: "所属分类",
    key: "category_id",
    type: "select",
    span: 6,
    props: {
      options: categoryOptions,
      labelKey: "name",
      valueKey: "id",
      clearable: true,
    },
  },
  {
    label: "状态",
    key: "status",
    type: "select",
    span: 6,
    props: {
      options: [
        { label: "全部", value: undefined },
        { label: "草稿", value: 0 },
        { label: "已发布", value: 1 },
        { label: "已下架", value: 2 },
      ],
      clearable: true,
    },
  },
];

const STATUS_MAP: Record<number, { type: string; text: string }> = {
  0: { type: "warning", text: "草稿" },
  1: { type: "success", text: "已发布" },
  2: { type: "info", text: "已下架" },
};

// ==================== 表格 ====================
const loading = ref(false);
const data = ref<ArticleTable[]>([]);
const selectedIds = ref<number[]>([]);
const selectedRows = ref<ArticleTable[]>([]);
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
  { prop: "title", label: "文章标题", minWidth: 200, showOverflowTooltip: true },
  { prop: "category_name", label: "所属分类", width: 120 },
  {
    prop: "status",
    label: "状态",
    width: 90,
    status: STATUS_MAP,
  },
  { prop: "sort", label: "排序", width: 70 },
  { prop: "view_count", label: "浏览", width: 80 },
  { prop: "publish_time", label: "发布时间", width: 170 },
  { prop: "created_time", label: "创建时间", width: 170 },
  { prop: "operation", label: "操作", width: 200, fixed: "right" },
];

// ==================== 新增/编辑弹窗 ====================
const dialogVisible = ref(false);
const dialogTitle = ref("");
const dialogMode = ref<"create" | "update">("create");
const editId = ref<number | null>(null);
const formRef = ref<FormInstance>();

const formData = reactive<ArticleForm>({
  title: "",
  category_id: undefined,
  cover_image: "",
  summary: "",
  content: "",
  source: "",
  source_url: "",
  sort: 0,
  status: 0,
  publish_time: "",
});

const rules: FormRules = {
  title: [{ required: true, message: "请输入文章标题", trigger: "blur" }],
  status: [{ required: true, message: "请选择状态", trigger: "change" }],
};

// ==================== 详情弹窗 ====================
const detailVisible = ref(false);
const detailData = reactive<ArticleTable>({
  id: 0,
  title: "",
  category_id: 0,
  category_name: "",
  cover_image: "",
  summary: "",
  content: "",
  source: "",
  source_url: "",
  view_count: 0,
  sort: 0,
  status: 0,
  status_text: "",
  publish_time: "",
  created_time: "",
  updated_time: "",
});

// ==================== 数据获取 ====================
async function fetchData() {
  loading.value = true;
  try {
    const res = await ArticleAPI.getList({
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
  searchForm.value = { title: "", category_id: undefined, status: undefined };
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

function onTableSelectionChange(rows: ArticleTable[]) {
  selectedRows.value = rows;
  selectedIds.value = rows.map((r) => r.id);
}

// ==================== CRUD ====================
function resetForm() {
  formData.title = "";
  formData.category_id = undefined;
  formData.cover_image = "";
  formData.summary = "";
  formData.content = "";
  formData.source = "";
  formData.source_url = "";
  formData.sort = 0;
  formData.status = 0;
  formData.publish_time = "";
}

function openAddDialog() {
  editId.value = null;
  dialogTitle.value = "新增文章";
  dialogMode.value = "create";
  resetForm();
  dialogVisible.value = true;
}

function openEditDialog(row: ArticleTable) {
  editId.value = row.id;
  dialogTitle.value = "编辑文章";
  dialogMode.value = "update";
  formData.title = row.title;
  formData.category_id = row.category_id;
  formData.cover_image = row.cover_image;
  formData.summary = row.summary;
  formData.content = row.content;
  formData.source = row.source;
  formData.source_url = row.source_url;
  formData.sort = row.sort;
  formData.status = row.status;
  formData.publish_time = row.publish_time;
  dialogVisible.value = true;
}

function openDetailDialog(row: ArticleTable) {
  Object.assign(detailData, row);
  detailVisible.value = true;
}

async function handleSubmit() {
  const valid = await formRef.value?.validate().catch(() => false);
  if (!valid) return;

  try {
    if (editId.value) {
      await ArticleAPI.update(editId.value, { ...formData });
      ElMessage.success("修改成功");
    } else {
      await ArticleAPI.create({ ...formData });
      ElMessage.success("新增成功");
    }
    dialogVisible.value = false;
    fetchData();
  } catch (e: any) {
    ElMessage.error(e?.data?.msg || "操作失败");
  }
}

async function handleDelete(row: ArticleTable) {
  try {
    await ElMessageBox.confirm(`确定删除文章「${row.title}」吗？`, "删除确认", {
      type: "warning",
    });
    await ArticleAPI.delete([row.id]);
    ElMessage.success("删除成功");
    fetchData();
  } catch {
    // 取消
  }
}

async function handleBatchDelete() {
  const names = selectedRows.value.map((r) => r.title).join("、");
  try {
    await ElMessageBox.confirm(`确定删除选中的文章吗？\n${names}`, "批量删除", {
      type: "warning",
    });
    await ArticleAPI.delete(selectedIds.value);
    ElMessage.success("删除成功");
    selectedIds.value = [];
    selectedRows.value = [];
    fetchData();
  } catch {
    // 取消
  }
}

// 操作列渲染
function formatOperationCell(row: ArticleTable) {
  return renderTableOperationCell([
    { key: "detail", label: "详情", artType: "view", run: () => openDetailDialog(row) },
    { key: "edit", label: "编辑", artType: "edit", run: () => openEditDialog(row) },
    { key: "delete", label: "删除", artType: "delete", run: () => handleDelete(row) },
  ]);
}

columns.find((c) => c.prop === "operation")!.formatter = formatOperationCell;

// ==================== 初始化 ====================
fetchCategoryOptions();
fetchData();
</script>
