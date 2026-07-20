import { request } from "@utils";

const API_PATH = "/platform/tenant";

const SelfServiceAPI = {
  getAvailablePackages() {
    return request<ApiResponse<{ packages: AvailablePackage[] }>>({
      url: `${API_PATH}/package/available`, method: "get",
    });
  },
  createOrder(body: { package_id: number; order_type: string; pay_method?: string }) {
    return request<ApiResponse<{ order_id: number; amount: number }>>({
      url: `${API_PATH}/order/create`, method: "post", data: body,
    });
  },
  listMyOrders(query?: PageQuery) {
    return request<ApiResponse<PageResult<SelfServiceOrderItem>>>({
      url: `${API_PATH}/order/list`, method: "get", params: query,
    });
  },
  detailMyOrder(orderId: number) {
    return request<ApiResponse<SelfServiceOrderItem>>({
      url: `${API_PATH}/order/detail/${orderId}`, method: "get",
    });
  },
  getWorkspace() {
    return request<ApiResponse<WorkspaceData>>({
      url: `${API_PATH}/workspace`, method: "get",
    });
  },
};

export default SelfServiceAPI;

export interface AvailablePackage {
  id: number; name: string; price: number; period: string; trial_days: number;
  max_users: number; max_roles: number; max_depts: number; max_storage_mb: number;
  description: string | null; is_current: boolean; available_actions: string[];
}
export interface SelfServiceOrderItem {
  id: number; order_no: string; package_name: string; order_type: string;
  amount: number; status: number; pay_method?: string; pay_time?: string; created_at: string;
}
export interface WorkspaceData {
  tenant: { id: number; name: string; code: string; status: number; status_label: string; start_time: string|null; end_time: string|null; days_remaining: number };
  package: { id: number; name: string; price: number; period: string } | null;
  quota: { max_users: number; max_roles: number; max_depts: number; current_users: number; current_roles: number; current_depts: number; usage_percent: { users: number; roles: number; depts: number } };
  recent_orders: { id: number; order_no: string; amount: number; order_type: string; status: number; created_at: string|null }[];
}
