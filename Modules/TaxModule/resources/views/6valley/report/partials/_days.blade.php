{{-- The two days of a tax report, each written out for its reader. The report is asked for them in one word, `dates`, which delivery.js writes from the two. --}}
@php
    $from = ($startDate ?? null) ?: now()->subDays(6);
    $to = ($endDate ?? null) ?: now();
@endphp
<div class="k-between" data-k-between>
    @foreach (['from' => $from, 'to' => $to] as $side => $day)
        <label class="k-day k-day--field"><span>{{ translate($side) }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}" aria-label="{{ translate($side === 'from' ? 'Start_Date' : 'End_Date') }}"></label>
    @endforeach
    <input type="hidden" name="dates" value="{{ $from->toDateString() }} - {{ $to->toDateString() }}">
</div>
