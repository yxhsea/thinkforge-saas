import { request } from "@utils";

const MonitorAPI = {
  /** 服务器监控 */
  getServerInfo() {
    return request<ApiResponse<ServerInfo>>({
      url: "/monitor/server",
      method: "get",
    });
  },

  /** 在线用户列表 */
  getOnlineList() {
    return request<ApiResponse<OnlineUser[]>>({
      url: "/monitor/online/list",
      method: "get",
    });
  },

  /** 强制下线 */
  kickOnline(sessionId: string) {
    return request<ApiResponse>({
      url: `/monitor/online/kick/${sessionId}`,
      method: "delete",
    });
  },

  /** 缓存监控 */
  getCacheInfo() {
    return request<ApiResponse<CacheInfo>>({
      url: "/monitor/cache",
      method: "get",
    });
  },
};

export default MonitorAPI;

export interface ServerInfo {
  cpu: {
    load_1: number;
    load_5: number;
    load_15: number;
    cores: number;
  };
  memory: {
    total: number;
    used: number;
    free: number;
    usage_percent: number;
  };
  disk: {
    total: number;
    used: number;
    free: number;
    usage_percent: number;
  };
  system: {
    os: string;
    php_version: string;
    server_software: string;
    hostname: string;
    project_path: string;
    start_time: string;
  };
}

export interface OnlineUser {
  session_id: string;
  user_id: number;
  username: string;
  login_ip: string;
  login_time: string;
  expire_time: string;
}

export interface CacheInfo {
  version: string;
  os: string;
  uptime_days: number;
  connected_clients: number;
  blocked_clients: number;
  used_memory: number;
  used_memory_rss: number;
  used_memory_peak: number;
  total_commands: number;
  ops_per_sec: number;
  keyspace_hits: number;
  keyspace_misses: number;
  hit_rate: number;
}
