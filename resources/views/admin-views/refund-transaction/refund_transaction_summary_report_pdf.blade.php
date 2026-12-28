@use('App\Utils\BackEndHelper')
@php
    $severalMonies = count($data['total_refund_blocks']) > 1;
    $totals = array_map(static fn (array $block): array => [
        $severalMonies ? orderCurrencyCode(order: $block) : translate('total_refund_amount'),
        $block['currency_code'] === null
            ? BackEndHelper::set_symbol(BackEndHelper::usd_to_currency($block['total_refund']))
            : orderMoney(order: $block, amount: $block['total_refund']),
    ], $data['total_refund_blocks']);
@endphp
<x-paper :title="translate('refund_Transaction_Summary_Report')" :subject="$data['duration']">
    <x-paper.answer :figures="$totals" :says="$severalMonies ? translate('total_refund_amount') : null"/>
    <x-paper.facts :facts="[translate('duration') => translateIfKnown($data['duration'])]"/>
    <x-paper.rows :rows="$totals" :heading="$severalMonies ? translate('total_refund_amount') : null"/>
</x-paper>
