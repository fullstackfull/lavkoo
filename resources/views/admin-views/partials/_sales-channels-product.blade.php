{{-- Where a product of the platform stands on each further channel. Read only; it calls no channel. Expects $product on edit; omit it on create. --}}
@php
    use App\Http\Controllers\Admin\SalesChannels\Support\ListingLabels;
    use App\Services\SalesChannels\Listings\ProductChannelPanel;

    $channelPanel = app(ProductChannelPanel::class);
    $channelLabels = app(ListingLabels::class);
    $channelProductId = isset($product) ? (int) $product->id : null;
    $channelRows = $channelPanel->for($channelProductId);
    $channelProductProblems = $channelRows === [] ? [] : $channelPanel->productProblems($channelProductId);
@endphp
@if ($channelRows !== [])
    <div class="k-field k-channels">
        <div class="k-field__named">
            <span class="k-field__label">{{ translate('sales_channels') }}</span>
            <a class="k-link" href="{{ route('admin.sales-channels.listings.show', $channelProductId) }}">{{ translate('put_this_product_on_a_channel') }}</a>
        </div>
        <p class="k-field__hint">{{ translate('product_channels_card_help') }}</p>
        @if ($channelProductProblems !== [])
            <x-k.word tone="warning">
                <b>{{ translate('this_product_is_not_ready_for_any_channel_yet') }}</b>
                <ul>
                    @foreach ($channelProductProblems as $problem)
                        <li>{{ $channelLabels->problem($problem) }}</li>
                    @endforeach
                </ul>
            </x-k.word>
        @endif
        <ul class="k-channels__list">
            @foreach ($channelRows as $row)
                <li>
                    <div class="k-channels__who"><strong><bdi>{{ $row['account']->name }}</bdi></strong><span>{{ translate('sales_channel_' . $row['account']->channel) }}</span></div>
                    <div class="k-channels__state {{ $row['problems'] !== [] ? 'is-bad' : '' }}">
                        <b>{{ $channelLabels->state($row['state']) }}</b>
                        @if ($row['problems'] !== [])
                            <span>{{ $channelLabels->problems(array_slice($row['problems'], 0, 3)) }}</span>
                        @elseif ($row['state'] === 'not_offered' && !$row['canCreate'])
                            <span>{{ translate('channel_cannot_create_listings') }}</span>
                        @endif
                    </div>
                    @if ($row['listing'])
                        <dl>
                            @if ($row['listing']->listing_key)<div><dt>{{ translate('listing_key') }}</dt><dd><bdi>{{ $row['listing']->listing_key }}</bdi></dd></div>@endif
                            <div><dt>{{ translate('publishing') }}</dt><dd>
                                {{ $row['listing']->inventory_publish ? translate('stock') : '' }}
                                {{ $row['listing']->price_publish ? translate('price') : '' }}
                                @unless ($row['listing']->inventory_publish || $row['listing']->price_publish)
                                    {{ translate('nothing_is_published_yet') }}
                                @endunless
                            </dd></div>
                            @if ($row['listing']->last_published_at)<div><dt>{{ translate('last_published') }}</dt><dd>{{ dateForItsReaders($row['listing']->last_published_at, 'j F Y, g:i A') }}</dd></div>@endif
                        </dl>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="k-field__hint">{{ translate('product_channels_card_footnote') }}</p>
    </div>
@endif
