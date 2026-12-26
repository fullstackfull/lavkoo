{{-- Shop by interest: big tiles that land on a ready-made filtered page. --}}

@if (count($blocks))
    @php
        $interestStyle = $s['style'] ?? 'tiles';
        $rowId = $interestStyle === 'circles' && $s['arrangement'] !== 'wrap' ? 'ml-circles-' . ($__section['id'] ?? $loop->index) : null;
    @endphp
    @if (!empty($s['title']) || !empty($s['eyebrow']))
        <div class="ml-sec-head ml-reveal">
            <div>
                @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
                @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            </div>
            @if ($rowId)
                <div class="ml-rail-btns">
                    <button type="button" class="ml-rail-btn" data-ml-rail="{{ $rowId }}" data-dir="-1" aria-label="{{ translate('previous') }}">&#8249;</button>
                    <button type="button" class="ml-rail-btn" data-ml-rail="{{ $rowId }}" data-dir="1" aria-label="{{ translate('next') }}">&#8250;</button>
                </div>
            @endif
        </div>
    @endif
    <div class="{{ $interestStyle === 'rail' ? 'ml-rail' : ($interestStyle === 'circles' ? 'ml-cat-chips ml-interests--circles is-' . $s['arrangement'] : 'ml-grid') }}"
         @if ($rowId) id="{{ $rowId }}" tabindex="0" role="group" aria-label="{{ $s['title'] ?: translate('swipe_to_see_more') }}" @endif>
        @foreach ($blocks as $tile)
            @php $tileOverlay = max(0, min(90, (int) ($tile['overlay'] ?? 35))) / 100; @endphp
            <a class="ml-tile ml-interest ml-interest--{{ $interestStyle }} ml-reveal" data-delay="{{ $loop->index % 6 }}"
               @if ($tile['link']) href="{{ $tile['link'] }}" @endif
               style="color:{{ $tile['text_color'] ?: '#fff' }}{{ in_array(strtolower($tile['text_color'] ?? ''), ['', '#fff', '#ffffff'], true) ? '' : ';--lk-veil:0%' }};min-height:var(--tb-h,260px)">
                @include('theme-sections.partials.picture', ['card' => $tile, 'section' => $s, 'placeholder' => $__placeholder])
                <span class="ml-tile__scrim" style="background:linear-gradient(180deg,rgba(0,0,0,{{ $tileOverlay / 3 }}),rgba(0,0,0,{{ $tileOverlay }}))"></span>
                <span class="ml-tile__body">
                    @if (!empty($tile['eyebrow']))<span class="ml-eyebrow" style="color:inherit;opacity:.85">{{ $tile['eyebrow'] }}</span>@endif
                    @if (!empty($tile['title']))<h4>{{ $tile['title'] }}</h4>@endif
                    @if (!empty($tile['subtitle']))<p>{{ $tile['subtitle'] }}</p>@endif
                </span>
            </a>
        @endforeach
    </div>
@endif
