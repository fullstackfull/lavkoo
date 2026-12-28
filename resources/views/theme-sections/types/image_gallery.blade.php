@php $rowId = $s['style'] === 'rail' ? 'ml-gallery-' . ($__section['id'] ?? $loop->index) : null; @endphp
@include('theme-sections.partials.heading')
<div class="lk-gallery lk-items is-{{ $s['style'] }} has-caption-{{ $s['caption'] }}" @if ($rowId) id="{{ $rowId }}" tabindex="0" role="group" aria-label="{{ $s['title'] ?: translate('swipe_to_see_more') }}" @endif style="--lk-corner:{{ (int) $s['corner'] }}px">
    @foreach ($rawBlocks as $picture)
        <figure class="ml-reveal" data-delay="{{ $loop->index % 6 }}">
            @include('theme-sections.partials.picture', ['card' => $picture['settings'], 'section' => $s])
            @if (!empty($picture['settings']['title']) && $s['caption'] !== 'none')<figcaption>{{ $picture['settings']['title'] }}</figcaption>@endif
            @if (!empty($picture['settings']['link']))
                <a class="lk-cover" href="{{ $picture['settings']['link'] }}" aria-label="{{ ($picture['settings']['title'] ?? '') ?: translate('open') }}"></a>
            @endif
        </figure>
    @endforeach
</div>
