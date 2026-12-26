@use('App\Services\Theme\Experience\ExperienceContrast')
@use('App\Services\Theme\OfferCalendar')
@include('theme-sections.partials.heading')
<ul class="lk-offers lk-items" tabindex="0" aria-label="{{ $s['title'] ?: translate('offer_calendar') }}">
    @foreach ($rawBlocks as $offer)
        @php
            $card = $offer['settings'];
            $ground = $card['background'] ?? null;
            $isOver = $offer['state'] === OfferCalendar::OVER;
        @endphp
        <li class="lk-offer is-{{ $offer['state'] }} ml-reveal {{ $ground ? 'has-colour' : '' }}" @if ($ground) style="--lk-panel:{{ $ground }};--lk-ink:{{ app(ExperienceContrast::class)->inkOn(ground: $ground) }}" @endif data-delay="{{ $loop->index % 6 }}">
            @if (!empty($card['image']))<div class="lk-offer__media">@include('theme-sections.partials.picture', ['card' => $card, 'section' => $s])</div>@endif
            <div class="lk-offer__words">
                <p class="lk-offer__when">
                    @if ($offer['state'] === OfferCalendar::NOW)<b>{{ translate('on_now') }}</b>@endif
                    @if ($offer['when'] !== '')<span>{{ $offer['when'] }}</span>@endif
                </p>
                @if (!empty($card['title']))<h3>{{ $card['title'] }}</h3>@endif
                @if (!empty($card['body']))<p>{{ $card['body'] }}</p>@endif
                @if (!empty($card['link']) && !$isOver)<a class="ml-viewall" href="{{ $card['link'] }}">{{ $card['button_text'] ?: translate('read_more') }}</a>@endif
            </div>
        </li>
    @endforeach
</ul>
