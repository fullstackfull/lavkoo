{{--
    What rang in an incident, bell by bell, what keeps it open, and what people wrote on it.

    Expects: $incident
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use Illuminate\Support\Str;

    $signs = $incident['signals'];
    $holding = $incident['holding_open'];
@endphp
@if ($signs['state'] === 'ok')
    <ul class="k-signs">
        @foreach ($signs['rows'] as $sign)
            <li data-rings="{{ $sign['still_firing'] === null ? 'unknown' : ($sign['still_firing'] ? 'yes' : 'no') }}">
                <span class="k-signs__what"><b>{{ Str::ucfirst(AlarmsInWords::watched(metric: $sign['metric'] ?? '')) }}</b>@if ($sign['label'])<small dir="ltr">{{ $sign['label'] }}</small>@endif</span>
                <span class="k-signs__read"><b class="k-num">{{ AlarmsInWords::amount(metric: $sign['metric'] ?? '', value: $sign['value']) ?? translate('no_reading') }}</b>
                    <small>{{ $sign['threshold'] === null ? translate('its_limit_was_not_written_down') : strtr(translate('it_rings_when_it_:beyond'), [':beyond' => AlarmsInWords::beyond(metric: $sign['metric'] ?? '', operator: $sign['operator'] ?? '>', limit: $sign['threshold'])]) }}</small></span>
                @if ($sign['breached_since'])<span class="k-signs__since">{{ strtr(translate('beyond_its_limit_since_:time'), [':time' => dateForItsReaders(date: $sign['breached_since'], format: 'j M, H:i')]) }}</span>@endif
                <span class="k-signs__state">{{ match ($sign['still_firing']) { true => translate('it_rings_still'), false => translate('it_went_quiet'), default => translate('nobody_knows_whether_it_still_rings') } }}</span>
            </li>
        @endforeach
    </ul>
    @if ($signs['truncated'])<p class="k-mr-lead">{{ translate('only_the_last_25_signs_were_kept') }}</p>@endif
@else
    <x-mon.missing :state="$signs['state']" :title="translate('what_rang_is_not_known')" :note="$signs['note']" />
@endif
@if ($incident['is_open'] && $holding['state'] !== 'ok')
    <p class="k-signs__why">{{ $holding['state'] === 'failed' ? translate('what_keeps_it_open_could_not_be_read') : translate('no_bell_keeps_it_open_any_more_so_it_can_be_closed') }}</p>
@elseif ($incident['is_open'])
    <p class="k-signs__why">{{ strtr(translate('it_closes_by_itself_when_these_are_quiet_:names'), [':names' => collect($holding['rows'])->map(fn (array $rule) => AlarmsInWords::watched(metric: $rule['rule']))->implode(translate('list_comma'))]) }}</p>
@endif
@if (!empty($incident['cause_evidence']) || !empty($incident['notes']))
    <div class="k-case__written">
        @if (!empty($incident['cause_evidence']))<p dir="auto"><b>{{ translate('what_speaks_for_it') }}</b> {{ $incident['cause_evidence'] }}</p>@endif
        @foreach (array_filter(explode("\n", (string) $incident['notes'])) as $note)
            @php preg_match('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d) (.*?)\] (.*)$/u', $note, $parts); @endphp
            @if ($parts)<p dir="auto"><small>{{ $parts[2] }}, {{ dateForItsReaders(date: $parts[1], format: 'j M, H:i') }}</small> {{ $parts[3] }}</p>@else<p dir="auto">{{ $note }}</p>@endif
        @endforeach
    </div>
@endif
