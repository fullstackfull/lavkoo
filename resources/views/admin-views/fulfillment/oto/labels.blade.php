@extends('layouts.admin.app')

@section('title', translate('oto_labels'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid k-oto">
        <x-k.page-header :title="translate('oto_labels')" :subtitle="translate('oto_labels_open_for_a_short_time')" :back="route('admin.fulfillment-providers.oto.show', [$accountId, 'labels'])" />
        <div class="k-table-wrap"><table class="k-table k-table--folds">
            <thead><tr><th>{{ translate('parcel') }}</th><th>{{ translate('order') }}</th><th></th></tr></thead>
            <tbody>@foreach ($labels as $label)
                <tr><td class="k-cell--grows"><bdi class="k-num">{{ $label['shipment']->reference }}</bdi></td><td class="k-num">{{ $label['shipment']->order_id }}</td>
                    <td>@if ($label['href'])<a class="k-btn k-btn--secondary" href="{{ $label['href'] }}" target="_blank" rel="noopener noreferrer"><x-k.icon name="barcode" :size="17" />{{ translate('download_awb') }}</a>@else{{ $label['said'] ?? translate('label_not_available_yet') }}@endif</td></tr>
            @endforeach</tbody></table></div>
    </div>
@endsection
