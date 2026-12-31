{{-- The invoice of the platform to a shop for the commission of one settlement, as mPDF prints it. Every word and figure is the invoice's own, so it reads the same however late it is opened. --}}
@use('App\Services\Storefront\OrderInvoiceIssuer')
@php
    $isRightToLeft = isReadFromTheRight();
    $title = $invoice->isACreditNote() ? translate('credit_note') : translate('invoice_for_commission');
    $money = static fn (mixed $amount): string => amountWithCode(amount: $amount, currencyCode: $invoice->currency);
    $period = collect([$invoice->period_start, $invoice->period_end])->filter()->map(static fn ($day): string => dateForItsReaders($day, 'j M Y'))->unique()->implode(' – ');
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }} {{ $invoice->formatted }}</title>
    <x-paper.invoice-style sheet="A4"/>
</head>
<body dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<x-paper.invoice-foot :name="$title . ' ' . $invoice->formatted"/>
<div class="deed">
    <x-paper.invoice-head :title="$title" :number="$invoice->formatted"/>
    <x-paper.strip
        :facts="[
            translate('invoice_date') => dateForItsReaders($invoice->allocated_at, 'j F Y'),
            translate('period') => $period,
            translate('settlement') => $invoice->settlement_reference,
        ]"
        :sum="[translate('Total') => $money($invoice->total_amount)]"
    />
    <table class="deed-parties">
        <tr>
            <td width="50%">
                <div class="deed-quiet">{{ translate('issued_by') }}</div>
                <div class="deed-strong">{{ $invoice->issuer['legal_name'] ?? '' }}</div>
                @if (!empty($invoice->issuer['address']))<div>{{ $invoice->issuer['address'] }}</div>@endif
                @foreach (['tax_registration_number', 'commercial_registration_number'] as $fact)
                    @if (!empty($invoice->issuer[$fact]))<div><span class="deed-quiet">{{ OrderInvoiceIssuer::wordsOf($fact) }}</span> <span dir="ltr">{{ $invoice->issuer[$fact] }}</span></div>@endif
                @endforeach
            </td>
            <td width="50%" class="is-last">
                <div class="deed-quiet">{{ translate('invoiced_to') }}</div>
                <div class="deed-strong">{{ $invoice->recipient['name'] ?? '' }}</div>
                @if (!empty($invoice->recipient['address']))<div>{{ $invoice->recipient['address'] }}</div>@endif
                @if (!empty($invoice->recipient['tax_number']))<div><span class="deed-quiet">{{ translate('tax_registration_number') }}</span> <span dir="ltr">{{ $invoice->recipient['tax_number'] }}</span></div>@endif
            </td>
        </tr>
    </table>
    <table class="deed-goods">
        <tr><th>{{ translate('details') }}</th><th class="is-end">{{ translate('amount') }}</th></tr>
        <tr><td>{{ translate('commission_charged_on_the_sales_of_this_period') }}</td><td class="is-end" dir="ltr">{{ $money($invoice->charged) }}</td></tr>
        @if ((float) $invoice->given_back > 0)
            <tr><td>{{ translate('commission_given_back_for_returned_goods') }}</td><td class="is-end" dir="ltr">&minus; {{ $money($invoice->given_back) }}</td></tr>
        @endif
    </table>
    <table class="deed-close">
        <tr>
            <td width="50%">
                <div class="deed-quiet">{{ translate('this_amount_is_already_taken_from_the_settlement_nothing_is_left_to_pay') }}</div>
                <x-paper.stamp/>
            </td>
            <td width="50%">
                <table class="deed-sums">
                    @if ((float) $invoice->tax_percent > 0)
                        <tr><td>{{ translate('amount_before_tax') }}</td><td class="is-end" dir="ltr">{{ $money($invoice->net_amount) }}</td></tr>
                        <tr><td>{{ translate('tax') }} {{ rtrim(rtrim((string) $invoice->tax_percent, '0'), '.') }}%</td><td class="is-end" dir="ltr">{{ $money($invoice->tax_amount) }}</td></tr>
                    @endif
                    <tr class="deed-total"><td><span class="deed-strong">{{ translate('Total') }}</span></td><td class="is-end"><span class="deed-sum" dir="ltr">{{ $money($invoice->total_amount) }}</span></td></tr>
                </table>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
