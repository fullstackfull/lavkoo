{{-- The days written over the strip. Pass $calendar. --}}
<span class="k-days-head" style="--k-today:{{ $calendar->at(moment: now()) }}">
    <span class="visually-hidden">{{ translate('duration') }}</span>
    @foreach ($calendar->days() as $written)<time style="--k-at:{{ $written['at'] }}" datetime="{{ $written['day']->toDateString() }}" @class(['is-by-today' => abs($written['at'] - $calendar->at(moment: now())) < 11])>{{ dateForItsReaders($written['day'], 'j M') }}</time>@endforeach
    <b>{{ translate('today') }}</b>
</span>
