{{-- Of which days the figures are, with what they are compared, and how fresh the last one is. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $year = static fn (string ...$days): string => array_filter($days, static fn (string $day): bool => substr($day, 0, 4) !== date('Y')) === [] ? '' : ' Y';
    $said = static fn (string $from, string $to): string => $from === $to ? dateForItsReaders($from, 'l j F' . $year($from)) : dateForItsReaders($from, 'j F' . $year($from, $to)) . ' – ' . dateForItsReaders($to, 'j F' . $year($from, $to));
    $isCompared = in_array($section, ['overview', 'revenue'], true);
@endphp
<p class="k-visits__of" data-k-of-days="{{ $window->fromDate() }}/{{ $window->toDate() }}">
    <span><x-k.icon name="calendar" :size="15" />{{ $said($window->fromDate(), $window->toDate()) }}</span>
    @if ($isCompared)<span>{{ translate('compared_with') }} {{ $said($window->previousFromDate(), $window->previousToDate()) }}</span>@endif
    @if ($isCompared && $window->days === 1 && $window->includesToday())<span>{{ translate('the_day_is_not_over_yet') }}</span>@endif
    @if ($health['last_event_at'] ?? null)
        <span @if ($window->includesToday()) data-k-tip="{{ translate('todays_rollup_is_still_running_so_today_is_read_live') }}" @endif><i class="k-visits__beat" aria-hidden="true"></i>{{ translate('last_visit_written_down') }}: <time datetime="{{ $health['last_event_at'] }}">{{ WordsOfTheVisits::howLongAgo($health['last_event_at']) }}</time></span>
    @endif
    @if ($window->includesToday() && ($health['last_rollup_at'] ?? null))
        <span data-k-tip="{{ translate('the_lists_are_gathered_every_hour_so_a_headline_can_be_a_little_ahead_of_them') }}" tabindex="0">{{ translate('the_lists_were_gathered') }}: <time datetime="{{ $health['last_rollup_at'] }}">{{ WordsOfTheVisits::howLongAgo($health['last_rollup_at']) }}</time></span>
    @endif
</p>
