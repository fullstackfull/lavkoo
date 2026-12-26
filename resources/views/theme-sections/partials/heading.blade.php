@if (!empty($s['eyebrow']) || !empty($s['title']) || !empty($s['subtitle']))
    <div class="ml-sec-head ml-reveal">
        <div>
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        </div>
        @isset($rowId)
            <div class="ml-rail-btns">
                <button type="button" class="ml-rail-btn" data-ml-rail="{{ $rowId }}" data-dir="-1" aria-label="{{ translate('previous') }}">&#8249;</button>
                <button type="button" class="ml-rail-btn" data-ml-rail="{{ $rowId }}" data-dir="1" aria-label="{{ translate('next') }}">&#8250;</button>
            </div>
        @endisset
    </div>
@endif
