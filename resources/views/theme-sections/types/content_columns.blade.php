@use('App\Services\Theme\Experience\ExperienceContrast')
@php $rowId = $s['arrangement'] === 'rail' ? 'ml-cards-' . ($__section['id'] ?? $loop->index) : null; @endphp
@include('theme-sections.partials.heading')
<div class="lk-columns lk-items is-{{ $s['style'] }} is-{{ $s['arrangement'] }} is-{{ $s['vertical'] }}" @if ($rowId) id="{{ $rowId }}" tabindex="0" role="group" aria-label="{{ $s['title'] ?: translate('swipe_to_see_more') }}" @endif>
    @foreach ($rawBlocks as $column)
        @php
            $card = $column['settings'];
            $ground = $card['background'] ?? null;
        @endphp
        <div class="lk-column ml-reveal {{ $ground ? 'has-colour' : '' }}" @if ($ground) style="--lk-panel:{{ $ground }};--lk-ink:{{ app(ExperienceContrast::class)->inkOn(ground: $ground) }}" @endif data-delay="{{ $loop->index % 6 }}">
            @if (!empty($card['image']))<div class="lk-column__media">@include('theme-sections.partials.picture', ['card' => $card, 'section' => $s])</div>@endif
            @if (!empty($card['title']))<h3>{{ $card['title'] }}</h3>@endif
            @if (!empty($card['body']))<p>{{ $card['body'] }}</p>@endif
            @if (!empty($card['link']))<a class="ml-viewall" href="{{ $card['link'] }}">{{ $card['button_text'] ?: translate('read_more') }}<x-lk.icon name="arrow-end" directional /></a>@endif
        </div>
    @endforeach
</div>
