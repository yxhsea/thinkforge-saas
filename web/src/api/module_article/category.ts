import { request } from "@utils";

const API_PATH = "/article/category";

export interface CategoryPageQuery {
  page_no: number;
  page_size: number;
  name?: string;
  status?: number;
}

export interface CategoryTable {
  id: number;
  name: string;
  code: string;
  sort: number;
  status: number;
  description: string;
  created_time: string;
  updated_time: string;
}

export interface CategoryForm {
  name: string;
  code?: string;
  sort?: number;
  status?: number;
  description?: string;
}

const CategoryAPI = {
  getList(params: CategoryPageQuery) {
    return request({ url: `${API_PATH}/list`, method: "get", params });
  },
  getOptions() {
    return request({ url: `${API_PATH}/options`, method: "get" });
  },
  getDetail(id: number) {
    return request({ url: `${API_PATH}/detail/${id}`, method: "get" });
  },
  create(data: CategoryForm) {
    return request({ url: `${API_PATH}/create`, method: "post", data });
  },
  update(id: number, data: CategoryForm) {
    return request({ url: `${API_PATH}/update/${id}`, method: "put", data });
  },
  delete(ids: number[]) {
    return request({ url: `${API_PATH}/delete`, method: "delete", data: ids });
  },
};

export default CategoryAPI;
