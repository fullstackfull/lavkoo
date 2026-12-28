@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- The endpoints by the part of the shop they belong to. --}}
@php($parts = collect($data['endpoints'])->groupBy(fn (array $endpoint): string => $endpoint['audience'] . '-' . $endpoint['group']))
@php($isMixed = collect($data['endpoints'])->pluck('audience')->unique()->count() > 1)
<section class="k-pane k-reference">
    @include('admin-views.telemetry.developer._filters', ['data' => $data, 'section' => $section])
    @if ($parts->count() > 1)
        <nav class="k-reference__parts" aria-label="{{ translate('part_of_the_shop') }}">
            @foreach ($parts as $part => $its)
                <a href="#part-{{ $part }}">{{ Words::nameOfGroup(group: $its[0]['group']) }} <b class="k-num">{{ $its->count() }}</b></a>
            @endforeach
        </nav>
    @endif
    @forelse ($parts as $part => $its)
        <section class="k-reference__part" id="part-{{ $part }}">
            <h2>{{ Words::nameOfGroup(group: $its[0]['group']) }}@if ($isMixed) <span>{{ Words::ofCaller(audience: $its[0]['audience']) }}</span>@endif</h2>
            @foreach ($its as $endpoint)
                @include('admin-views.telemetry.developer._endpoint-row', ['endpoint' => $endpoint, 'usual' => $usual ?? null])
            @endforeach
        </section>
    @empty
        <x-k.empty scene="search_none" :title="translate('no_endpoint_is_like_that')" :text="$none ?? null" />
    @endforelse
    @if ($data['pages'] > 1)
        <nav class="k-reference__turn" aria-label="{{ translate('pages') }}">
            @if ($data['page'] > 1)
                <a class="k-btn k-btn--ghost k-btn--sm" rel="prev" href="{{ request()->fullUrlWithQuery(['page' => $data['page'] - 1]) }}">{{ translate('previous') }}</a>
            @endif
            <span>{{ translate('page') }} <b class="k-num">{{ $data['page'] }}</b> {{ Str::lcfirst(translate('of')) }} <b class="k-num">{{ $data['pages'] }}</b></span>
            @if ($data['page'] < $data['pages'])
                <a class="k-btn k-btn--ghost k-btn--sm" rel="next" href="{{ request()->fullUrlWithQuery(['page' => $data['page'] + 1]) }}">{{ translate('next') }}</a>
            @endif
        </nav>
    @endif
</section>
