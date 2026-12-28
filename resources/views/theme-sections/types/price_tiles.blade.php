{{-- Shop by what one can spend: price tags on a string, each opening the list with that band already set. The one way in a category tree cannot offer. --}}
@if (count($blocks))
    @include('theme-sections.partials.heading')
    <div class="ml-grid ml-price-tiles">
        @foreach ($__section['blocks'] ?? [] as $bandBlock)
            @php
                // Its own settings, not the banner-shaped card blockCards() builds: a price band is a pair of figures, not a picture.
                $band = $bandBlock['settings'] ?? [];
                // Not (int): three of the six currencies are thousandths (KWD, BHD, OMR), so a band of half a dinar truncated to 0 made the
                // tile say "0+" and filtered the listing at nothing. The label and the query use the same typed value (F-10).
                $min = max(0, (float) ($band['min'] ?? 0));
                $max = max(0, (float) ($band['max'] ?? 0));
                $query = ['min_price' => $min] + ($max > 0 ? ['max_price' => $max] : []);
            @endphp
            <a class="ml-price-tile ml-reveal {{ !empty($band['image']) ? 'has-picture' : '' }}" href="{{ route('products', $query) }}">
                @if (!empty($band['image']))<img src="{{ $band['image'] }}" alt="" loading="lazy" decoding="async">@endif
                <span class="ml-price-tile__label">
                    @if (!empty($band['label'])){{ $band['label'] }}
                    @elseif ($max > 0 && $min <= 0)<small>{{ translate('up_to') }}</small> <bdi>{{ webCurrencyConverter(amount: $max) }}</bdi>
                    @elseif ($max > 0)<small><bdi>{{ webCurrencyConverter(amount: $min) }}</bdi></small><i> - </i><bdi>{{ webCurrencyConverter(amount: $max) }}</bdi>
                    @else<bdi>{{ webCurrencyConverter(amount: $min) }}+</bdi>@endif
                </span>
            </a>
        @endforeach
    </div>
@endif
