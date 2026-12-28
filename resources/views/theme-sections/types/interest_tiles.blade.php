@use('App\Services\Theme\Studio\PictureTones')
{{-- Shop by interest: niches that lead to a list already filtered. A niche ends in the tone of its photograph and carries its words there; a circle has its name under it. --}}
@if (count($blocks))
    @php
        $interestStyle = $s['style'] ?? 'tiles';
        $rowId = ($interestStyle === 'circles' && $s['arrangement'] !== 'wrap') || $interestStyle === 'rail' ? 'ml-circles-' . ($__section['id'] ?? $loop->index) : null;
    @endphp
    @include('theme-sections.partials.heading')
    <div class="{{ $interestStyle === 'rail' ? 'ml-rail' : ($interestStyle === 'circles' ? 'ml-cat-chips ml-interests--circles is-' . $s['arrangement'] : 'ml-grid') }}"
         @if ($rowId) id="{{ $rowId }}" tabindex="0" role="group" aria-label="{{ $s['title'] ?: translate('swipe_to_see_more') }}" @endif>
        @foreach ($blocks as $tile)
            <a class="ml-tile ml-interest ml-interest--{{ $interestStyle }} ml-reveal" data-delay="{{ $loop->index % 6 }}"
               @if ($tile['link']) href="{{ $tile['link'] }}" @endif
               style="{{ app(PictureTones::class)->styleUnder(ink: $tile['text_color'] ?: '#ffffff', address: ($tile['image_mobile'] ?? null) ?: ($tile['image'] ?? null), edge: 'bottom') }}--lk-over:{{ max(0, min(90, (int) ($tile['overlay'] ?? 35))) / 100 }};min-height:var(--tb-h,260px)">
                @include('theme-sections.partials.picture', ['card' => $tile, 'section' => $s, 'placeholder' => $__placeholder])
                @if (!empty($tile['eyebrow']) || !empty($tile['title']) || !empty($tile['subtitle']))
                    <span class="ml-tile__body">
                        @if (!empty($tile['eyebrow']))<span class="ml-eyebrow">{{ $tile['eyebrow'] }}</span>@endif
                        @if (!empty($tile['title']))<h4>{{ $tile['title'] }}</h4>@endif
                        @if (!empty($tile['subtitle']))<p>{{ $tile['subtitle'] }}</p>@endif
                    </span>
                @endif
            </a>
        @endforeach
    </div>
@endif
