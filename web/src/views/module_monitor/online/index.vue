<!-- 在线用户：会话列表 + 强制下线 -->
<template>
  <div class="fa-full-height online-monitor-page">
    <!-- 顶部工具栏 -->
    <div class="online-monitor-toolbar">
      <div class="online-monitor-toolbar__title">
        <FaSvgIcon icon="ri:group-line" class="text-xl text-theme" />
        <span>在线用户</span>
        <ElTag size="small" type="primary" class="ml-2" round>
          {{ filteredData.length }} 位在线
        </ElTag>
        <ElTag v-if="lastUpdated" size="small" type="info" class="ml-1">
          {{ lastUpdated }} 已刷新
        </ElTag>
      </div>
      <div class="online-monitor-toolbar__actions">
        <ElInput
          v-model="keyword"
          :prefix-icon="Search"
          placeholder="用户名 / IP / 会话ID"
          clearable
          class="online-monitor-toolbar__search"
        />
        <ElButton type="primary" :icon="Refresh" :loading="loading" @click="fetchData">
          刷新
        </ElButton>
      </div>
    </div>

    <ElCard class="fa-table-card online-monitor-table-card">
      <ElTable
        v-loading="loading"
        :data="pagedData"
        border
        stripe
        row-key="session_id"
        empty-text="暂无在线用户"
      >
        <ElTableColumn label="序号" type="index" width="60" align="center" />
        <ElTableColumn
          prop="session_id"
          label="会话 ID"
          min-width="220"
          show-overflow-tooltip
        >
          <template #default="{ row }">
            <span class="online-monitor-mono">{{ row.session_id }}</span>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="username" label="用户名" min-width="140" show-overflow-tooltip>
          <template #default="{ row }">
            <div class="online-monitor-user">
              <div class="online-monitor-user__avatar">
                {{ (row.username || "?").slice(0, 1).toUpperCase() }}
              </div>
              <span>{{ row.username || "—" }}</span>
            </div>
          </template>
        </ElTableColumn>
        <ElTableColumn prop="login_ip" label="登录 IP" min-width="140" show-overflow-tooltip>
          <template #default="{ row }">
            <ElTag type="info" size="small">{{ row.login_ip || "—" }}</ElTag>
          </template>
        </ElTableColumn>
        <ElTableColumn
          prop="login_time"
          label="登录时间"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn
          prop="expire_time"
          label="到期时间"
          min-width="180"
          show-overflow-tooltip
        />
        <ElTableColumn label="操作" width="140" fixed="right" align="center">
          <template #default="{ row }">
            <ElButton
              v-hasPerm="['module_monitor:online:kick']"
              type="danger"
              size="small"
              plain
              :icon="CircleClose"
              :loading="kickingId === row.session_id"
              @click="handleKick(row)"
            >
              强制下线
            </ElButton>
          </template>
        </ElTableColumn>
      </ElTable>

      <div class="online-monitor-table-card__footer">
        <ElPagination
          v-model:current-page="pagination.current"
          v-model:page-size="pagination.size"
          :page-sizes="[10, 20, 50, 100]"
          :total="filteredData.length"
          background
          layout="total, sizes, prev, pager, next, jumper"
        />
      </div>
    </ElCard>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, reactive, onMounted } from "vue";
import { ElMessage, ElMessageBox } from "element-plus";
import { Refresh, Search, CircleClose } from "@element-plus/icons-vue";
import MonitorAPI, { type OnlineUser } from "@/api/module_monitor/monitor";

defineOptions({ name: "MonitorOnline", inheritAttrs: false });

const data = ref<OnlineUser[]>([]);
const loading = ref(false);
const kickingId = ref<string | null>(null);
const keyword = ref("");
const lastUpdated = ref("");

const pagination = reactive({
  current: 1,
  size: 20,
});

const filteredData = computed(() => {
  const kw = keyword.value.trim().toLowerCase();
  if (!kw) return data.value;
  return data.value.filter((row) => {
    return (
      (row.username || "").toLowerCase().includes(kw) ||
      (row.login_ip || "").toLowerCase().includes(kw) ||
      (row.session_id || "").toLowerCase().includes(kw)
    );
  });
});

const pagedData = computed(() => {
  const start = (pagination.current - 1) * pagination.size;
  return filteredData.value.slice(start, start + pagination.size);
});

function padTwo(n: number): string {
  return n < 10 ? `0${n}` : String(n);
}

function nowLabel(): string {
  const d = new Date();
  return `${padTwo(d.getHours())}:${padTwo(d.getMinutes())}:${padTwo(d.getSeconds())}`;
}

async function fetchData() {
  loading.value = true;
  try {
    const res = await MonitorAPI.getOnlineList();
    data.value = res.data.data ?? [];
    lastUpdated.value = nowLabel();
  } catch (err) {
    console.error("[MonitorOnline] getOnlineList error", err);
    ElMessage.error("获取在线用户列表失败");
  } finally {
    loading.value = false;
  }
}

async function handleKick(row: OnlineUser) {
  try {
    await ElMessageBox.confirm(
      `确定将【${row.username || row.session_id}】强制下线吗？该操作不可撤销。`,
      "强制下线",
      { type: "warning", confirmButtonText: "确定强退", cancelButtonText: "取消" }
    );
  } catch {
    return;
  }
  kickingId.value = row.session_id;
  try {
    await MonitorAPI.kickOnline(row.session_id);
    ElMessage.success("强制下线成功");
    await fetchData();
  } catch (err) {
    console.error("[MonitorOnline] kickOnline error", err);
    ElMessage.error("强制下线失败");
  } finally {
    kickingId.value = null;
  }
}

onMounted(() => {
  void fetchData();
});
</script>

<style scoped lang="scss">
.online-monitor-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.online-monitor-toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  padding: 12px 16px;
  background: var(--el-bg-color);
  border-radius: 16px;
  box-shadow: 0 1px 2px rgb(0 0 0 / 4%);

  &__title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 16px;
    font-weight: 600;
    color: var(--el-text-color-primary);
  }

  &__actions {
    display: flex;
    gap: 12px;
    align-items: center;
  }

  &__search {
    width: 260px;
  }
}

.online-monitor-table-card {
  border-radius: 16px;

  &__footer {
    display: flex;
    justify-content: flex-end;
    margin-top: 12px;
  }
}

.online-monitor-mono {
  font-family:
    ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
  font-size: 12px;
  color: var(--el-text-color-regular);
}

.online-monitor-user {
  display: flex;
  align-items: center;
  gap: 8px;

  &__avatar {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    font-size: 12px;
    font-weight: 600;
    color: #fff;
    background: linear-gradient(135deg, #6366f1, #a855f7);
    border-radius: 50%;
  }
}
</style>
