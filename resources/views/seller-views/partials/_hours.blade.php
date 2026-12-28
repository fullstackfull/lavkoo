{{-- The things of one kind on a line of time: what is past its hour lies before "now", what is near it lies after. A hollow bead has no promised hour and lies on the day it was first seen. --}}
@php
    $places = collect($issues)->map(function (array $issue): array {
        $at = $issue['due_at'] ?? $issue['first_detected_at'] ?? null;
        $hours = $at === null ? 0 : (now()->getTimestamp() - \Illuminate\Support\Carbon::parse($at)->getTimestamp()) / 3600;
        $place = $hours >= 0 ? 80 * (1 - min(1, log(1 + $hours) / log(1 + 24 * 90))) : 80 + 20 * min(1, log(1 - $hours) / log(73));

        return ['place' => (int) round(min(98, $place) / 7) * 7, 'isPromised' => ($issue['due_at'] ?? null) !== null];
    })->groupBy(fn (array $bead): string => $bead['place'] . '-' . (int) $bead['isPromised']);
@endphp
<span class="k-hours" aria-hidden="true">
    @foreach ($places as $beads)
        <i class="{{ $beads[0]['isPromised'] ? '' : 'is-open' }} {{ $beads[0]['place'] > 80 ? 'is-ahead' : '' }}" style="--k-at: {{ $beads[0]['place'] }}%; --k-many: {{ min(4, floor(log($beads->count(), 2))) }}">{{ $beads->count() > 1 ? $beads->count() : '' }}</i>
    @endforeach
</span>
