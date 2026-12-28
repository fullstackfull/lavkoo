{{-- The five weeks that come, one mark a day, and which of them the shop is away. $from and $to: Carbon or null; without them and with $away it is away until somebody ends it. In the drawer it follows the days that are typed. --}}
@php
    use Illuminate\Support\Carbon;

    $today = Carbon::today();
    $isAwayOn = static fn (Carbon $day): bool => $away && (!$from || $day->copy()->endOfDay()->gte($from)) && (!$to || $day->lte($to));
@endphp
<ol class="k-days" @if ($follows ?? false) data-k-days-away @endif role="img" aria-label="{{ translate('the_next_five_weeks') }}">
    @for ($place = 0; $place < 35; $place++)
        @php $day = $today->copy()->addDays($place); @endphp
        <li data-day="{{ $day->toDateString() }}" class="{{ $isAwayOn($day) ? 'is-away' : '' }}{{ $place === 0 ? ' is-today' : '' }}">
            @if ($place % 7 === 0)<span>{{ $place === 0 ? translate('Today') : dateForItsReaders($day, 'j M') }}</span>@endif
        </li>
    @endfor
</ol>
