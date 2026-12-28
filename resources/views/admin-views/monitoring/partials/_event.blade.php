{{-- One event of the diary: its hour, its sign and its sentence. $entry of TimelinePanel; $again: the same event that followed at once, told when it is opened; $isLater: it stands behind "show the others". --}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\EventsInWords;

    $said = EventsInWords::said(title: $entry['title']);
    $hasMore = $entry['description'] || $entry['context'] || ($entry['key'] && !str_contains($entry['title'], $entry['key']));
    $toIncident ??= fn (int $id): string => route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]) . '#k-case-' . $id;
@endphp
<li id="k-event-{{ $entry['id'] }}" data-k-line data-loud="{{ $entry['severity'] }}" @if ($isLater ?? false) data-k-later hidden @endif>
    <time class="k-num">{{ $entry['time'] ? mb_substr($entry['time'], 0, 5) : '' }}</time>
    <i aria-hidden="true"><x-k.icon :name="EventsInWords::icon(kind: $entry['type'])" :size="16" /></i>
    <div>
        <b><bdi>{{ $said }}</bdi></b>
        @if ($entry['related_table'] === 'monitoring_incidents' && $entry['related_id'])<a href="{{ $toIncident((int) $entry['related_id']) }}">{{ strtr(translate('incident_:number'), [':number' => $entry['related_id']]) }}</a>@endif
        @if ($hasMore)
            <details class="k-mr-says">
                <summary>{{ translate('more_about_it') }}</summary>
                <div>
                    @if ($entry['description'])<p dir="auto">{{ AlarmsInWords::about(description: $entry['description']) }}</p>@endif
                    @if (!empty($entry['context']))
                        <dl dir="ltr">@foreach ($entry['context'] as $pair)<dt>{{ $pair['key'] }}</dt><dd>{{ $pair['value'] === null ? '—' : (is_bool($pair['value']) ? ($pair['value'] ? 'yes' : 'no') : $pair['value']) }}</dd>@endforeach</dl>
                        @if ($entry['context_truncated'])<p>{{ translate('more_was_kept_than_stands_here') }}</p>@endif
                    @endif
                    @if ($entry['key'] || $entry['related_table'])<small dir="ltr">{{ $entry['key'] }} @if ($entry['related_table']){{ $entry['related_table'] }} {{ $entry['related_id'] }}@endif</small>@endif
                </div>
            </details>
        @endif
        @if (!empty($again) && count($again) > 0)
            <details class="k-days__again">
                <summary>{{ strtr(translate('and_the_same_again_:count'), [':count' => count($again)]) }}</summary>
                <ol>@foreach ($again as $same)@include('admin-views.monitoring.partials._event', ['entry' => $same, 'again' => [], 'isLater' => false])@endforeach</ol>
            </details>
        @endif
    </div>
</li>
