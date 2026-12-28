{{-- One planned task on a line: what it does and when, when it last ran, when it is due; pressed, its command, its last error and its share of successes. Expects: $row, $ratesUnread. --}}
@php use App\Services\Monitoring\InWords; @endphp
<li id="k-task-{{ $row['number'] }}" data-k-task="{{ $row['number'] }}">
    <details>
        <summary>
            <i class="k-bead" data-status="{{ $row['status'] }}" aria-hidden="true"></i>
            <span><b>{{ $row['name'] }}</b><small>{{ $row['when'] }}</small></span>
            <span class="k-tasks__at"><small>{{ translate('last_run') }}</small>{{ $row['last_run_age_minutes'] === null ? translate('never') : InWords::ago(seconds: $row['last_run_age_minutes'] * 60) }}</span>
            <span class="k-tasks__at"><small>{{ translate('next_run') }}</small>{{ $row['next_due_in_minutes'] === null ? '—' : ($row['next_due_in_minutes'] < 1 ? translate('right_now') : strtr(translate('in_:time_from_now'), [':time' => InWords::lasting(seconds: $row['next_due_in_minutes'] * 60)])) }}</span>
            <x-k.icon name="chevron-down" :size="16" />
        </summary>
        <div class="k-tasks__more">
            @if ($row['last_error'])<q dir="ltr" lang="en">{{ $row['last_error'] }}</q>@endif
            <dl>
                @if ($row['last_run_at'])<div><dt>{{ translate('last_run') }}</dt><dd>{{ dateForItsReaders(date: $row['last_run_at'], format: 'j M, H:i') }}@if ($row['last_status'] && $row['last_status'] !== $row['status']) <small>{{ match ($row['last_status']) { 'success' => translate('went_well'), 'failed' => translate('failed'), 'running' => translate('running'), 'skipped' => translate('skipped'), default => $row['last_status'] } }}</small>@endif</dd></div>@endif
                @if ($row['last_duration_ms'] !== null)<div><dt>{{ translate('it_took') }}</dt><dd>{{ InWords::took(milliseconds: $row['last_duration_ms']) }}</dd></div>@endif
                @if ($row['next_due_at'])<div><dt>{{ translate('next_run') }}</dt><dd>{{ dateForItsReaders(date: $row['next_due_at'], format: 'j M, H:i') }}</dd></div>@endif
                <div><dt>{{ translate('went_well_in_this_time') }}</dt><dd>@if ($row['success_rate'] !== null){{ InWords::share(percent: $row['success_rate']) }} <small>{{ strtr(translate(':some_of_:all'), [':some' => $row['successes'], ':all' => $row['settled']]) }}</small>@else{{ $ratesUnread ? translate('it_could_not_be_read') : translate('it_did_not_run_in_this_time') }}@endif</dd></div>
            </dl>
            <p dir="ltr" lang="en"><code>{{ $row['task'] }}</code> <code>{{ $row['expression'] }}</code>@if ($row['description']) {{ $row['description'] }}@endif</p>
        </div>
    </details>
</li>
