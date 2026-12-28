{{--
    The house of the machines: every room is an arch, and the light behind it is what the measured signals say of it. In a room only its own
    storey stands there; the round button opens the whole house. Only the rooms this person may enter are in it (MonitoringNavigation); the
    controller asks once more.
--}}
@php
    $storeys = [['situation', 'application'], ['infrastructure'], ['clients', 'business'], ['operations']];
    $here = collect($storeys)->search(fn (array $wings) => collect($wings)->contains(fn (string $wing) => collect($groups[$wing] ?? [])->contains('active', true)));
    $lights = $pulse['rooms'] ?? [];
    $figures = collect($panel['services'] ?? [])->whereNotNull('value')->keyBy('section');
@endphp
<nav class="mon-rail k-house {{ $isWholeHouse ? 'is-whole' : '' }}" aria-label="{{ translate('monitoring') }}" @unless ($isWholeHouse) data-k-house @endunless>
    @unless ($isWholeHouse)
        <button type="button" class="k-round k-house__all" data-mon-rail-toggle aria-expanded="false" aria-label="{{ translate('all_rooms') }}" data-k-tip="{{ translate('all_rooms') }}"><x-k.icon name="grid" /></button>
    @endunless
    <svg class="k-house__roof" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true"><path d="M.4 10 50 .6 99.6 10" /></svg>
    @foreach ($storeys as $place => $wings)
        <div class="k-house__storey {{ $place === $here ? 'is-here' : '' }}">
            @foreach ($wings as $wing)
                @continue(empty($groups[$wing]))
                <div class="k-house__wing" style="--k-rooms: {{ count($groups[$wing]) }}">
                    <span class="k-house__name">{{ translate($groupLabels[$wing] ?? $wing) }}</span>
                    <ul>
                        @foreach ($groups[$wing] as $item)
                            @php $light = $lights[$item['key']] ?? null; @endphp
                            <li>
                                <a class="k-door {{ ($item['built'] ?? true) ? '' : 'is-unbuilt' }}" data-mon-room="{{ $item['key'] }}" @if ($light) data-state="{{ $light }}" @endif @if ($item['active']) aria-current="page" @endif
                                   href="{{ route('admin.monitoring.section', ['section' => $item['key'], 'range' => $range]) }}"
                                   data-k-tip="{{ translate($item['hint']) }}@if (!($item['built'] ?? true)) {{ translate('not_installed_in_this_build') }}@endif">
                                    <span class="k-door__arch" aria-hidden="true"><x-k.icon :name="$item['icon']" :size="20" /></span>
                                    <span class="k-door__name">{{ translate($item['label']) }}</span>
                                    <span class="visually-hidden" data-mon-light>{{ match ($light) { 'healthy' => translate('it_runs'), 'degraded' => translate('it_is_slowed_down'), 'critical' => translate('it_needs_you'), default => '' } }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    @endforeach
    @if ($isWholeHouse)
        <p class="k-house__key">
            <span><i data-state="healthy"></i>{{ translate('it_runs') }}</span>
            <span><i data-state="degraded"></i>{{ translate('it_is_slowed_down') }}</span>
            <span><i data-state="critical"></i>{{ translate('it_needs_you') }}</span>
            <span><i></i>{{ translate('nothing_measures_whether_it_runs') }}</span>
        </p>
    @endif
</nav>
