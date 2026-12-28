{{-- The periods that are asked for most, one press each. Expects $period (ReportPeriod) and $address (Closure: the address of the page between two days). --}}
@use('Carbon\CarbonImmutable')
@php
    $today = CarbonImmutable::today();
    $periods = [
        'this_month' => [$today->startOfMonth(), $today->endOfMonth()],
        'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
        'this_year' => [$today->startOfYear(), $today->endOfYear()],
    ];
    $words = ['this_month' => translate('this_month'), 'last_month' => translate('last_month'), 'this_year' => translate('this_year')];
@endphp
<nav class="k-segments" data-k-segments aria-label="{{ translate('period') }}">
    @foreach ($periods as $name => [$from, $to])
        <a href="{{ $address($from->toDateString(), $to->toDateString()) }}" @if ($period->from->isSameDay($from) && $period->to->isSameDay($to)) aria-current="page" @endif>{{ $words[$name] }}</a>
    @endforeach
</nav>
