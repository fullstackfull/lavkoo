@use('Illuminate\Support\Carbon')
<div class="lk-count__clock" role="timer" data-ml-countdown="{{ Carbon::parse($endsOn)->getTimestamp() }}">
    @foreach (['days' => translate('days'), 'hours' => translate('hours'), 'minutes' => translate('minutes'), 'seconds' => translate('seconds')] as $unit => $unitName)
        @continue($unit === 'seconds' && !$withSeconds)
        <span><b data-unit="{{ $unit }}">00</b><small>{{ $unitName }}</small></span>
    @endforeach
</div>
