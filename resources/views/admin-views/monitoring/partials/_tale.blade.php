{{--
    An incident as a tale with its hours: it began, it was noticed, somebody took it, what was behind it, and it was over. What has not happened
    yet stays an empty station, and says so.

    Expects: $incident
--}}
@php
    use App\Services\Monitoring\InWords;

    $after = fn (?int $seconds): ?string => $seconds === null ? null : strtr(translate('after_:time'), [':time' => InWords::lasting(seconds: $seconds)]);
    $stations = [
        ['name' => translate('it_began'), 'when' => $incident['started_at'], 'said' => null, 'empty' => translate('nobody_knows_when')],
        ['name' => translate('it_was_noticed'), 'when' => $incident['detected_at'], 'said' => $after($incident['detect_seconds']), 'empty' => translate('nobody_knows_when')],
        ['name' => translate('somebody_took_it'), 'when' => $incident['acknowledged_at'], 'said' => null, 'empty' => translate($incident['is_open'] ? 'nobody_has_taken_it_yet' : 'nobody_took_it')],
        ['name' => translate('what_was_behind_it'), 'when' => null, 'said' => $incident['probable_cause'], 'empty' => translate('nobody_has_written_it_down')],
        ['name' => translate('it_was_over'), 'when' => $incident['resolved_at'], 'said' => $after($incident['resolve_seconds']), 'empty' => $incident['is_open'] ? translate('it_still_goes_on') : translate('nobody_knows_when')],
    ];
@endphp
<ol class="k-tale">
    @foreach ($stations as $station)
        @php $isReached = filled($station['when']) || filled($station['said']); @endphp
        <li @unless ($isReached) data-empty @endunless>
            <i aria-hidden="true"></i>
            <b>{{ $station['name'] }}</b>
            @if ($station['when'])<time>{{ dateForItsReaders(date: $station['when'], format: 'j M, H:i') }}</time>@endif
            @if ($station['said'])<span dir="auto">{{ $station['said'] }}</span>@endif
            @unless ($isReached)<span>{{ $station['empty'] }}</span>@endunless
        </li>
    @endforeach
</ol>
