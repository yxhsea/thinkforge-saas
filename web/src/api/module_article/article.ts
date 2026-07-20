import { request } from "@utils";

const API_PATH = "/article/article";

export interface ArticlePageQuery {
  page_no: number;
  page_size: number;
  title?: string;
  category_id?: number;
  status?: number;
}

export interface ArticleTable {
  id: number;
  title: string;
  category_id: number;
  category_name: string;
  cover_image: string;
  summary: string;
  content: string;
  source: string;
  source_url: string;
  view_count: number;
  sort: number;
  status: number;
  status_text: string;
  publish_time: string;
  created_time: string;
  updated_time: string;
}

export interface ArticleForm {
  title: string;
  category_id?: number;
  cover_image?: string;
  summary?: string;
  content?: string;
  source?: string;
  source_url?: string;
  sort?: number;
  status?: number;
  publish_time?: string;
}

const ArticleAPI = {
  getList(params: ArticlePageQuery) {
    return request({ url: `${API_PATH}/list`, method: "get", params });
  },
  getDetail(id: number) {
    return request({ url: `${API_PATH}/detail/${id}`, method: "get" });
  },
  create(data: ArticleForm) {
    return request({ url: `${API_PATH}/create`, method: "post", data });
  },
  update(id: number, data: ArticleForm) {
    return request({ url: `${API_PATH}/update/${id}`, method: "put", data });
  },
  delete(ids: number[]) {
    return request({ url: `${API_PATH}/delete`, method: "delete", data: ids });
  },
};

export default ArticleAPI;
