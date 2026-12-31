{{-- Seven ways into the catalogue, because the right one depends on what is sold: round pictures read as departments, cards give a long name room, tiles are the arcade of the house, chips
     fit twenty of them above the fold, a rail is walked along, a mosaic leads with the first, rows say the name aloud. --}}
@php
    $cats = $__resolver->categories(limit: (int) ($s['limit'] ?? 12), picked: $s['category_ids'] ?? null);
    $catStyle = $s['style'] ?? 'circles';
@endphp
@if ($cats->isNotEmpty())
    @include('theme-sections.partials.heading', ['head' => [empty($s['title']) ? 'title' : 'eyebrow' => translate('shop_by_category')]])
    <div class="{{ match ($catStyle) { 'chips' => 'ml-cat-chips', 'rail' => 'ml-rail', 'mosaic' => 'lk-cats-mosaic', 'rows' => "lk-cats-rows is-{$s['row_colors']}", default => 'ml-grid' } }} ml-cats--{{ $catStyle }}" @if ($catStyle === 'rows') style="--lk-rows:{{ $s['row_columns'] }}" @endif>
        @foreach ($cats as $cat)
            @php
                $catIcon = category_icon_url($cat);
                $catUrl = route('products', ['category_id' => $cat->id]);
                $letter = mb_substr(trim((string) $cat->name), 0, 1);
            @endphp
            @if ($catStyle === 'chips')
                <a href="{{ $catUrl }}" class="ml-chip ml-reveal">@if ($catIcon)<img {{ sizedPicture($catIcon, sizes: '36px') }} alt="" width="36" height="36" loading="lazy" decoding="async">@endif<span>{{ $cat->name }}</span></a>
            @elseif ($catStyle === 'rows')
                <a href="{{ $catUrl }}" class="lk-cat-row ml-reveal">
                    <span class="lk-cat-row__name">{{ $cat->name }}</span>
                    <span class="lk-cat-row__art {{ $catIcon ? '' : 'is-letter' }}" aria-hidden="true">@if ($catIcon)<img {{ sizedPicture($catIcon, sizes: '200px') }} alt="" width="200" height="200" loading="lazy" decoding="async">@else{{ $letter }}@endif</span>
                </a>
            @else
                <a href="{{ $catUrl }}" class="{{ match ($catStyle) { 'cards' => 'ml-cat-card', 'tiles', 'rail', 'mosaic' => 'ml-cat-tile', default => 'ml-cat' } }} ml-reveal">
                    <span class="ml-cat__art {{ $catIcon ? '' : 'is-letter' }}" aria-hidden="true">@if ($catIcon)<img {{ sizedPicture($catIcon, sizes: 'auto, (max-width: 767.98px) 46vw, 300px') }} alt="" width="400" height="400" loading="lazy" decoding="async">@else{{ $letter }}@endif</span>
                    <span class="ml-cat__name">{{ $cat->name }}</span>
                </a>
            @endif
        @endforeach
    </div>
@endif
