{{-- Of the visitors who came for the first time in a week, how many came again: every week lays a row of stones, and the older a row is the longer it has had to grow. A stone is as dense as many came. --}}
@php
    use Illuminate\Support\Carbon;

    $cohorts = $data['cohorts']['cohorts'] ?? [];
    $thisWeek = Carbon::today()->startOfWeek();
    $rows = collect($cohorts)->map(static function (array $cohort) use ($thisWeek): array {
        $first = Carbon::parse($cohort['cohort']);
        $old = max(0, (int) round($first->diffInDays($thisWeek) / 7));

        return $cohort + ['first' => $first, 'old' => $old];
    });
    $nextWeek = $rows->filter(static fn (array $row): bool => $row['old'] >= 2);
    $came = $nextWeek->sum(static fn (array $row): int => $row['retention'][1]['visitors'] ?? 0);
    $back = $nextWeek->sum('size') > 0 ? round(100 * $came / $nextWeek->sum('size'), 1) : null;
    $most = max(1, (float) $rows->flatMap(static fn (array $row): array => array_column(array_slice($row['retention'], 1, null, true), 'pct'))->max());
@endphp
<section class="k-pane k-wall" aria-label="{{ translate('weekly_retention') }}">
    @if (($data['cohorts']['state'] ?? '') !== 'ok')
        @include('admin-views.analytics.sections._empty', ['state' => $data['cohorts']['state'] ?? 'no_traffic'])
    @else
        <header class="k-wall__head">
            <b class="k-wall__answer k-num">{{ $back === null ? '—' : percentInFigures(figure: $back) }}</b>
            <p><strong>{{ $back === null ? translate('it_takes_two_weeks_before_this_can_be_said') : translate('of_new_visitors_came_again_in_the_next_week') }}</strong>{{ translate('each_row_is_the_visitors_who_arrived_for_the_first_time_that_week_the_columns_are_how_many_of_them_came_back_in_the_weeks_after') }}</p>
        </header>
        <div class="k-wall__scroll">
            <table class="k-wall__stones">
                <thead>
                <tr>
                    <th scope="col">{{ translate('first_seen') }}</th>
                    <th scope="col">{{ translate('visitors') }}</th>
                    @for ($week = 1; $week < 8; $week++)
                        <th scope="col">{{ $week === 1 ? translate('the_week_after') : translate('week') . ' ' . $week }}</th>
                    @endfor
                </tr>
                </thead>
                <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <th scope="row">{{ dateForItsReaders($row['first'], 'j F') }}</th>
                        <td><span class="k-wall__stone is-first">{{ number_format($row['size']) }}</span></td>
                        @for ($week = 1; $week < 8; $week++)
                            @php($stone = $row['retention'][$week] ?? null)
                            <td>
                                @if ($week <= $row['old'])
                                    <span @class(['k-wall__stone', 'is-open' => $week === $row['old'], 'is-dense' => ($stone['pct'] ?? 0) / $most > .55]) style="--k-dense: {{ max($week === $row['old'] ? 22 : 0, round(100 * ($stone['pct'] ?? 0) / $most)) }}%; --k-turn: {{ $week }}"
                                        data-k-tip="{{ translate('visitors') }}: {{ number_format($stone['visitors'] ?? 0) }}" @if ($week === $row['old']) data-k-tip-note="{{ translate('this_week_is_not_over_yet') }}" @endif>{{ percentInFigures(figure: $stone['pct'] ?? 0) }}</span>
                                @endif
                            </td>
                        @endfor
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="k-note k-wall__key"><i class="k-wall__stone is-open" aria-hidden="true"></i>{{ translate('this_week_is_not_over_yet') }}</p>
    @endif
</section>
