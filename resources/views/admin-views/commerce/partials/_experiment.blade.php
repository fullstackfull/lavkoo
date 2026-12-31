{{-- One experiment: its versions beside each other, how the visitors are shared between them, and what the numbers allow to be said. Pass $experiment, $onStage. --}}
@php
    use App\Services\Analytics\Reporting\WhatThePartsSold;
    use App\Services\Commerce\ExperimentVersions;
    use App\Services\Commerce\RuleWords;

    $section = $sections[$experiment->section_uuid] ?? null;
    $shown = $versions->of(experiment: $experiment, section: $section);
    $came = $results[$experiment->id] ?? null;
    $seen = $came === null ? array_sum(array_column($shown, 'visitors')) : array_sum(array_column($came, 'seen'));
    $better = $came === null ? null : WhatThePartsSold::better(figures: $came);
@endphp
<article class="k-pane k-trial {{ $onStage ? 'k-night k-stage' : '' }} is-{{ $experiment->status }}" id="experiment-{{ $experiment->id }}">
    <header class="k-trial__head">
        <div>
            <h2><bdi>{{ $experiment->name }}</bdi>
                @if ($experiment->status === 'running')
                    <x-k.badge tone="good">{{ translate('experiment_running') }}</x-k.badge>
                @elseif ($experiment->status === 'draft')
                    <x-k.badge>{{ translate('experiment_not_started') }}</x-k.badge>
                @else
                    <x-k.badge>{{ translate('experiment_stopped') }}</x-k.badge>
                @endif
            </h2>
            <p>@if ($section){{ $section['name'] }} {{ RuleWords::within(translate('in_the_page')) }} <bdi>{{ $section['page'] }}</bdi>@else{{ translate('its_section_is_on_no_published_page_any_more_so_it_changes_nothing') }}@endif</p>
        </div>
        @if ($editable)
            <div class="k-group__do">
                @if ($experiment->status === 'draft')
                    <form action="{{ route('admin.commerce.experiments.update') }}" method="post">
                        @csrf
                        <input type="hidden" name="id" value="{{ $experiment->id }}">
                        <input type="hidden" name="status" value="running">
                        <button type="submit" class="k-btn k-btn--primary k-btn--sm">{{ translate('start') }}</button>
                    </form>
                @endif
                @if ($experiment->status === 'running')
                    <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-bs-toggle="modal" data-bs-target="#experiment-{{ $experiment->id }}-stop">{{ translate('stop') }}</button>
                @endif
                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('delete') }}: {{ $experiment->name }}" data-k-tip="{{ translate('delete') }}" data-bs-toggle="modal" data-bs-target="#experiment-{{ $experiment->id }}-delete"><x-k.icon name="trash" :size="16" /></button>
            </div>
        @endif
    </header>

    <div class="k-trial__versions">
        @foreach ($section || count($shown) > 1 ? $shown : [] as $version)
            <figure class="k-version">
                @include('admin-views.commerce.partials._version-frame', ['says' => $version['says'], 'changes' => $version['changes']])
                <figcaption>
                    <b class="k-version__letter">{{ $version['letter'] }}</b>
                    <span>
                        @if ($loop->first)
                            {{ translate('as_the_shop_shows_it_today') }}
                        @else
                            {{ translate('what_differs') }}: {{ implode(isReadFromTheRight() ? '، ' : ', ', array_map(static fn (string $field): string => ExperimentVersions::wordOf(field: $field), $version['changes'])) }}
                        @endif
                    </span>
                </figcaption>
            </figure>
        @endforeach
        @if (count($shown) === 1)
            <p class="k-trial__alone">{{ translate('it_has_no_other_version_so_there_is_nothing_to_compare') }}</p>
        @endif
    </div>

    @if (count($shown) > 1)
        <div class="k-trial__shares" role="img" aria-label="{{ implode(', ', array_map(static fn (array $version): string => $version['letter'] . ': ' . percentInFigures(figure: $version['share']), $shown)) }}">
            @foreach ($shown as $version)
                @if ($version['share'] > 0)<span style="--k-share:{{ $version['share'] }}"><b>{{ $version['letter'] }}</b> <bdi class="k-num">{{ percentInFigures(figure: $version['share']) }}</bdi> @if ($came === null && $version['visitors'])<small>{{ translate('seen_by') }} {{ countOf(of: 'customer', count: $version['visitors']) }}</small>@endif</span>@endif
            @endforeach
        </div>
        @if ($came !== null && $seen > 0)
            <div class="k-trial__came">
                <table>
                    <thead><tr><th scope="col">{{ translate('version') }}</th>@foreach (['visitors_who_saw_it', 'clicked_in_it', 'put_something_in_the_basket', 'orders', 'sold'] as $heading)<th scope="col">{{ translate($heading) }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach (array_values($came) as $row)
                        <tr @class(['is-better' => $better !== null && $better === array_keys($came)[$loop->index]])>
                            <th scope="row"><b class="k-version__letter">{{ $shown[$loop->index]['letter'] ?? '' }}</b></th>
                            @foreach (['seen', 'clicked', 'added', 'orders'] as $figure)<td>{{ number_format($row[$figure]) }}</td>@endforeach
                            <td>@forelse ($row['taken'] as $code => $sum)<bdi dir="ltr">{{ amountWithCode(amount: $sum, currencyCode: $code) }}</bdi>@empty —@endforelse</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="k-trial__verdict">
            @if ($experiment->status === 'draft')
                {{ translate('everyone_sees_version_a_until_you_start_it') }}
            @elseif ($seen === 0)
                {{ translate('no_visitor_has_been_counted_in_the_last_30_days') }}
            @elseif ($better !== null)
                <strong>{{ translate('bought_from_more_often_than_version_a') }}: {{ strtoupper($better) }}.</strong> {{ translate('the_difference_is_larger_than_chance_usually_makes_it') }}
            @elseif ($came !== null)
                {{ translate('no_version_is_ahead_yet_by_more_than_chance_makes_it_let_it_run_on') }}
            @else
                {{ translate('no_version_can_be_called_better_only_the_visitors_of_the_new_versions_are_counted_not_what_they_bought') }}
            @endif
        </p>
    @endif
</article>
@if ($editable)
    @push('commerce-windows')
        @if ($experiment->status === 'running')
            <x-k.dialog :id="'experiment-' . $experiment->id . '-stop'" size="narrow" :title="translate('stop_this_experiment')" :of="$experiment->name" :lead="translate('everyone_sees_version_a_again_a_stopped_experiment_cannot_start_a_second_time')">
                <form action="{{ route('admin.commerce.experiments.update') }}" method="post">
                    @csrf
                    <input type="hidden" name="id" value="{{ $experiment->id }}">
                    <input type="hidden" name="status" value="stopped">
                    <div class="modal-footer">
                        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('stop') }}</button>
                    </div>
                </form>
            </x-k.dialog>
        @endif
        <x-k.dialog :id="'experiment-' . $experiment->id . '-delete'" size="narrow" :title="asked(translate('delete_this_experiment'))" :of="$experiment->name" :lead="translate('everyone_sees_the_section_as_it_is_published')">
            <form action="{{ route('admin.commerce.experiments.delete') }}" method="post">
                @csrf
                <input type="hidden" name="id" value="{{ $experiment->id }}">
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--danger">{{ translate('delete') }}</button>
                </div>
            </form>
        </x-k.dialog>
    @endpush
@endif
