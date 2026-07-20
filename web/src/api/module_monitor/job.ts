import { request } from "@utils";

const API_PATH = "/monitor/job";

const JobAPI = {
  listJob(query: JobPageQuery) {
    return request<ApiResponse<PageResult<JobTable>>>({
      url: `${API_PATH}/list`,
      method: "get",
      params: query,
    });
  },

  detailJob(id: number) {
    return request<ApiResponse<JobTable>>({
      url: `${API_PATH}/detail/${id}`,
      method: "get",
    });
  },

  createJob(body: JobForm) {
    return request<ApiResponse>({
      url: `${API_PATH}/create`,
      method: "post",
      data: body,
    });
  },

  updateJob(id: number, body: JobForm) {
    return request<ApiResponse>({
      url: `${API_PATH}/update/${id}`,
      method: "put",
      data: body,
    });
  },

  deleteJob(ids: number[]) {
    return request<ApiResponse>({
      url: `${API_PATH}/delete`,
      method: "delete",
      data: ids,
    });
  },

  /** 批量启用/暂停 */
  statusBatch(ids: number[], status: number) {
    return request<ApiResponse>({
      url: `${API_PATH}/status`,
      method: "patch",
      data: { ids, status },
    });
  },

  /** 立即执行 */
  runJob(id: number) {
    return request<ApiResponse<{ message: string; elapsed_ms: number }>>({
      url: `${API_PATH}/run/${id}`,
      method: "post",
    });
  },

  /** 任务执行日志 */
  listJobLog(query: JobLogPageQuery) {
    return request<ApiResponse<PageResult<JobLogTable>>>({
      url: `${API_PATH}/log/list`,
      method: "get",
      params: query,
    });
  },
};

export default JobAPI;

export interface JobPageQuery extends PageQuery {
  name?: string;
  status?: number;
}

export interface JobTable extends BaseType {
  uuid: string;
  tenant_id: number;
  name: string;
  job_group: string;
  invoke_target: string;
  cron_expression: string;
  misfire_policy: number;
  concurrent: number;
  status: number;
  description?: string;
  last_run_time?: string;
  next_run_time?: string;
}

export interface JobForm extends BaseFormType {
  name: string;
  job_group?: string;
  invoke_target: string;
  cron_expression: string;
  misfire_policy?: number;
  concurrent?: number;
  status?: number;
  description?: string;
}

export interface JobLogPageQuery extends PageQuery {
  job_id?: number;
  status?: number;
}

export interface JobLogTable {
  id: number;
  job_id: number;
  job_name: string;
  invoke_target: string;
  job_message?: string;
  status: number;
  exception_info?: string;
  elapsed_ms: number;
  created_time: string;
}
