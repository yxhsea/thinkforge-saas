<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 发票模型
 */
class Invoice extends Model
{
    protected $name = 'platform_invoice';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = false;

    /**
     * 状态文本映射
     */
    public static array $statusText = [
        0 => '待开具',
        1 => '已开具',
        2 => '开票失败',
        3 => '已作废',
    ];

    /**
     * 发票类型文本映射
     */
    public static array $typeText = [
        'vat_normal' => '电子普通发票',
        'vat_special' => '增值税专用发票',
    ];

    /**
     * 获取状态文本
     */
    public function getStatusTextAttr($value, $data): string
    {
        return self::$statusText[$data['status']] ?? '未知';
    }

    /**
     * 获取发票类型文本
     */
    public function getInvoiceTypeTextAttr($value, $data): string
    {
        return self::$typeText[$data['invoice_type']] ?? $data['invoice_type'] ?? '';
    }

    /**
     * 金额转换为元（分转元）
     */
    public function getAmountYuanAttr($value, $data): float
    {
        return round(($data['amount'] ?? 0) / 100, 2);
    }

    /**
     * 税额转换为元
     */
    public function getTaxAmountYuanAttr($value, $data): float
    {
        return round(($data['tax_amount'] ?? 0) / 100, 2);
    }
}