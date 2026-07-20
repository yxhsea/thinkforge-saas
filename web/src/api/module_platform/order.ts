import { request } from "@utils";

const ORDER_API = "/platform/order";

const OrderAPI = {
  listOrders(query?: OrderPageQuery) {
    return request<ApiResponse<PageResult<OrderTable>>>({
      url: `${ORDER_API}/list`, method: "get", params: query,
    });
  },
  detailOrder(orderId: number) {
    return request<ApiResponse<OrderTable>>({
      url: `${ORDER_API}/detail/${orderId}`, method: "get",
    });
  },
  cancelOrder(orderId: number) {
    return request<ApiResponse>({
      url: `${ORDER_API}/cancel/${orderId}`, method: "post",
    });
  },

  listPaymentRecords(query?: PageQuery) {
    return request<ApiResponse<PageResult<PaymentRecordTable>>>({
      url: `/platform/payment/record/list`, method: "get", params: query,
    });
  },

  listRefunds(query?: RefundPageQuery) {
    return request<ApiResponse<PageResult<RefundTable>>>({
      url: `/platform/refund/list`, method: "get", params: query,
    });
  },
  approveRefund(refundId: number) {
    return request<ApiResponse>({
      url: `/platform/refund/approve/${refundId}`, method: "put",
    });
  },
  rejectRefund(refundId: number, body: { reject_reason?: string }) {
    return request<ApiResponse>({
      url: `/platform/refund/reject/${refundId}`, method: "put", data: body,
    });
  },
};

export default OrderAPI;

export interface OrderPageQuery extends PageQuery { order_type?: string; status?: number; }
export interface OrderTable {
  id: number; order_no: string; tenant_id: number; package_id?: number;
  order_type: string; amount: number; period_count: number; status: number;
  pay_method?: string; pay_time?: string; expire_time: string; description?: string;
  created_time?: string;
}
export interface PaymentRecordTable {
  id: number; order_id: number; transaction_id?: string; pay_method: string;
  amount: number; status: number; pay_time?: string; created_time?: string;
}
export interface RefundPageQuery extends PageQuery { status?: number; }
export interface RefundTable {
  id: number; order_id: number; refund_no: string; amount: number;
  reason: string; status: number; refund_transaction_id?: string;
  reviewer_id?: number; review_time?: string; reject_reason?: string;
  created_time?: string;
}
