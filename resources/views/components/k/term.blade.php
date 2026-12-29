@props([
    'from',
    'to',
    'now' => null,      // the moment it is read at
    'format' => null,   // by itself the day and the month, and the year only where it is another one
    'said' => null,     // a word for the state, when the page has a better one than "ends in …"
])
{{-- From a day to a day, and where today stands between them: dotted before it begins, lit while it runs, hatched when it is over. --}}
@php
    use Illuminate\Support\Carbon;

    $now = Carbon::parse($now ?? now());
    $begins = Carbon::parse($from)->startOfDay();
    $finishes = Carbon::parse($to)->endOfDay();
    $state = $now->lt($begins) ? 'coming' : ($now->gt($finishes) ? 'over' : 'running');
    $written = static fn (Carbon $day): string => dateForItsReaders($day, $format ?? ($day->isSameYear($now) ? 'j F' : 'j F Y'));
    $at = $state === 'running' ? round($begins->diffInSeconds($now) / max(1, $begins->diffInSeconds($finishes)) * 100, 1) : 0;
@endphp
<span {{ $attributes->merge(['class' => 'k-term is-' . $state]) }}>
    <span class="k-term__days"><time datetime="{{ $begins->toDateString() }}">{{ $written($begins) }}</time><time datetime="{{ $finishes->toDateString() }}">{{ $written($finishes) }}</time></span>
    <i class="k-term__bar" style="--k-at:{{ $at }}" aria-hidden="true"></i>
    <span class="k-term__said">{{ $said ?? ['coming' => translate('upcoming'), 'running' => translate('days_left') . ': ' . (int) ceil($now->diffInSeconds($finishes) / 86400), 'over' => translate('expired')][$state] }}</span>
</span>
