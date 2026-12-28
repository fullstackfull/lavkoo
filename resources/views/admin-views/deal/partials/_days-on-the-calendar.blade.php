{{-- One deal on the strip of days every row of the list shares. Pass $deal, $calendar and $state. --}}
@php $place = $calendar->place(deal: $deal); @endphp
<span class="k-days is-{{ $state }}" style="--k-at:{{ $place['at'] }};--k-long:{{ $place['long'] }};--k-today:{{ $calendar->at(moment: now()) }}">
    <span class="k-days__strip" aria-hidden="true">@unless ($place['is_outside'])<i @class(['begins-before' => $place['begins_before'], 'ends-after' => $place['ends_after']])></i>@endunless</span>
    <span class="k-days__said">
        <span>{{ dateForItsReaders($deal['start_date'], 'j M') }} – {{ dateForItsReaders($deal['end_date'], $deal->end_date->isSameYear(now()) && $deal->start_date->isSameYear(now()) ? 'j M' : 'j M Y') }}</span>
        <b>{{ ['running' => translate('running_now'), 'resting' => translate('switched_off'), 'coming' => translate('upcoming'), 'over' => translate('expired')][$state] }}</b>
    </span>
</span>
