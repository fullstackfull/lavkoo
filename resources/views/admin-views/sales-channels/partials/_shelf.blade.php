{{-- One product code on the shelf of a location: what is there, what is promised already, what is left to offer, and who shares it. Its bar is as long as its stock is beside the fullest shelf of the page.
     Expects $row, $products, $selected, $labels, $fullestShelf. --}}
@php
    $product = $row['product_id'] ? $products->get($row['product_id']) : null;
    $availability = $row['availability'];
    $pool = $row['pool'];
    $isKnown = $availability->available !== null;
    $whole = max(1, (int) $availability->available, $isKnown ? $availability->inFlight + $pool->storeHolds + $pool->buffer : 0);
    $extras = $selected->provider === null ? array_filter([
        translate('reserved') => $row['extras']['reserved'] ?? null,
        translate('unfulfillable') => $row['extras']['unfulfillable'] ?? null,
        translate('inbound') => $row['extras']['inbound'] ?? null,
        translate('total') => $row['extras']['total'] ?? null,
    ], static fn (?int $units): bool => $units !== null) : [];
@endphp
<article class="k-shelf">
    <header>
        <h3><bdi>{{ $product?->name ?? ($row['product_id'] ? '#' . $row['product_id'] : translate('not_linked_to_a_product')) }}</bdi></h3>
        <p>@if ($row['sku'])<bdi>{{ $row['sku'] }}</bdi>@endif @if ($row['variant_key'] !== '')<span>{{ translate('variant') }}: <bdi>{{ $row['variant_key'] }}</bdi></span>@endif</p>
        <p @class(['k-shelf__trust', 'is-' . $availability->quality])><i aria-hidden="true"></i>{{ $labels->stockQuality($availability->quality) }}@if ($availability->syncedAt), {{ dateForItsReaders(date: $availability->syncedAt, format: 'j F Y, H:i') }}@endif</p>
    </header>
    <div>
        @if ($isKnown)
            <div class="k-shelf__stock" aria-hidden="true" style="--k-filled: {{ round(min(1, $whole / $fullestShelf) * 100, 2) }}%">
                @foreach (['net' => max(0, (int) $pool->net()), 'orders' => $availability->inFlight, 'store' => $pool->storeHolds, 'buffer' => $pool->buffer] as $part => $units)
                    @if ($units > 0)<i class="is-{{ $part }}" style="--k-part: {{ $units }}"></i>@endif
                @endforeach
            </div>
        @endif
        <dl class="k-shelf__sum">
            @if ($isKnown)
                <div class="is-first"><dt>{{ translate('available') }}</dt><dd class="k-num">{{ number_format($availability->available) }}</dd></div>
                <div class="is-orders"><dt>{{ translate('held_by_open_orders') }}</dt><dd class="k-num">{{ number_format($availability->inFlight) }}</dd>@foreach ($row['holds'] as $channel => $units)<small>{{ $labels->outlet($channel) }}: {{ number_format($units) }}</small>@endforeach</div>
                <div class="is-store"><dt>{{ translate('held_by_store_orders') }}</dt><dd class="k-num">{{ number_format($pool->storeHolds) }}</dd></div>
            @else
                <div><dt>{{ translate('available') }}</dt><dd>@include('admin-views.sales-channels.partials._missing', ['label' => translate('unknown_value')])</dd></div>
            @endif
            @if ($pool->net() !== null)<div class="is-net"><dt>{{ translate('net_to_offer') }}</dt><dd class="k-num">{{ number_format($pool->net()) }}</dd>@if ($pool->buffer > 0)<small>{{ translate('pool_buffer') }}: {{ number_format($pool->buffer) }}</small>@endif</div>@endif
        </dl>
        @if ($extras !== [])<p class="k-shelf__more">@foreach ($extras as $name => $units)<span>{{ $name }}: <b class="k-num">{{ number_format($units) }}</b></span> @endforeach</p>@endif
        @if ($pool->deficit() > 0)<p class="k-shelf__short">{{ translate('promised_beyond_the_figure') }}: {{ number_format($pool->deficit()) }}</p>@endif
        @if ($pool->refusal)<p class="k-shelf__why">{{ $labels->publishSkip($pool->refusal) }}</p>@endif

        @if ($row['members'] !== [])
            <details>
                <summary>{{ translate('listings_sharing_this_stock') }} ({{ count($row['members']) }})</summary>
                <ul>
                    @foreach ($row['members'] as $member)
                        @php
                            $share = (array) $member->allocation;
                            $publishState = $member->snapshot['publish']['stock']['state'] ?? null;
                            $why = $share['reason'] ?? null ?: ($share['raising_blocked_by'] ?? null);
                        @endphp
                        <li>
                            <p><b><bdi>{{ $member->account?->name }}</bdi></b> <bdi>{{ $member->listing_key }}</bdi></p>
                            <p>
                                @if (empty($share['outside']))
                                    <span>{{ ($share['rule'] ?? 'equal') === 'equal' ? translate('stock_share_equal') : $labels->stockShareMode($share['rule']) }}</span>
                                    @isset($share['entitlement'])<span>{{ translate('stock_entitled') }}: {{ $share['entitlement'] }}</span>@endisset
                                    @if (($share['lag'] ?? 0) > 0)<span>{{ translate('stock_expected_sales_margin') }}: {{ $share['lag'] }}</span>@endif
                                    @isset($share['publish'])<span>{{ translate('stock_may_be_shown') }}: {{ $share['publish'] }}</span>@endisset
                                @endif
                                @if ($member->last_published_quantity !== null)<span>{{ translate('we_last_sent') }}: {{ $member->last_published_quantity }}</span>@endif
                                <span>{{ translate('the_channel_shows') }}: {{ $member->remote_quantity ?? translate('unknown_value') }}</span>
                                @if ($publishState)<span>{{ $labels->publishState($publishState) }}</span>@endif
                                @if ($why)<span class="k-shelf__why">{{ $labels->publishSkip($why) }}</span>@endif
                            </p>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
</article>
