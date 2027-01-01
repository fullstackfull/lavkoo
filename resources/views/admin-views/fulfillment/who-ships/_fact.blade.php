{{-- One of the three facts of a road: yes, no, or nobody said. Expects $said and, where there is one, $note. --}}
<span @class(['k-fact-of', 'is-yes' => $said === true, 'is-no' => $said === false])><x-k.icon :name="match ($said) { true => 'check-circle', false => 'close-circle', null => 'clock' }" :size="18" /><b>{{ translate(match ($said) { true => 'yes', false => 'no', null => 'nobody_said_yet' }) }}</b></span>
@if (($note ?? '') !== '' && $note !== null)<small>{{ $note }}</small>@endif
