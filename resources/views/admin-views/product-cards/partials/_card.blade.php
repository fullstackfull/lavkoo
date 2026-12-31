@use('App\Models\ProductCardOffer')
{{-- One card with the offers that stand on it, the first of them first. Expects $row (the card), $panel. --}}
<article class="k-shared" id="card-{{ $row->id }}">
    <header>
        <img src="{{ getStorageImages(path: $row->face?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="62" height="74" loading="lazy">
        <div>
            <h3 dir="auto">{{ $row->face?->nameForItsReader() ?? $row->name }}</h3>
            <p>@if ($row->brand)<span dir="auto">{{ $row->brand->name }}</span> <span aria-hidden="true">·</span> @endif @if ($row->barcode)<bdi class="k-num">{{ $row->barcode }}</bdi> <span aria-hidden="true">·</span> @endif{{ countOf(of: 'seller', count: $row->offers->count()) }}</p>
        </div>
    </header>
    <ol>
        @foreach ($row->offers as $offer)
            @php
                $isTheShops = $offer->seller_id === ProductCardOffer::THE_SHOP_ITSELF;
                $seller = $isTheShops ? getInHouseShopConfig(key: 'name') : ($offer->product?->seller?->shop?->name ?? '#' . $offer->seller_id);
            @endphp
            <li>
                <span class="k-shared__place k-num">{{ $loop->iteration }}</span>
                <div class="k-shared__who">
                    <b dir="auto">{{ $seller }}</b>
                    @if ($offer->product)<a href="{{ route('admin.products.view', ['addedBy' => $isTheShops ? 'in-house' : 'vendor', 'id' => $offer->product_id]) }}" dir="auto">{{ $offer->product->nameForItsReader() }}</a>@endif
                    <span>
                        @if ($offer->product?->status != 1 || $offer->product?->request_status != 1)<x-k.badge tone="warning">{{ translate('not_on_sale') }}</x-k.badge>
                        @elseif ($offer->product->product_type === 'physical' && $offer->product->current_stock < 1)<x-k.badge>{{ translate('out_of_stock') }}</x-k.badge>@endif
                        @if ($row->barcode && $offer->product && $offer->product->barcode !== $row->barcode)<x-k.badge tone="warning">{{ translate('another_barcode') }}</x-k.badge>@endif
                    </span>
                </div>
                <dl>
                    <div><dt>{{ translate('price') }}</dt><dd class="k-num">{{ $panel->money(amount: $offer->price, country: $row->storefront_country) }}</dd></div>
                    <div><dt>{{ translate('delivery') }}</dt><dd class="k-num">{{ $panel->money(amount: $offer->delivery, country: $row->storefront_country) }}</dd></div>
                    <div><dt>{{ translate('rating') }}</dt><dd class="k-num">{{ $offer->rating > 0 ? number_format($offer->rating, 1) : '–' }}</dd></div>
                </dl>
                <x-k.button size="sm" variant="ghost" data-bs-toggle="modal" data-bs-target="#separate-{{ $offer->id }}">{{ translate('take_it_off') }}</x-k.button>
                @include('admin-views.product-cards.partials._reason', ['id' => 'separate-' . $offer->id, 'action' => route('admin.product-cards.separate', ['offer' => $offer->id]), 'title' => translate('take_it_off_the_card'), 'of' => $seller, 'lead' => translate('the_product_its_orders_and_its_reviews_stay_as_they_are'), 'do' => translate('take_it_off')])
            </li>
        @endforeach
    </ol>
</article>
