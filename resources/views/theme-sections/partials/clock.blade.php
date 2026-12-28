{{-- A clock that runs down to a moment (`end`, or `endsOn` as the merchant wrote it), each figure with the name of its unit. What it starts with is written by the server, so nothing
     jumps when the script takes it over. --}}
@php
    $end = $end ?? \Illuminate\Support\Carbon::parse($endsOn)->getTimestamp();
    $left = max(0, $end - now()->getTimestamp());
    $units = array_filter([
        'days' => [intdiv($left, 86400), translate('days')],
        'hours' => [intdiv($left, 3600) % 24, translate('hours')],
        'minutes' => [intdiv($left, 60) % 60, translate('minutes')],
        'seconds' => [$left % 60, translate('seconds')],
    ], fn (string $unit): bool => !($unit === 'seconds' && !($withSeconds ?? true)) && !($unit === 'days' && !($withDays ?? true)), ARRAY_FILTER_USE_KEY);
@endphp
<div class="lk-count__clock" role="timer" data-ml-countdown="{{ $end }}">
    @foreach ($units as $unit => [$figure, $name])
        <span><b data-unit="{{ $unit }}">{{ str_pad((string) $figure, 2, '0', STR_PAD_LEFT) }}</b><small>{{ $name }}</small></span>
    @endforeach
</div>
