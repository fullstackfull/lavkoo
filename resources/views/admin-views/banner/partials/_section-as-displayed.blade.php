{{-- One section of a page, with the arrangement the shop gives it: the slides of a slideshow pushed along, a mosaic with its large and small tiles, a strip, two halves. --}}
@php
    $arranged = match ($group['type']) {
        'hero_banner' => 'hero',
        'banner_mosaic' => 'mosaic',
        'split_banner' => 'split',
        'banner_strip' => 'strip',
        'store_banner' => ($group['layout'] ?? '') === 'mosaic' ? 'mosaic' : 'grid',
        default => 'grid',
    };
    $sizeNames = ['small' => translate('small_tile'), 'wide' => translate('wide_tile'), 'tall' => translate('tall_tile'), 'large' => translate('large_tile')];
@endphp
<figure class="k-section is-{{ $arranged }}" style="--k-columns: {{ min(4, max(1, $group['columns'] ?? 1)) }}">
    <div class="k-section__set">
        @foreach ($group['cards'] as $index => $card)
            @php
                $span = $card['span'] ?? null;
                $isLinked = !empty($card['banner_id']);
                $size = $arranged === 'mosaic' && $span ? ($sizeNames[$span] ?? $span) : ($group['type'] === 'hero_banner' ? translate('slide') . ' ' . ($index + 1) : null);
                $said = implode(' — ', array_filter([$size, $card['title'] ?? null, $isLinked ? translate('edit_banner') . ' #' . $card['banner_id'] : null]));
            @endphp
            <{{ $isLinked ? 'a' : 'span' }} @class(['k-section__tile', 'is-' . $span => $span && $arranged === 'mosaic', 'is-off' => $isLinked && ($card['published'] ?? true) === false, 'is-empty' => empty($card['image'])]) data-k-tip="{{ $said }}"
                @if ($isLinked) href="{{ route('admin.banner.update', ['id' => $card['banner_id']]) }}" aria-label="{{ $said }}" @endif>
                @if (!empty($card['image']))
                    <img src="{{ $card['image'] }}" alt="{{ $card['title'] ?? '' }}" loading="lazy">
                @else
                    <span>{{ translate('no_image_yet') }}</span>
                @endif
                @if ($group['type'] === 'hero_banner')<b class="k-num">{{ $index + 1 }}</b>@endif
                @if ($isLinked)<i><x-k.icon name="edit" :size="14" /></i>@endif
                @if ($isLinked)
                    @if (($card['published'] ?? true) === false)<em>{{ translate('unpublished') }}</em>@endif
                @endif
            </{{ $isLinked ? 'a' : 'span' }}>
        @endforeach
    </div>
    <figcaption>{{ $group['label'] }}</figcaption>
</figure>
