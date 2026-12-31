{{-- The parcels of the order on the packing table, and what is still to be packed. Expects $order and $physicalProduct. --}}
@inject('packing', 'App\Services\Marketplace\PackingOfAnOrder')
@php $table = $physicalProduct ? $packing->of(order: $order) : null; @endphp
@if ($table)
    <section class="k-order__packing" aria-labelledby="k-packing-title">
        <h2 class="k-order__title" id="k-packing-title">{{ translate('the_packing_table') }}</h2>
        @if ($table['parcels']->isNotEmpty())
            <ul class="k-order__parcels">
                @foreach ($table['parcels'] as $parcel)
                    <li>
                        <a href="{{ route('admin.marketplace.fulfillments.index', ['order_id' => $order['id']]) }}" class="k-num">{{ $parcel->reference }}</a>
                        <span>{{ translate($packing::STATES[$parcel->status]) }}</span>
                        <span>{{ translate('pieces') }}: <b class="k-num">{{ $table['contents'][$parcel->id]['pieces'] }}</b></span>
                        @if ($parcel->tracking_number)<bdi class="k-num">{{ $parcel->tracking_number }}</bdi>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($table['left']->isNotEmpty())
            <form action="{{ route('admin.marketplace.fulfillments.store') }}" method="post">
                @csrf
                <input type="hidden" name="order_id" value="{{ $order['id'] }}">
                <ul class="k-order__topack">
                    @foreach ($table['left'] as $line)
                        <li>
                            <label for="pack-{{ $line['id'] }}"><bdi>{{ $line['name'] }}</bdi>@if ($line['variant'])<small><bdi>{{ $line['variant'] }}</bdi></small>@endif</label>
                            <input type="number" id="pack-{{ $line['id'] }}" name="units[{{ $line['id'] }}]" class="form-control" min="0" max="{{ $line['units'] }}" value="{{ $line['units'] }}" inputmode="numeric" required>
                            <span class="k-note">{{ translate('of') }} <span class="k-num">{{ $line['units'] }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <x-k.button type="submit" variant="secondary" size="sm" icon="catalog">{{ translate('put_it_on_the_table') }}</x-k.button>
            </form>
        @endif
    </section>
@endif
