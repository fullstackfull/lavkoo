{{-- The list by where the days of its deals stand. Pass $listRoute and $howMany. --}}
@php
    use App\Services\Deals\DealsByTheirDays;

    $asked = requestString('days');
    $kept = array_filter(['searchValue' => requestString('searchValue')]);
    $names = [
        DealsByTheirDays::RUNNING => translate('running_now'),
        DealsByTheirDays::COMING => translate('upcoming'),
        DealsByTheirDays::RESTING => translate('switched_off'),
        DealsByTheirDays::OVER => translate('expired'),
    ];
@endphp
<a class="k-quick" href="{{ route($listRoute, $kept) }}" @if (!array_key_exists($asked, $names)) aria-current="true" @endif>{{ translate('all') }}</a>
@foreach ($names as $days => $name)
    @if ($howMany[$days] || $asked === $days)
        <a class="k-quick" href="{{ route($listRoute, ['days' => $days, ...$kept]) }}" @if ($asked === $days) aria-current="true" @endif>{{ $name }}: <span class="k-num">{{ $howMany[$days] }}</span></a>
    @endif
@endforeach
