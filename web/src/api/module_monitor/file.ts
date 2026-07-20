import { request } from "@utils";

const API_PATH = "/monitor/file";

const FileAPI = {
  /** 列出目录内容 */
  listFiles(query: FileListQuery) {
    return request<ApiResponse<FileListResult>>({
      url: `${API_PATH}/list`,
      method: "get",
      params: query,
    });
  },

  /** 上传文件 */
  uploadFile(file: File, path: string) {
    const formData = new FormData();
    formData.append("file", file);
    formData.append("path", path);

    return request<ApiResponse<{ id: number }>>({
      url: `${API_PATH}/upload`,
      method: "post",
      data: formData,
      headers: {
        "Content-Type": "multipart/form-data",
      },
    });
  },

  /** 创建文件夹 */
  createFolder(name: string, path: string) {
    return request<ApiResponse<{ id: number }>>({
      url: `${API_PATH}/mkdir`,
      method: "post",
      data: { name, path },
    });
  },

  /** 批量删除 */
  deleteFiles(ids: number[]) {
    return request<ApiResponse>({
      url: `${API_PATH}/delete`,
      method: "delete",
      data: ids,
    });
  },

  /** 下载文件 */
  downloadFile(id: number) {
    return `${import.meta.env.VITE_API_BASE_URL}${API_PATH}/download/${id}`;
  },
};

export default FileAPI;

export interface FileListQuery {
  path?: string;
  keyword?: string;
}

export interface FileListResult {
  current_path: string;
  items: FileItem[];
  total: number;
}

export interface FileItem {
  id: number;
  uuid: string;
  tenant_id: number;
  name: string;
  parent_path: string;
  full_path: string;
  is_dir: number; // 0文件 1目录
  size: number;
  size_formatted: string;
  mime_type?: string;
  extension?: string;
  storage_path?: string;
  is_hidden: number;
  created_time: string;
  updated_time: string;
  created_id?: number;
  updated_id?: number;
}
