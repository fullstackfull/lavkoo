@use('App\Utils\BackEndHelper')
<x-paper :title="translate('refund_Transaction_Summary_Report')" :subject="$data['duration']">
    <x-paper.facts :facts="[translate('duration') => translateIfKnown($data['duration'])]"/>
    @foreach ($data['total_refund_blocks'] as $block)
        <x-paper.rows :currency="count($data['total_refund_blocks']) > 1 ? orderCurrencyCode(order: $block) : null" :rows="[
            translate('total_refund_amount') => $block['currency_code'] === null
                ? BackEndHelper::set_symbol(BackEndHelper::usd_to_currency($block['total_refund']))
                : orderMoney(order: $block, amount: $block['total_refund']),
        ]"/>
    @endforeach
</x-paper>
