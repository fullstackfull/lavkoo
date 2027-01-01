<?php

namespace App\Services\Odoo\Channels\Statements;

use App\Services\Odoo\Channels\MovementKind;
use App\Services\Odoo\Channels\SourceKind;

/**
 * One template for each source. None was compared with the page of its source yet: those pages could not be opened from where this was written, so each says
 * so, the preview shows which column was taken for what, and a person can name every column otherwise.
 */
final class StatementTemplates
{
    /** A name some gateways give to the settled amount and others to what the customer paid in another currency. */
    public const MAY_BE_THE_ORIGINAL = 'transaction_amount';

    /** What every statement may say, by the names it usually goes by. */
    private const COMMON = [
        'number' => ['statement_number', 'statement_nr', 'statement_no', 'statement_id', 'settlement_id', 'settlement_no'],
        'from' => ['period_from', 'period_start', 'settlement_start_date', 'start_date'],
        'until' => ['period_to', 'period_end', 'settlement_end_date', 'end_date'],
        'paid_on' => ['deposit_date', 'payment_date', 'payout_date', 'transfer_date'],
        'payable' => ['total_amount', 'statement_total', 'net_payout'],
        'payout' => ['payout_reference', 'payout_id', 'payment_order_id', 'transfer_reference', 'bank_reference'],
        'date' => ['posted_date', 'transaction_date', 'date', 'order_date'],
        'label' => ['transaction_type', 'type', 'description'],
        'label_more' => [],
        'label_last' => [],
        'order' => ['order_id', 'order_number', 'order_nr', 'order_no', 'order_reference'],
        'package' => ['shipment_id', 'package_id', 'awb', 'awb_nr', 'tracking_number'],
        'item' => ['order_item_code', 'item_id', 'item_nr', 'transaction_id'],
        'sku' => ['sku', 'partner_sku', 'barcode'],
        'fulfilled_by' => ['fulfillment_id', 'fulfilment', 'fulfillment', 'fulfillment_model', 'fulfilment_model'],
        'funded_by' => ['funded_by', 'funder'],
        'currency' => ['currency', 'currency_code'],
        'total' => ['net', 'net_amount', 'amount'],
        'debit' => ['debit', 'debt'],
        'credit' => ['credit'],
        'tax_inside' => ['vat_included', 'tax_included'],
    ];

    /** @return array<string, StatementTemplate> */
    public function all(): array
    {
        $templates = [
            new StatementTemplate(
                key: 'amazon_settlement_v2', kind: SourceKind::Marketplace, provider: 'amazon',
                needs: [['label_more'], ['label_last'], ['total']],
                example: [
                    ['label' => 'Order', 'label_more' => 'ItemPrice', 'label_last' => 'Principal', 'total' => '100.00'],
                    ['label' => 'Order', 'label_more' => 'ItemFees', 'label_last' => 'Commission', 'total' => '-15.00'],
                ],
                columns: ['label_more' => ['amount_type'], 'label_last' => ['amount_description'], 'total' => ['amount']] + self::COMMON,
                labels: [
                    '/previous reserve amount balance/i' => MovementKind::Release,
                    '/current reserve amount/i' => MovementKind::Hold,
                    '/refund\b.*\bitem ?price (principal|shipping|giftwrap)$/i' => MovementKind::Refund,
                    '/refund\b.*\bitem ?price .*tax$/i' => MovementKind::Refund,
                    '/\bitem ?price principal$/i' => MovementKind::Sale,
                    '/\bitem ?price (shipping|giftwrap)$/i' => MovementKind::ShippingPaidByCustomer,
                    '/\bitem ?price .*tax$/i' => MovementKind::SaleTax,
                    '/\bitem ?withheld ?tax\b/i' => MovementKind::TaxWithheld,
                    '/\bpromotion\b/i' => MovementKind::Discount,
                    '/refund ?commission$/i' => MovementKind::ReturnHandling,
                    '/\bfba ?per ?(unit|order) ?fulfil+ment ?fee$/i' => MovementKind::Fulfilment,
                ],
            ),
            new StatementTemplate(
                key: 'trendyol_account', kind: SourceKind::Marketplace, provider: 'trendyol',
                needs: [['label'], ['total', 'debit', 'credit', 'commission']],
                example: [['label' => 'Sale', 'sale' => '100.00', 'commission' => '15.00', 'total' => '85.00']],
                columns: ['label' => ['transaction_type', 'islem_tipi', 'işlem_tipi'], 'label_more' => ['description', 'aciklama', 'açıklama'], 'payout' => ['payment_order_id', 'odeme_no', 'ödeme_no'], 'total' => ['seller_revenue', 'satici_hakedis', 'satıcı_hakediş']] + self::COMMON + [
                    'commission' => ['commission_amount', 'ty_commission', 'komisyon_tutari', 'komisyon_tutarı'],
                    'sale' => ['sale_amount', 'gross_amount', 'satis_tutari', 'satış_tutarı'],
                ],
                amounts: ['sale' => [MovementKind::Sale], 'commission' => [MovementKind::Commission]],
                labels: ['/^payment ?order/i' => MovementKind::Transfer, '/^stoppage/i' => MovementKind::TaxWithheld],
                feesTurnWithTheRow: true,
            ),
            new StatementTemplate(
                key: 'noon_statement_detail', kind: SourceKind::Marketplace, provider: 'noon',
                needs: [['label', 'sale'], ['total']],
                example: [['label' => 'Order', 'sale' => '100.00', 'commission' => '-15.00', 'total' => '85.00']],
                columns: ['label' => ['fee_name', 'transaction_type'], 'date' => ['statement_date', 'transaction_date', 'date'], 'total' => ['total_payment', 'total']] + self::COMMON + [
                    'sale' => ['net_proceeds', 'offer_price', 'gross_sales'],
                    'channel_discount' => ['noon_promo'],
                    'commission' => ['referral_fee', 'commission'],
                    'shipping' => ['shipping_fee'],
                    'fulfilment' => ['fulfillment_fee', 'fulfilment_fee', 'outbound_fee'],
                ],
                amounts: ['sale' => [MovementKind::Sale], 'channel_discount' => [MovementKind::Discount], 'commission' => [MovementKind::Commission], 'shipping' => [MovementKind::Shipping], 'fulfilment' => [MovementKind::Fulfilment]],
            ),
            new StatementTemplate(
                key: 'gateway_statement', kind: SourceKind::Gateway, provider: null,
                needs: [['total', 'debit', 'credit', 'commission']],
                example: [['label' => 'Payment', 'item' => 'PAYMENT-1', 'sale' => '100.00', 'commission' => '-3.00', 'total' => '97.00']],
                columns: [
                    // `order` is our reference and `item` the payer's own reference of the payment or the refund.
                    'order' => ['merchant_reference', 'merchant_order_id', 'order_id', 'order_reference', 'customer_reference', 'reference', 'invoice_reference'],
                    'item' => ['payment_id', 'transaction_id', 'charge_id', 'refund_id', 'capture_id', 'provider_reference', 'payment_reference', 'invoice_id'],
                    'currency' => ['settlement_currency', 'settled_currency', 'payout_currency', 'currency', 'currency_code'],
                    'total' => ['net', 'net_amount', 'net_value', 'payable'],
                ] + self::COMMON + [
                    'sale' => ['gross', 'gross_amount', 'paid_amount', 'captured_amount', 'settled_gross', self::MAY_BE_THE_ORIGINAL],
                    'refund' => ['refund', 'refunded_amount'],
                    'commission' => ['fee', 'fees', 'service_charge', 'processing_fee', 'gateway_fee'],
                    'instalment' => ['instalment_fee', 'installment_fee'],
                    'fee_tax' => ['vat', 'fee_vat', 'vat_amount', 'tax'],
                    'refund_fee' => ['refund_fee', 'refund_charge'],
                    'dispute_fee' => ['dispute_fee', 'chargeback_fee'],
                    'transfer_fee' => ['transfer_fee', 'payout_fee'],
                    'conversion_fee' => ['conversion_fee', 'fx_fee', 'exchange_fee', 'cross_border_fee'],
                    'adjustment' => ['adjustment', 'adjustment_amount'],
                    'original_currency' => ['original_currency', 'transaction_currency', 'presentment_currency'],
                    'original_amount' => ['original_amount', 'presentment_amount', self::MAY_BE_THE_ORIGINAL],
                    'provider_rate' => ['exchange_rate', 'fx_rate', 'conversion_rate'],
                    'dispute' => ['chargeback', 'dispute_amount'],
                    'held' => ['reserve', 'held_amount', 'rolling_reserve'],
                ],
                amounts: [
                    'sale' => [MovementKind::Sale], 'refund' => [MovementKind::Refund], 'commission' => [MovementKind::Commission], 'instalment' => [MovementKind::Instalment], 'fee_tax' => [MovementKind::FeeTax, MovementKind::Commission], 'refund_fee' => [MovementKind::RefundFee], 'dispute_fee' => [MovementKind::DisputeFee],
                    'transfer_fee' => [MovementKind::TransferFee], 'conversion_fee' => [MovementKind::ConversionFee], 'adjustment' => [MovementKind::Adjustment], 'dispute' => [MovementKind::Dispute], 'held' => [MovementKind::Hold],
                ],
            ),
            new StatementTemplate(
                key: 'carrier_statement', kind: SourceKind::Carrier, provider: null,
                needs: [['total', 'debit', 'credit', 'shipping', 'collection']],
                example: [['label' => 'Delivery', 'package' => 'PARCEL-1', 'collected' => '100.00', 'shipping' => '-15.00', 'total' => '85.00']],
                columns: ['total' => ['net', 'net_amount', 'net_payable', 'amount_due']] + self::COMMON + [
                    'collected' => ['cod_amount', 'cod', 'cash_collected', 'collected_amount'],
                    'shipping' => ['delivery_fee', 'shipping_fee', 'delivery_charge', 'shipping_charge'],
                    'collection' => ['cod_fee', 'collection_fee', 'cod_charge'],
                    'return_handling' => ['return_fee', 'rto_fee', 'return_charge'],
                    'fee_tax' => ['vat', 'vat_amount', 'tax'],
                ],
                amounts: ['collected' => [MovementKind::CashCollected], 'shipping' => [MovementKind::Shipping], 'collection' => [MovementKind::Collection], 'return_handling' => [MovementKind::ReturnHandling], 'fee_tax' => [MovementKind::FeeTax]],
            ),
            new StatementTemplate(
                key: 'any_marketplace', kind: SourceKind::Marketplace, provider: null,
                columns: self::COMMON,
                needs: [['label'], ['total', 'debit', 'credit']],
                example: [['label' => 'Sale', 'total' => '100.00'], ['label' => 'Commission', 'total' => '-15.00']],
            ),
        ];

        return array_column($templates, null, 'key');
    }

    /** @return array<string, StatementTemplate> those a new source may have: the statements of a shipping company are taken on the page of its account */
    public function toChooseFrom(): array
    {
        return array_filter($this->all(), static fn (StatementTemplate $template): bool => $template->kind !== SourceKind::Carrier);
    }

    public function of(string $key): StatementTemplate
    {
        return $this->all()[$key] ?? $this->all()['any_marketplace'];
    }
}
