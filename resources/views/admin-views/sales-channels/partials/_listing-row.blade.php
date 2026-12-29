{{-- One listing of a channel beside our own product, joined or not. Expects $listing, $products (id => Product), $locations (collection of id/name), $priceSources, $shareModes, $labels, $errors. --}}
@php
    $account = $listing->account;
    $bag = 'listing_' . $listing->id;
    $linked = $listing->product_id === null ? null : $products->get($listing->product_id);
    $suggested = $listing->suggested_product_id === null ? null : $products->get($listing->suggested_product_id);
    $publish = (array) ($listing->snapshot['publish'] ?? []);
    $currency = $listing->remote_currency ?? $account?->currency;
    $told = array_filter([
        translate('SKU') => $listing->external_sku,
        translate('barcode') => $listing->external_barcode,
        translate('channel_id') => $listing->external_id,
        translate('listing_key') => in_array($listing->listing_key, [$listing->external_sku, $listing->external_barcode, $listing->external_title], true) ? null : $listing->listing_key,
    ], filled(...));
@endphp
<article id="listing-{{ $listing->id }}" class="k-couple is-{{ $listing->status }}">
    <div class="k-couple__there">
        <p class="k-couple__where"><bdi>{{ $account?->name }}</bdi>@if ($listing->fulfillment_mode)<x-k.badge tone="neutral" :dot="false">{{ strtoupper($listing->fulfillment_mode) }}</x-k.badge>@endif
            @if ($account && $account->seller_id)<span>{{ translate('seller') }}: #{{ $account->seller_id }}</span>@endif</p>
        <h2><bdi>{{ $listing->external_title ?: $listing->listing_key }}</bdi></h2>
        <p>@foreach ($told as $name => $value)<span>{{ $name }}: <bdi>{{ $value }}</bdi></span> @endforeach</p>
        <p>
            <span>{{ translate('price') }}: @include('admin-views.sales-channels.partials._money', ['amount' => $listing->remote_price, 'currency' => $currency])</span>
            <span>{{ translate('quantity') }}: @if ($listing->remote_quantity === null)@include('admin-views.sales-channels.partials._missing', ['label' => translate('unknown_value')])@else<b class="k-num">{{ $listing->remote_quantity }}</b>@endif</span>
            @if ($listing->remote_status === 'not_seen')
                <span class="is-gone">{{ translate('not_seen_in_the_last_full_read') }}</span>
            @elseif ($listing->remote_status)
                <span>{{ translate('channel_status') }}: <bdi>{{ $listing->remote_status }}</bdi></span>
            @endif
            @if ($listing->last_seen_at)<span>{{ translate('last_seen') }}: {{ $listing->last_seen_at->diffForHumans() }}</span>@endif
        </p>
    </div>

    <p class="k-couple__joint"><i aria-hidden="true"></i><b>{{ $labels->listingStatus($listing->status) }}</b></p>

    <div class="k-couple__here">
        @if ($linked)
            <h3><bdi>{{ $linked->name }}</bdi></h3>
            <p><span class="k-num">#{{ $linked->id }}</span> @if ($linked->code)<span><bdi>{{ $linked->code }}</bdi></span>@endif @if ($listing->variant_key !== '')<span>{{ translate('variant') }}: <bdi>{{ $listing->variant_key }}</bdi></span>@endif</p>
            @if ($listing->match_method)<p>{{ $labels->matchMethod($listing->match_method) }}</p>@endif
        @elseif ($listing->product_id !== null)
            <h3 class="k-num">#{{ $listing->product_id }}</h3>
        @elseif ($listing->status === 'suggested' && $listing->suggested_product_id)
            <h3><bdi>{{ $suggested?->name ?? '#' . $listing->suggested_product_id }}</bdi></h3>
            <p><b>{{ translate('suggestion') }}</b>@if ($listing->match_method): {{ $labels->matchMethod($listing->match_method) }}@endif</p>
        @else
            <h3 class="is-none">{{ translate('not_linked') }}</h3>
        @endif
        @if ($listing->status === 'conflict')
            <p class="is-gone">{{ translate('more_than_one_product_fits_or_it_is_linked_elsewhere') }} ({{ $labels->matchMethod($listing->match_method) }})</p>
        @endif
        @if ($listing->status === 'suggested' && $listing->suggested_product_id)
            <form method="POST" action="{{ route('admin.sales-channels.products.accept-suggestion', $listing) }}">@csrf
                <x-k.button type="submit" variant="primary" size="sm" icon="link">{{ translate('accept_suggestion') }}</x-k.button>
            </form>
        @endif
    </div>

    <ul class="k-couple__kept">
        @foreach (['stock', 'price'] as $field)
            @php
                $state = $publish[$field] ?? null;
                $optedIn = (bool) ($field === 'stock' ? $listing->inventory_publish : $listing->price_publish);
                $sent = $field === 'stock' ? $listing->last_published_quantity : $listing->last_published_price;
                $shown = $field === 'stock' ? $listing->remote_quantity : $listing->remote_price;
            @endphp
            <li @class(['is-on' => $optedIn, 'is-bad' => ($state['state'] ?? null) === 'failed'])><i aria-hidden="true"></i>
                <b>{{ translate($field === 'stock' ? 'stock' : 'price') }}: {{ $optedIn ? translate('opted_in_to_publishing') : translate('not_published') }}</b>
                @if ($sent !== null)
                    <span>{{ translate('we_last_sent') }}: {{ $field === 'stock' ? $sent : amountWithoutCode(amount: $sent, currencyCode: $currency) }}@if ($listing->last_published_at && $sent !== null) ({{ $listing->last_published_at->diffForHumans() }})@endif</span>
                    <span>{{ translate('the_channel_shows') }}: {{ $shown === null ? translate('unknown_value') : ($field === 'stock' ? $shown : amountWithoutCode(amount: $shown, currencyCode: $currency)) }}</span>
                @endif
                @if ($state)
                    <span>{{ $labels->publishState($state['state'] ?? null) }}@if (isset($state['attempted'])), {{ translate('attempted') }}: {{ $state['attempted'] }}@endif</span>
                    @if (!empty($state['error']))<span class="is-gone"><bdi>{{ $state['error'] }}</bdi></span>@endif
                @endif
            </li>
        @endforeach
    </ul>

    <div class="k-couple__hands">
        @foreach ($errors->getBag($bag)->all() as $message)<p class="k-field__error" role="alert">{{ $message }}</p>@endforeach
        @include('admin-views.sales-channels.partials._listing-actions')
    </div>
</article>
