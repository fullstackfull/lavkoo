{{-- Labels for many parcels at once, and the ways back. Expects $account, $parcels, $returns. --}}
@use('App\Models\OtoReturn')
<h2 class="k-title">{{ translate('oto_labels') }}</h2>
<p>{{ translate('oto_labels_help') }}</p>
@if ($parcels->isEmpty())
    <x-k.empty icon="barcode" :title="translate('oto_no_labels_wait')" />
@else
    <form method="POST" action="{{ route('admin.fulfillment-providers.oto.labels', $account->id) }}">@csrf
        <div class="k-table-wrap"><table class="k-table k-table--folds">
            <thead><tr><th></th><th>{{ translate('parcel') }}</th><th>{{ translate('order') }}</th><th>{{ translate('oto_carrier') }}</th><th>{{ translate('tracking_number') }}</th><th>{{ translate('status') }}</th></tr></thead>
            <tbody>@foreach ($parcels as $parcel)
                <tr>
                    <td><input class="form-check-input" type="checkbox" name="parcels[]" value="{{ $parcel->provider_fulfillment_id }}" aria-label="{{ $parcel->fulfillment->reference }}"></td>
                    <td><a class="k-num" href="{{ route('admin.fulfillment-providers.fulfillments.show', $parcel->provider_fulfillment_id) }}">{{ $parcel->fulfillment->reference }}</a></td>
                    <td><a class="k-num" href="{{ route('admin.orders.details', ['id' => $parcel->order_id]) }}">{{ $parcel->order_id }}</a></td>
                    <td><bdi>{{ $parcel->option_name }}</bdi></td><td><bdi class="k-num">{{ $parcel->fulfillment->tracking_number ?? '—' }}</bdi></td>
                    <td>@include('admin-views.fulfillment.partials._status-badge', ['status' => $parcel->fulfillment->status])</td>
                </tr>
            @endforeach</tbody></table></div>
        <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="barcode" :size="17" />{{ translate('oto_get_the_labels') }}</button>
    </form>
@endif
<h2 class="k-title">{{ translate('oto_returns') }}</h2>
@if ($returns->isEmpty())
    <p class="k-rounds__quiet">{{ translate('oto_no_returns_yet') }}</p>
@else
    <div class="k-table-wrap"><table class="k-table k-table--folds">
        <thead><tr><th>{{ translate('oto_return_number') }}</th><th>{{ translate('order') }}</th><th class="k-table__num">{{ translate('quantity') }}</th><th>{{ translate('status') }}</th></tr></thead>
        <tbody>@foreach ($returns as $return)
            <tr>
                <td class="k-cell--grows"><a class="k-num" href="{{ route('admin.fulfillment-providers.fulfillments.show', $return->provider_fulfillment_id) }}">{{ $return->return_reference ?? '—' }}</a></td>
                <td class="k-num">{{ $return->order_id }}</td><td class="k-table__num"><span class="k-num">{{ $return->units->sum('quantity') }}</span></td>
                <td><x-k.badge :tone="match ($return->state) { OtoReturn::MADE => 'success', OtoReturn::ASKED => 'warning', default => 'danger' }">{{ translate('oto_return_state_' . $return->state) }}</x-k.badge> <bdi>{{ $return->status_word }}</bdi></td>
            </tr>
        @endforeach</tbody></table></div>
@endif
