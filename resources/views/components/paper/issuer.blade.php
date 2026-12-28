{{-- The company an invoice is of: the one its order froze when it was placed, else the shop's own address and business identity as the invoice settings keep them. --}}
@use('App\Services\Storefront\OrderInvoiceIssuer')
@props(['order', 'settings' => []])
@php
    $lines = OrderInvoiceIssuer::lines($order) ?? array_values(array_filter([
        ['label' => null, 'value' => getWebConfig(name: 'shop_address')],
        !empty($settings['business_identity_status']) ? ['label' => $settings['business_identity'], 'value' => $settings['business_identity_value']] : null,
    ]));
    $isFrozen = OrderInvoiceIssuer::lines($order) !== null;
@endphp
<div class="deed-quiet">{{ translate('issued_by') }}</div>
@if (!$isFrozen)
    <div class="deed-strong">{{ getWebConfig(name: 'company_name') }}</div>
@endif
@foreach ($lines as $line)
    @if ($line['label'] === null)
        <div @class(['deed-strong' => $isFrozen && $loop->first])>{{ $line['value'] }}</div>
    @else
        <div><span class="deed-quiet">{{ $isFrozen ? OrderInvoiceIssuer::wordsOf($line['label']) : $line['label'] }}</span> <span dir="ltr">{{ $line['value'] }}</span></div>
    @endif
@endforeach
