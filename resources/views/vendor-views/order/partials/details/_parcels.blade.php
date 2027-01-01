{{-- The parcels of this order that the platform sends, as far as they carry goods of this shop. No company's account, no cost and no warehouse. Expects $order. --}}
@php($parcels = app(\App\Services\Fulfillment\SellerParcels::class)->ofOrder(orderId: (int) $order['id'], sellerId: (int) auth('seller')->id()))
@if ($parcels)
    <section class="k-order__shipments" aria-labelledby="k-parcels-title">
        <header><h2 class="k-order__title" id="k-parcels-title">{{ translate('the_parcels_of_this_order') }}</h2></header>
        <ul>
            @foreach ($parcels as $parcel)
                <li>
                    <div class="k-order__shipment">
                        <b>{{ translate('shipment') }} <bdi class="k-num">{{ $parcel['number'] }}</bdi></b>
                        <x-k.badge :tone="match ($parcel['stands']) { 'there' => 'success', 'waits' => 'warning', 'gone' => 'neutral', default => 'info' }">{{ $parcel['state_label'] }}</x-k.badge>
                    </div>
                    @if ($parcel['reason'])
                        <p class="k-order__bad">{{ $parcel['reason'] }}</p>
                    @endif
                    <p>
                        @foreach ($parcel['items'] as $item)
                            <span dir="auto">{{ $item['name'] }}</span> <span class="k-num">× {{ $item['quantity'] }}</span>@if (!$loop->last)<br>@endif
                        @endforeach
                    </p>
                    @if ($parcel['tracking_number'])
                        <x-k.facts lines>
                            <div>
                                <dt>{{ translate('tracking_number') }}</dt>
                                <dd dir="ltr">@if ($parcel['tracking_url'])<a href="{{ $parcel['tracking_url'] }}" target="_blank" rel="noopener noreferrer">{{ $parcel['tracking_number'] }}</a>@else{{ $parcel['tracking_number'] }}@endif</dd>
                            </div>
                        </x-k.facts>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
@endif
