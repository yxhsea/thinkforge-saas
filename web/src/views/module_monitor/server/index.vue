<!-- 服务器监控仪表盘：CPU / 内存 / 磁盘 3 张 KPI 卡片 + 系统信息表 -->
<template>
  <div class="server-monitor-page">
    <!-- 顶部工具栏 -->
    <div class="server-monitor-toolbar">
      <div class="server-monitor-toolbar__title">
        <FaSvgIcon icon="ri:server-line" class="text-xl text-theme" />
        <span>服务器监控</span>
        <ElTag v-if="lastUpdated" size="small" type="info" class="ml-2">
          {{ lastUpdated }} 已刷新
        </ElTag>
      </div>
      <div class="server-monitor-toolbar__actions">
        <ElTooltip content="自动刷新（30 秒）" placement="top">
          <ElSwitch v-model="autoRefresh" inline-prompt active-text="自动" inactive-text="手动" />
        </ElTooltip>
        <ElButton type="primary" :icon="Refresh" :loading="loading" @click="fetchData">
          刷新
        </ElButton>
      </div>
    </div>

    <!-- 三张 KPI 卡片 -->
    <ElRow :gutter="16" class="server-monitor-cards" v-loading="loading">
      <ElCol :xs="24" :sm="24" :md="8" :lg="8" :xl="8">
        <div class="fa-card server-kpi-card server-kpi-card--indigo">
          <div class="server-kpi-card__header">
            <div class="server-kpi-card__icon server-kpi-card__icon--indigo">
              <FaSvgIcon icon="ri:cpu-line" class="text-2xl" />
            </div>
            <div class="server-kpi-card__meta">
              <p class="server-kpi-card__title">CPU 负载</p>
              <p class="server-kpi-card__desc">{{ cpuLoadDesc }}</p>
            </div>
          </div>
          <div class="server-kpi-card__body">
            <FaCountTo
              class="server-kpi-card__value"
              :target="cpuLoadPercent"
              :duration="1200"
              :decimals="1"
              suffix="%"
            />
            <ElProgress
              :percentage="cpuLoadPercent"
              :stroke-width="8"
              :show-text="false"
              :color="pickColor(cpuLoadPercent)"
              class="server-kpi-card__progress"
            />
            <div class="server-kpi-card__footer">
              <span>1min: {{ formatNumber(serverInfo?.cpu?.load_1) }}</span>
              <span>5min: {{ formatNumber(serverInfo?.cpu?.load_5) }}</span>
              <span>15min: {{ formatNumber(serverInfo?.cpu?.load_15) }}</span>
            </div>
          </div>
        </div>
      </ElCol>

      <ElCol :xs="24" :sm="24" :md="8" :lg="8" :xl="8">
        <div class="fa-card server-kpi-card server-kpi-card--pink">
          <div class="server-kpi-card__header">
            <div class="server-kpi-card__icon server-kpi-card__icon--pink">
              <FaSvgIcon icon="ri:cpu-fill" class="text-2xl" />
            </div>
            <div class="server-kpi-card__meta">
              <p class="server-kpi-card__title">内存使用</p>
              <p class="server-kpi-card__desc">
                {{ formatBytes(serverInfo?.memory?.used) }} /
                {{ formatBytes(serverInfo?.memory?.total) }}
              </p>
            </div>
          </div>
          <div class="server-kpi-card__body">
            <FaCountTo
              class="server-kpi-card__value"
              :target="memoryPercent"
              :duration="1200"
              :decimals="1"
              suffix="%"
            />
            <ElProgress
              :percentage="memoryPercent"
              :stroke-width="8"
              :show-text="false"
              :color="pickColor(memoryPercent)"
              class="server-kpi-card__progress"
            />
            <div class="server-kpi-card__footer">
              <span>已用 {{ formatBytes(serverInfo?.memory?.used) }}</span>
              <span>剩余 {{ formatBytes(serverInfo?.memory?.free) }}</span>
            </div>
          </div>
        </div>
      </ElCol>

      <ElCol :xs="24" :sm="24" :md="8" :lg="8" :xl="8">
        <div class="fa-card server-kpi-card server-kpi-card--mint">
          <div class="server-kpi-card__header">
            <div class="server-kpi-card__icon server-kpi-card__icon--mint">
              <FaSvgIcon icon="ri:hard-drive-2-line" class="text-2xl" />
            </div>
            <div class="server-kpi-card__meta">
              <p class="server-kpi-card__title">磁盘使用</p>
              <p class="server-kpi-card__desc">
                {{ formatBytes(serverInfo?.disk?.used) }} /
                {{ formatBytes(serverInfo?.disk?.total) }}
              </p>
            </div>
          </div>
          <div class="server-kpi-card__body">
            <FaCountTo
              class="server-kpi-card__value"
              :target="diskPercent"
              :duration="1200"
              :decimals="1"
              suffix="%"
            />
            <ElProgress
              :percentage="diskPercent"
              :stroke-width="8"
              :show-text="false"
              :color="pickColor(diskPercent)"
              class="server-kpi-card__progress"
            />
            <div class="server-kpi-card__footer">
              <span>已用 {{ formatBytes(serverInfo?.disk?.used) }}</span>
              <span>剩余 {{ formatBytes(serverInfo?.disk?.free) }}</span>
            </div>
          </div>
        </div>
      </ElCol>
    </ElRow>

    <!-- 系统信息 -->
    <ElCard class="server-system-card">
      <template #header>
        <div class="server-system-card__header">
          <FaSvgIcon icon="ri:information-line" class="text-lg text-theme" />
          <span>系统信息</span>
        </div>
      </template>
      <ElDescriptions :column="2" border v-loading="loading">
        <ElDescriptionsItem label="操作系统">
          {{ serverInfo?.system?.os || "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="主机名">
          {{ serverInfo?.system?.hostname || "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="PHP 版本">
          {{ serverInfo?.system?.php_version || "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="Web 服务">
          {{ serverInfo?.system?.server_software || "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="项目路径" :span="2">
          <span class="server-system-card__mono">
            {{ serverInfo?.system?.project_path || "—" }}
          </span>
        </ElDescriptionsItem>
        <ElDescriptionsItem label="启动时间" :span="2">
          {{ serverInfo?.system?.start_time || "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="CPU 核心数">
          {{ serverInfo?.cpu?.cores ?? "—" }}
        </ElDescriptionsItem>
        <ElDescriptionsItem label="内存总量">
          {{ formatBytes(serverInfo?.memory?.total) }}
        </ElDescriptionsItem>
      </ElDescriptions>
    </ElCard>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch } from "vue";
import { ElMessage } from "element-plus";
import { Refresh } from "@element-plus/icons-vue";
import MonitorAPI, { type ServerInfo } from "@/api/module_monitor/monitor";

defineOptions({ name: "MonitorServer", inheritAttrs: false });

const serverInfo = ref<ServerInfo | null>(null);
const loading = ref(false);
const autoRefresh = ref(true);
const lastUpdated = ref("");

let timer: ReturnType<typeof setInterval> | null = null;
const REFRESH_INTERVAL = 30_000;

const cpuLoadPercent = computed(() => {
  const info = serverInfo.value;
  if (!info) return 0;
  const cores = info.cpu.cores || 1;
  const raw = (info.cpu.load_1 / cores) * 100;
  return clampPercent(raw);
});

const cpuLoadDesc = computed(() => {
  const info = serverInfo.value;
  if (!info) return "—";
  return `共 ${info.cpu.cores} 核`;
});

const memoryPercent = computed(() => clampPercent(serverInfo.value?.memory?.usage_percent ?? 0));
const diskPercent = computed(() => clampPercent(serverInfo.value?.disk?.usage_percent ?? 0));

function clampPercent(v: number): number {
  if (!Number.isFinite(v)) return 0;
  return Math.max(0, Math.min(100, Number(v.toFixed(1))));
}

function pickColor(percent: number): string {
  if (percent >= 85) return "#F56C6C";
  if (percent >= 65) return "#E6A23C";
  return "#6366F1";
}

function formatBytes(bytes?: number): string {
  if (bytes == null || Number.isNaN(bytes)) return "—";
  if (bytes === 0) return "0 B";
  const units = ["B", "KB", "MB", "GB", "TB", "PB"];
  const idx = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
  const val = bytes / Math.pow(1024, idx);
  return `${val.toFixed(val >= 100 ? 0 : val >= 10 ? 1 : 2)} ${units[idx]}`;
}

function formatNumber(v?: number, decimals = 2): string {
  if (v == null || Number.isNaN(v)) return "—";
  return Number(v).toFixed(decimals);
}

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
    const res = await MonitorAPI.getServerInfo();
    serverInfo.value = res.data.data ?? null;
    lastUpdated.value = nowLabel();
  } catch (err) {
    console.error("[MonitorServer] getServerInfo error", err);
    ElMessage.error("获取服务器信息失败");
  } finally {
    loading.value = false;
  }
}

function startTimer() {
  stopTimer();
  timer = setInterval(() => {
    void fetchData();
  }, REFRESH_INTERVAL);
}

function stopTimer() {
  if (timer !== null) {
    clearInterval(timer);
    timer = null;
  }
}

watch(autoRefresh, (v) => {
  if (v) startTimer();
  else stopTimer();
});

onMounted(() => {
  void fetchData();
  if (autoRefresh.value) startTimer();
});

onBeforeUnmount(() => {
  stopTimer();
});
</script>

<style scoped lang="scss">
.server-monitor-page {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.server-monitor-toolbar {
  display: flex;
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
    align-items: center;
    gap: 12px;
  }
}

.server-monitor-cards {
  margin: 0 -8px;
}

.server-monitor-cards > .el-col {
  padding: 0 8px 16px;
}

.server-kpi-card {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
  overflow: hidden;
  border-radius: 16px;
  transition: transform 0.2s ease;

  &:hover {
    transform: translateY(-2px);
  }

  &__header {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  &__icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    color: #fff;
    border-radius: 12px;

    &--indigo {
      background: linear-gradient(135deg, #6366f1, #818cf8);
    }

    &--pink {
      background: linear-gradient(135deg, #ec4899, #f9a8d4);
    }

    &--mint {
      background: linear-gradient(135deg, #10b981, #6ee7b7);
    }
  }

  &__meta {
    display: flex;
    flex-direction: column;
    gap: 2px;
  }

  &__title {
    margin: 0;
    font-size: 14px;
    color: var(--el-text-color-secondary);
  }

  &__desc {
    margin: 0;
    font-size: 12px;
    color: var(--el-text-color-placeholder);
  }

  &__body {
    display: flex;
    flex-direction: column;
    gap: 10px;
  }

  &__value {
    font-size: 30px;
    font-weight: 600;
    color: var(--el-text-color-primary);
  }

  &__progress {
    :deep(.el-progress-bar__outer) {
      background: var(--el-fill-color-light);
    }
  }

  &__footer {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    color: var(--el-text-color-secondary);
  }
}

.server-system-card {
  border-radius: 16px;

  &__header {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    font-weight: 600;
    color: var(--el-text-color-primary);
  }

  &__mono {
    font-family:
      ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace;
    font-size: 13px;
    color: var(--el-text-color-regular);
  }
}
</style>
