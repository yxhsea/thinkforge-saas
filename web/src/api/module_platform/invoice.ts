import { request } from "@utils";

export interface InvoiceTable {
  id: number;
  uuid: string;
  invoice_no: string;
  order_id: number;
  tenant_id: number;
  invoice_type: string;
  title: string;
  tax_no: string;
  bank_info: string;
  address_info: string;
  amount: number;
  tax_amount: number;
  pdf_url: string;
  oss_license_pdf_url: string;
  status: number;
  description: string;
  created_time: string;
  updated_time: string;
}

export interface InvoiceListParams {
  page_no: number;
  page_size: number;
  tenant_id?: number | string;
  status?: number;
  invoice_type?: string;
  created_time_start?: string;
  created_time_end?: string;
}

export interface InvoiceApplyParams {
  order_id: number;
  title: string;
  invoice_type: string;
  tax_no?: string;
  bank_info?: string;
  address_info?: string;
  description?: string;
}

export interface InvoiceIssueParams {
  pdf_url?: string;
  oss_license_pdf_url?: string;
  api_response?: string;
}

/**
 * 平台端：获取全部发票列表
 */
export function listInvoices(params: InvoiceListParams) {
  return request<{ items: InvoiceTable[]; total: number; page_no: number; page_size: number }>({
    url: "/platform/invoice/list",
    method: "get",
    params,
  });
}

/**
 * 平台端：开具发票
 */
export function issueInvoice(id: number, data: InvoiceIssueParams) {
  return request<InvoiceTable>({
    url: `/platform/invoice/issue/${id}`,
    method: "put",
    data,
  });
}

/**
 * 平台端：作废发票
 */
export function voidInvoice(id: number, description: string) {
  return request<InvoiceTable>({
    url: `/platform/invoice/void/${id}`,
    method: "put",
    data: { description },
  });
}

/**
 * 租户端：获取我的发票列表
 */
export function tenantListInvoices(params: { page_no: number; page_size: number; status?: number; invoice_type?: string }) {
  return request<{ items: InvoiceTable[]; total: number; page_no: number; page_size: number }>({
    url: "/platform/tenant/invoice/list",
    method: "get",
    params,
  });
}

/**
 * 租户端：申请开票
 */
export function applyInvoice(data: InvoiceApplyParams) {
  return request<InvoiceTable>({
    url: "/platform/tenant/invoice/apply",
    method: "post",
    data,
  });
}

/**
 * 租户端：下载发票PDF
 */
export function downloadInvoice(id: number) {
  return request<{ pdf_url: string; invoice_no: string }>({
    url: `/platform/tenant/invoice/${id}/download`,
    method: "get",
  });
}

export default {
  listInvoices,
  issueInvoice,
  voidInvoice,
  tenantListInvoices,
  applyInvoice,
  downloadInvoice,
};