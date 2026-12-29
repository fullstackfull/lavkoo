@php($riders = collect($topRatedDeliveryMan ?? [])->filter(static fn (mixed $rider): bool => isset($rider['id'])))
<section class="k-pane k-riders">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('Top_Delivery_Man') }}</h2>
        @if ($riders->isNotEmpty())<a class="k-round k-pane__more" href="{{ route('vendor.delivery-man.list', ['sort_by' => 'rating']) }}" aria-label="{{ translate('View_All') }}" data-k-tip="{{ translate('View_All') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
    </header>
    @if ($riders->isEmpty())
        <x-k.empty scene="van" :title="translate('No_delivery_man_available')" />
    @else
        <ol>
            @foreach ($riders as $deliveryMan)
                <li><a href="{{ route('vendor.delivery-man.wallet.index', ['id' => $deliveryMan['id']]) }}">
                    <img src="{{ getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') }}" alt="" width="74" height="88" loading="lazy">
                    <bdi>{{ $deliveryMan['f_name'].' '.$deliveryMan['l_name'] }}</bdi>
                    <span class="k-stars" style="--k-part: {{ round(min(5, (float) ($deliveryMan['review_avg_rating'] ?? 0)) * 20) }}%" role="img" aria-label="{{ number_format($deliveryMan['review_avg_rating'] ?? 0.00, 2, '.', ' ') }} / 5"></span>
                    <small>{{ translate('delivered_orders') }}: <span class="k-num">{{ $deliveryMan['delivered_orders_count'] }}</span></small>
                </a></li>
            @endforeach
        </ol>
    @endif
</section>
