import { request } from "@utils";

const API_PATH = "/dashboard";

export const DashboardAPI = {
  overview: () => request({ url: `${API_PATH}/overview`, method: "get" }),
  salesTrend: () => request({ url: `${API_PATH}/sales/trend`, method: "get" }),
  realtime: () => request({ url: `${API_PATH}/realtime`, method: "get" }),
};
