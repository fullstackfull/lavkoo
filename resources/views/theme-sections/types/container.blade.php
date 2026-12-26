@use('App\Services\Theme\Components\ContainerAreas')
@use('App\Services\Theme\Experience\ExperienceContrast')
@php $areas = ContainerAreas::of($rawBlocks); @endphp
@include('theme-sections.partials.heading')
<div class="lk-areas is-{{ $s['style'] }} is-phone-{{ $s['on_a_phone'] }}" style="--lk-shares:{{ implode(' ', array_map(static fn (array $area): string => 'minmax(0,' . (int) ($area['settings']['share'] ?? 1) . 'fr)', $areas)) }}">
    @foreach ($areas as $area)
        @php $ground = $area['settings']['background'] ?? null; @endphp
        <div class="lk-area ml-reveal is-{{ $area['settings']['alignment'] ?? 'section' }} is-{{ $area['settings']['vertical'] ?? 'top' }} {{ $ground ? 'has-colour' : '' }}" style="--lk-inside:{{ (int) ($area['settings']['padding'] ?? 0) }}px;@if ($ground)--lk-panel:{{ $ground }};--lk-ink:{{ app(ExperienceContrast::class)->inkOn(ground: $ground) }}@endif" data-delay="{{ $loop->index % 6 }}">
            @foreach (collect($area['blocks'])->chunkWhile(static fn (array $piece, int $position, $together): bool => $piece['type'] === $together->last()['type'] && in_array($piece['type'], ['usp', 'button'], true)) as $together)
                @include('theme-sections.partials.pieces-of-an-area', ['kind' => $together->first()['type'], 'pieces' => $together])
            @endforeach
        </div>
    @endforeach
</div>
