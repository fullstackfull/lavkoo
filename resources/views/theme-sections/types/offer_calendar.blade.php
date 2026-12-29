@use('App\Services\Theme\Experience\ExperienceContrast')
@use('App\Services\Theme\OfferCalendar')
@include('theme-sections.partials.heading')
{{-- Beside pictures an offer without one of its own stands with a drawn one, not over an empty place. --}}
@php $__pictured = collect($rawBlocks)->contains(fn (array $offer): bool => !empty($offer['settings']['image'])); @endphp
<ul class="lk-offers lk-items" tabindex="0" aria-label="{{ $s['title'] ?: translate('offer_calendar') }}">
    @foreach ($rawBlocks as $offer)
        @php
            $card = $offer['settings'];
            $ground = $card['background'] ?? null;
            $isOver = $offer['state'] === OfferCalendar::OVER;
        @endphp
        <li class="lk-offer is-{{ $offer['state'] }} ml-reveal {{ $ground ? 'has-colour' : '' }}" @if ($ground) style="--lk-panel:{{ $ground }};--lk-ink:{{ app(ExperienceContrast::class)->inkOn(ground: $ground) }}" @endif>
            @if (!empty($card['image']))<div class="lk-offer__media">@include('theme-sections.partials.picture', ['card' => $card, 'section' => $s])</div>
            @elseif ($__pictured)<div class="lk-offer__media is-drawn" aria-hidden="true"><x-lk.scene :name="$isOver ? 'candle_out' : ($offer['state'] === OfferCalendar::NOW ? 'gift' : 'ticket')" height="150" /></div>@endif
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
