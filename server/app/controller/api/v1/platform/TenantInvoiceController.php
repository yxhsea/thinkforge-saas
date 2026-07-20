<?php
declare(strict_types=1);

namespace app\controller\api\v1\platform;

use app\BaseController;
use app\common\JwtUtil;
use app\common\Result;
use app\model\Invoice;
use app\model\Order;
use think\Request;

/**
 * 租户发票控制器 - 租户端
 * 路径: /api/v1/platform/tenant/invoice/*
 */
class TenantInvoiceController extends BaseController
{
    /**
     * GET /platform/tenant/invoice/list
     * 租户查询自己的发票列表
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 50);
        $status = $this->request->get('status');
        $invoiceType = $this->request->get('invoice_type');

        $query = Invoice::where('is_deleted', 0)
            ->where('tenant_id', $tenantId);

        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }
        if ($invoiceType) {
            $query->where('invoice_type', $invoiceType);
        }

        $list = $query->order('id', 'desc')
            ->paginate([
                'page' => $pageNo,
                'list_rows' => $pageSize,
            ]);

        $items = [];
        foreach ($list->items() as $item) {
            $items[] = $this->formatInvoice($item);
        }

        return Result::success([
            'items' => $items,
            'total' => $list->total(),
            'page_no' => $pageNo,
            'page_size' => $pageSize,
        ], '');
    }

    /**
     * POST /platform/tenant/invoice/apply
     * 租户申请开票
     */
    public function apply(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        // 验证必填字段
        $orderId = (int) ($body['order_id'] ?? 0);
        $title = trim($body['title'] ?? '');
        $invoiceType = $body['invoice_type'] ?? 'vat_normal';

        if (!$orderId) {
            return Result::error('请输入订单ID', 400);
        }
        if (!$title) {
            return Result::error('请输入发票抬头', 400);
        }

        // 专票必填字段校验
        if ($invoiceType === 'vat_special') {
            $taxNo = trim($body['tax_no'] ?? '');
            $bankInfo = trim($body['bank_info'] ?? '');
            $addressInfo = trim($body['address_info'] ?? '');

            if (!$taxNo) {
                return Result::error('增值税专用发票必须填写纳税人识别号', 400);
            }
            if (!$bankInfo) {
                return Result::error('增值税专用发票必须填写开户行及账号', 400);
            }
            if (!$addressInfo) {
                return Result::error('增值税专用发票必须填写注册地址及电话', 400);
            }
        }

        // 校验订单存在且已支付
        $order = Order::where('id', $orderId)
            ->where('tenant_id', $tenantId)
            ->where('is_deleted', 0)
            ->find();

        if (!$order) {
            return Result::error('订单不存在', 400);
        }
        if ($order->status !== 1) {
            return Result::error('仅已支付订单可申请开票', 400);
        }

        // 校验30天内
        $createdTime = strtotime($order->created_time);
        if (time() - $createdTime > 30 * 86400) {
            return Result::error('订单支付超过30天，不可申请开票', 400);
        }

        // 校验是否已申请
        $existing = Invoice::where('order_id', $orderId)
            ->where('tenant_id', $tenantId)
            ->where('is_deleted', 0)
            ->find();

        if ($existing) {
            return Result::error('该订单已申请过发票', 400);
        }

        // 创建发票
        $taxRate = 0; // 默认税率0%
        $taxAmount = (int) round($order->amount * $taxRate / 100);

        $invoice = new Invoice();
        $invoice->invoice_no = $this->generateInvoiceNo();
        $invoice->order_id = $orderId;
        $invoice->tenant_id = $tenantId;
        $invoice->invoice_type = $invoiceType;
        $invoice->title = $title;
        $invoice->tax_no = trim($body['tax_no'] ?? '');
        $invoice->bank_info = trim($body['bank_info'] ?? '');
        $invoice->address_info = trim($body['address_info'] ?? '');
        $invoice->amount = $order->amount;
        $invoice->tax_amount = $taxAmount;
        $invoice->status = 0;
        $invoice->description = trim($body['description'] ?? '');
        $invoice->is_deleted = 0;
        $invoice->uuid = $this->generateUuid();
        $invoice->save();

        return Result::success($this->formatInvoice($invoice), '发票申请成功');
    }

    /**
     * GET /platform/tenant/invoice/:id/download
     * 下载发票PDF
     */
    public function download($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $tenantId = $auth['tenant_id'] ?? 0;
        if (!$tenantId) {
            return Result::error('租户信息缺失', 400);
        }

        $invoice = Invoice::where('id', (int) $id)
            ->where('tenant_id', $tenantId)
            ->where('is_deleted', 0)
            ->find();

        if (!$invoice) {
            return Result::error('发票不存在', 404);
        }

        if ($invoice->status !== 1 || !$invoice->pdf_url) {
            return Result::error('发票未开具或无PDF', 400);
        }

        return Result::success([
            'pdf_url' => $invoice->pdf_url,
            'invoice_no' => $invoice->invoice_no,
        ], '');
    }

    /**
     * 格式化发票数据输出
     */
    private function formatInvoice($invoice): array
    {
        return [
            'id' => $invoice->id,
            'uuid' => $invoice->uuid,
            'invoice_no' => $invoice->invoice_no,
            'order_id' => $invoice->order_id,
            'tenant_id' => $invoice->tenant_id,
            'invoice_type' => $invoice->invoice_type,
            'title' => $invoice->title,
            'tax_no' => $invoice->tax_no,
            'bank_info' => $invoice->bank_info,
            'address_info' => $invoice->address_info,
            'amount' => $invoice->amount,
            'tax_amount' => $invoice->tax_amount,
            'pdf_url' => $invoice->pdf_url,
            'oss_license_pdf_url' => $invoice->oss_license_pdf_url,
            'status' => $invoice->status,
            'description' => $invoice->description,
            'created_time' => $invoice->created_time,
            'updated_time' => $invoice->updated_time,
        ];
    }

    /**
     * 生成发票编号
     */
    private function generateInvoiceNo(): string
    {
        return 'INV' . date('Ymd') . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * 生成UUID
     */
    private function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            random_int(0, 0xffff), random_int(0, 0xffff),
            random_int(0, 0xffff),
            random_int(0, 0x0fff) | 0x4000,
            random_int(0, 0x3fff) | 0x8000,
            random_int(0, 0xffff), random_int(0, 0xffff), random_int(0, 0xffff)
        );
    }

    /**
     * 获取认证信息
     */
    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}