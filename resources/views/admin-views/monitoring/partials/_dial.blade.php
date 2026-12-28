{{--
    The plan as a clock: what runs at an hour of the day stands on the outer ring, what runs every hour on the inner one at its minute, and what
    runs every few minutes is the pulse and is only counted. A bead that missed its time is open.

    Expects: $placed (rows of the plan, each with `place` of ScheduleInWords and `number`), $waits (how many did not run as planned), $all, $now (Carbon in the zone of the plan).
--}}
@php
    use App\Services\Monitoring\ScheduleInWords;

    // What runs at the same minute of every hour is one bead, as large as it has tasks and with the worst of their states.
    $worst = array_flip(['failed', 'missed', 'late', 'unknown', 'running', 'healthy']);
    $beads = [];
    foreach ([ScheduleInWords::DAY => [1440, 45.5], ScheduleInWords::HOUR => [60, 31]] as $ring => [$whole, $radius]) {
        $minutes = [];
        foreach ($placed as $row) {
            foreach (($row['place'][0] ?? null) === $ring ? $row['place'][1] : [] as $at) {
                $minutes[$at][] = $row;
            }
        }
        ksort($minutes);
        // Beads that would lie on each other step one lane inwards.
        $lanes = [];
        foreach ($minutes as $at => $rows) {
            $angle = $at / $whole * 360;
            $lane = 0;
            while (isset($lanes[$lane]) && $angle - $lanes[$lane] < 5.6) {
                $lane++;
            }
            $lanes[$lane] = $angle;
            $from = deg2rad($angle - 90);
            $beads[] = [
                'x' => 50 + ($radius - $lane * 4.4) * cos($from), 'y' => 50 + ($radius - $lane * 4.4) * sin($from), 'tasks' => count($rows),
                'status' => collect($rows)->sortBy(fn (array $row) => $worst[$row['status']] ?? 3)->first()['status'],
                'numbers' => implode(' ', array_column($rows, 'number')), 'said' => implode(translate('list_comma'), array_column($rows, 'name')),
            ];
        }
    }
    $pulse = collect($placed)->filter(fn (array $row) => ($row['place'][0] ?? null) === ScheduleInWords::PULSE)->count();
    $hand = ($now->hour * 60 + $now->minute) / 1440 * 360;
@endphp
<div class="k-dial" dir="ltr">
    <svg viewBox="0 0 100 100" aria-hidden="true">
        <circle class="k-dial__ring" cx="50" cy="50" r="45.5" /><circle class="k-dial__ring is-hour" cx="50" cy="50" r="31" />
        @for ($hour = 0; $hour < 24; $hour++)<path class="k-dial__tick" d="M50 {{ $hour % 6 ? 1.6 : .4 }}V3" transform="rotate({{ $hour * 15 }} 50 50)" />@endfor
        <path class="k-dial__hand" d="M50 12V2" transform="rotate({{ round($hand, 1) }} 50 50)" />
    </svg>
    @foreach (['0' => 'is-top', '6' => 'is-right', '12' => 'is-bottom', '18' => 'is-left'] as $hour => $side)<span class="k-dial__hour {{ $side }}">{{ sprintf('%02d:00', $hour) }}</span>@endforeach
    @foreach ($beads as $bead)
        <a class="k-bead" data-status="{{ $bead['status'] }}" data-k-bead="{{ $bead['numbers'] }}" href="#k-task-{{ strtok($bead['numbers'], ' ') }}" tabindex="-1" aria-hidden="true" data-k-tip="{{ $bead['said'] }}"
           style="--k-x: {{ round($bead['x'], 2) }}%; --k-y: {{ round($bead['y'], 2) }}%; --k-grown: {{ 1 + min(4, $bead['tasks'] - 1) * .22 }}"></a>
    @endforeach
    <div class="k-dial__centre" dir="auto">
        <b class="k-num">{{ $waits }}</b>
        <span>{{ strtr(translate('of_:all_missed_their_time'), [':all' => $all]) }}</span>
        @if ($pulse)<small>{{ strtr(translate('every_few_minutes_:count'), [':count' => $pulse]) }}</small>@endif
    </div>
</div>
