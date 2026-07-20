<!-- 文件管理：Fa 布局 + 目录导航 + 文件上传 + 文件夹操作 -->
<template>
  <div class="fa-full-height">
    <!-- 搜索区域 -->
    <ElCard v-show="showSearchBar" class="search-card" style="margin-bottom: 12px">
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-3">
          <span class="text-g-600">关键词</span>
          <ElInput
            v-model="keyword"
            placeholder="请输入文件名或目录名"
            clearable
            style="width: 300px"
            @clear="handleSearch"
            @keyup.enter="handleSearch"
          />
        </div>
        <div class="flex gap-2">
          <ElButton @click="handleSearch">
            <template #icon><ElIcon><Search /></ElIcon></template>
            查询
          </ElButton>
          <ElButton @click="keyword = ''; handleSearch()">
            <template #icon><ElIcon><RefreshLeft /></ElIcon></template>
            重置
          </ElButton>
        </div>
      </div>
    </ElCard>

    <ElCard class="fa-table-card">
      <!-- 面包屑导航 -->
      <div class="file-breadcrumb">
        <ElBreadcrumb separator="/">
          <ElBreadcrumbItem @click="navigateToPath('')">
            <ElIcon><HomeFilled /></ElIcon>
            资源根目录
          </ElBreadcrumbItem>
          <ElBreadcrumbItem
            v-for="(part, index) in pathParts"
            :key="index"
            @click="navigateToPath(pathParts.slice(0, index + 1).join('/'))"
          >
            {{ part }}
          </ElBreadcrumbItem>
        </ElBreadcrumb>
      </div>

      <!-- 工具栏 -->
      <FaTableHeader
        v-model:columns="columnChecks"
        v-model:showSearchBar="showSearchBar"
        :loading="loading"
        @refresh="refreshData"
      >
        <template #left>
          <div class="file-toolbar">
            <ElUpload
              ref="uploadRef"
              :action="`${uploadAction}`"
              :headers="uploadHeaders"
              :data="{ path: currentPath }"
              :show-file-list="false"
              :on-success="handleUploadSuccess"
              :on-error="handleUploadError"
              :before-upload="beforeUpload"
              :disabled="uploadLoading"
              v-hasPerm="['module_monitor:file:upload']"
            >
              <ElButton
                type="primary"
                :icon="Upload"
                :loading="uploadLoading"
              >
                上传文件
              </ElButton>
            </ElUpload>

            <ElButton
              type="success"
              :icon="FolderAdd"
              :loading="createFolderLoading"
              @click="handleCreateFolder"
              v-hasPerm="['module_monitor:file:mkdir']"
            >
              新建文件夹
            </ElButton>

            <ElButton
              type="danger"
              :icon="Delete"
              :loading="batchDeleting"
              :disabled="selectedIds.length === 0"
              @click="handleBatchDelete"
              v-hasPerm="['module_monitor:file:delete']"
            >
              批量删除 ({{ selectedIds.length }})
            </ElButton>
          </div>
        </template>
      </FaTableHeader>

      <!-- 文件列表 -->
      <FaTable
        ref="faTableRef"
        :loading="loading"
        :data="data"
        :columns="columns"
        :pagination="false"
        @selection-change="onTableSelectionChange"
      />
    </ElCard>

    <!-- 新建文件夹弹窗 -->
    <ElDialog
      v-model="folderDialogVisible"
      title="新建文件夹"
      width="480px"
      :close-on-click-modal="false"
    >
      <ElForm
        ref="folderFormRef"
        :model="folderForm"
        :rules="folderRules"
        label-width="90px"
      >
        <ElFormItem label="文件夹名称" prop="name">
          <ElInput
            v-model="folderForm.name"
            placeholder="请输入文件夹名称"
            maxlength="50"
            clearable
          />
        </ElFormItem>
      </ElForm>
      <template #footer>
        <ElButton @click="folderDialogVisible = false">取消</ElButton>
        <ElButton
          type="primary"
          :loading="createFolderLoading"
          @click="handleFolderSubmit"
        >
          确定
        </ElButton>
      </template>
    </ElDialog>
  </div>
</template>

<script setup lang="ts">
import { ref, reactive, computed, h, onMounted } from "vue";
import { ElMessage, ElMessageBox } from "element-plus";
import {
  HomeFilled,
  Search,
  Upload,
  FolderAdd,
  Delete,
  Download,
  Folder,
  Document,
  RefreshLeft,
} from "@element-plus/icons-vue";
import { useTable } from "@/hooks/core/useTable";
import { useTableSelection } from "@/hooks/core/useTableSelection";
import { confirmBatchDelete } from "@/hooks/core/useConfirm";
import { renderTableOperationCell, type TableOperationAction } from "@utils";
import FileAPI, { type FileItem, type FileListQuery } from "@/api/module_monitor/file";
import type { FormInstance } from "element-plus";
import { Auth } from "@/utils/auth";

defineOptions({ name: "MonitorFile", inheritAttrs: false });

// ─── 路径导航 ───
const currentPath = ref("/");
const keyword = ref("");

const pathParts = computed(() => {
  if (!currentPath.value) return [];
  return currentPath.value.split("/").filter(Boolean);
});

function navigateToPath(path: string) {
  currentPath.value = path;
  void getData();
}

function handleSearch() {
  void getData();
}

// ─── 上传文件 ───
const uploadRef = ref();
const uploadLoading = ref(false);
const uploadAction = computed(() => {
  return `${import.meta.env.VITE_API_BASE_URL}/system/monitor/file/upload`;
});
const uploadHeaders = computed(() => ({
  Authorization: `Bearer ${Auth.getAccessToken()}`,
}));

function beforeUpload(file: File) {
  const maxSize = 100 * 1024 * 1024; // 100MB
  if (file.size > maxSize) {
    ElMessage.error("文件大小不能超过 100MB");
    return false;
  }
  uploadLoading.value = true;
  return true;
}

function handleUploadSuccess(response: any) {
  uploadLoading.value = false;
  if (response.code === 0) {
    ElMessage.success("上传成功");
    void getData();
  } else {
    ElMessage.error(response.msg || "上传失败");
  }
}

function handleUploadError(error: any) {
  uploadLoading.value = false;
  console.error("[FileUpload] error:", error);
  ElMessage.error("上传失败");
}

// ─── 新建文件夹 ───
const folderDialogVisible = ref(false);
const folderFormRef = ref<FormInstance>();
const createFolderLoading = ref(false);
const folderForm = reactive({
  name: "",
});

const folderRules = {
  name: [
    { required: true, message: "请输入文件夹名称", trigger: "blur" },
    {
      pattern: /^[^/\\:*?"<>|]+$/,
      message: "文件夹名称不能包含特殊字符: / \\ : * ? \" < > |",
      trigger: "blur",
    },
  ],
};

function handleCreateFolder() {
  folderForm.name = "";
  folderDialogVisible.value = true;
}

async function handleFolderSubmit() {
  if (!folderFormRef.value) return;
  try {
    await folderFormRef.value.validate();
  } catch {
    return;
  }

  createFolderLoading.value = true;
  try {
    await FileAPI.createFolder(folderForm.name, currentPath.value);
    ElMessage.success("创建成功");
    folderDialogVisible.value = false;
    void getData();
  } catch (err) {
    console.error("[CreateFolder] error:", err);
    ElMessage.error("创建失败");
  } finally {
    createFolderLoading.value = false;
  }
}

// ─── 表格多选 ───
const faTableRef = ref<{ elTableRef?: { clearSelection: () => void } } | null>(null);
const { selectedIds, batchDeleting, onTableSelectionChange } = useTableSelection<FileItem>();

// ─── 操作：进入、下载、删除 ───
function handleEnterFolder(row: FileItem) {
  if (row.is_dir === 1) {
    currentPath.value = row.full_path;
    void getData();
  }
}

function handleDownload(row: FileItem) {
  const url = FileAPI.downloadFile(row.id);
  window.open(url, "_blank");
}

async function handleDelete(row: FileItem) {
  try {
    await ElMessageBox.confirm(
      `确定删除 "${row.name}" 吗？${row.is_dir === 1 ? "此操作将删除该文件夹及其所有内容。" : ""}`,
      "删除确认",
      {
        confirmButtonText: "确定",
        cancelButtonText: "取消",
        type: "warning",
      }
    );
    await FileAPI.deleteFiles([row.id]);
    ElMessage.success("删除成功");
    void getData();
  } catch (err) {
    if (err !== "cancel") {
      console.error("[DeleteFile] error:", err);
      ElMessage.error("删除失败");
    }
  }
}

async function handleBatchDelete() {
  if (selectedIds.value.length === 0) {
    ElMessage.warning("请选择要删除的文件或文件夹");
    return;
  }

  await confirmBatchDelete(
    selectedIds.value.length,
    async () => {
      batchDeleting.value = true;
      try {
        await FileAPI.deleteFiles(selectedIds.value as number[]);
        ElMessage.success("删除成功");
        faTableRef.value?.elTableRef?.clearSelection();
        void getData();
      } catch (err) {
        console.error("[BatchDelete] error:", err);
        ElMessage.error("删除失败");
      } finally {
        batchDeleting.value = false;
      }
    },
    () => {
      batchDeleting.value = false;
    }
  );
}

// ─── 表格 ───
const showSearchBar = ref(true); // 默认显示搜索区域

const {
  columns,
  columnChecks,
  data,
  loading,
  pagination,
  getData,
} = useTable({
  core: {
    apiFn: async (params: any) => {
      const query: FileListQuery = {
        path: currentPath.value,
        keyword: keyword.value || undefined,
      };
      const res = await FileAPI.listFiles(query);
      // res.data = ApiResponse<FileListResult>
      // res.data.data = FileListResult {items, total, current_path}
      return {
        items: res.data.data.items,
        total: res.data.data.total,
        page_no: 1,
        page_size: res.data.data.total,
      };
    },
    apiParams: {} as any,
    columnsFactory: () => [
      { type: "selection", width: 48, fixed: "left" },
      { type: "index", width: 56, label: "序号" },
      {
        prop: "name",
        label: "名称",
        minWidth: 280,
        showOverflowTooltip: true,
        render: (row: FileItem) => {
          const icon = row.is_dir === 1 ? Folder : Document;
          const color = row.is_dir === 1 ? "#409eff" : "#909399";
          const cursor = row.is_dir === 1 ? "pointer" : "default";
          
          return h(
            "div",
            {
              style: {
                display: "flex",
                alignItems: "center",
                cursor,
              },
              onClick: () => {
                if (row.is_dir === 1) {
                  handleEnterFolder(row);
                }
              },
            },
            [
              h(ElIcon, { size: 18, color, style: { marginRight: "8px" } }, () => h(icon)),
              h("span", row.name),
            ]
          );
        },
      },
      {
        prop: "size_formatted",
        label: "大小",
        width: 120,
        align: "right",
        render: (row: FileItem) => {
          return row.is_dir === 1 ? "—" : row.size_formatted;
        },
      },
      {
        prop: "updated_time",
        label: "修改时间",
        width: 170,
        showOverflowTooltip: true,
      },
      {
        prop: "operations",
        label: "操作",
        width: 160,
        fixed: "right",
        render: (row: FileItem) => {
          const actions: TableOperationAction<FileItem>[] = [];

          if (row.is_dir === 1) {
            // 文件夹操作
            actions.push({
              text: "进入",
              type: "primary",
              link: true,
              perm: ["module_monitor:file:list"],
              onClick: () => handleEnterFolder(row),
            });
            actions.push({
              text: "删除",
              type: "danger",
              link: true,
              perm: ["module_monitor:file:delete"],
              onClick: () => handleDelete(row),
            });
          } else {
            // 文件操作
            actions.push({
              text: "下载",
              type: "primary",
              link: true,
              icon: Download,
              perm: ["module_monitor:file:download"],
              onClick: () => handleDownload(row),
            });
            actions.push({
              text: "删除",
              type: "danger",
              link: true,
              perm: ["module_monitor:file:delete"],
              onClick: () => handleDelete(row),
            });
          }

          return renderTableOperationCell(actions, row);
        },
      },
    ],
  },
});

onMounted(() => {
  void getData();
});
</script>

<style scoped lang="scss">
.file-breadcrumb {
  margin-bottom: 16px;
  padding: 12px 16px;
  background: var(--el-bg-color-page);
  border-radius: 8px;

  :deep(.el-breadcrumb__item) {
    cursor: pointer;
    
    &:hover .el-breadcrumb__inner {
      color: var(--el-color-primary);
    }

    &:last-child {
      cursor: default;
      
      .el-breadcrumb__inner {
        color: var(--el-text-color-regular);
      }

      &:hover .el-breadcrumb__inner {
        color: var(--el-text-color-regular);
      }
    }
  }

  .el-icon {
    margin-right: 4px;
    vertical-align: middle;
  }
}

.file-toolbar {
  display: flex;
  align-items: center;
  gap: 8px;
}

:deep(.fa-table-card) {
  .el-card__body {
    padding: 16px;
  }
}
</style>
