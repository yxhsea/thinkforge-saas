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
 * 发票管理控制器 - 平台端
 * 路径: /api/v1/platform/invoice/*
 */
class InvoiceController extends BaseController
{
    /**
     * GET /platform/invoice/list
     * 全部发票列表（平台管理员查看）
     */
    public function list(): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $pageNo = (int) $this->request->get('page_no', 1);
        $pageSize = (int) $this->request->get('page_size', 50);
        $tenantId = $this->request->get('tenant_id');
        $status = $this->request->get('status');
        $invoiceType = $this->request->get('invoice_type');
        $createdTimeStart = $this->request->get('created_time_start');
        $createdTimeEnd = $this->request->get('created_time_end');

        $query = Invoice::where('is_deleted', 0);

        if ($tenantId) {
            $query->where('tenant_id', (int) $tenantId);
        }
        if ($status !== null && $status !== '' && $status !== 'null') {
            $query->where('status', (int) $status);
        }
        if ($invoiceType) {
            $query->where('invoice_type', $invoiceType);
        }
        if ($createdTimeStart && $createdTimeEnd) {
            $query->whereBetweenTime('created_time', $createdTimeStart, $createdTimeEnd);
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
     * PUT /platform/invoice/issue/:id
     * 开具发票
     */
    public function issue($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $invoice = Invoice::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$invoice) {
            return Result::error('发票不存在', 404);
        }

        if ($invoice->status !== 0) {
            return Result::error('仅待开具状态可开具', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];

        // 生成发票号（如果没有）
        $invoiceNo = $invoice->invoice_no ?: $this->generateInvoiceNo();

        // 模拟开具发票（实际项目应调用第三方开票接口）
        $pdfUrl = $body['pdf_url'] ?? '/static/invoice/' . $invoice->tenant_id . '/' . $invoiceNo . '.pdf';
        $ossLicensePdfUrl = $body['oss_license_pdf_url'] ?? '/static/invoice/' . $invoice->tenant_id . '/' . $invoiceNo . '_license.pdf';
        $apiResponse = $body['api_response'] ?? json_encode([
            'code' => 'SUCCESS',
            'msg' => '开票成功',
            'invoice_no' => $invoiceNo,
            'engine' => 'local',
        ], JSON_UNESCAPED_UNICODE);

        $invoice->status = 1;
        $invoice->invoice_no = $invoiceNo;
        $invoice->pdf_url = $pdfUrl;
        $invoice->oss_license_pdf_url = $ossLicensePdfUrl;
        $invoice->api_response = $apiResponse;
        $invoice->save();

        return Result::success($this->formatInvoice($invoice), '发票开具成功');
    }

    /**
     * PUT /platform/invoice/void/:id
     * 作废发票
     */
    public function void($id): \think\Response
    {
        $auth = $this->getAuth();
        if (!$auth) return Result::unauthorized();

        $invoice = Invoice::where('id', (int) $id)->where('is_deleted', 0)->find();
        if (!$invoice) {
            return Result::error('发票不存在', 404);
        }

        if ($invoice->status !== 1) {
            return Result::error('仅已开具状态可作废', 400);
        }

        $body = json_decode($this->request->getContent(), true) ?: [];
        $description = $body['description'] ?? '';

        $invoice->status = 3;
        $invoice->description = $description;
        $invoice->save();

        return Result::success($this->formatInvoice($invoice), '发票已作废');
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
     * 获取认证信息
     */
    private function getAuth(): ?array
    {
        $auth = (string) $this->request->header('Authorization', '');
        $token = preg_replace('/^Bearer\s+/i', '', $auth) ?: '';
        return $token !== '' ? JwtUtil::decode($token) : null;
    }
}