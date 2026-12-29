{{-- Whether the rest of the page can be believed is said before it, with the place where the cause can be seen. --}}
@php($isBroken = in_array($health['state'], ['rollup_never_ran', 'not_installed', 'disabled', 'no_events'], true))
<div @class(['k-word', 'k-visits__health', 'k-word--danger' => $isBroken, 'k-word--warning' => !$isBroken]) role="status">
    <x-k.icon name="alert" :size="18" />
    <div>
        <p><strong>{{ translate('analytics_is_not_collecting_normally') }}</strong></p>
        <p>{{ translate($health['message_key'] ?? 'analytics_is_not_collecting_normally') }}</p>
        @if ($health['state'] === 'rollup_stale')<p>{{ strtr(translate('the_last_counting_was_:time_ago'), [':time' => $health['detail']]) }}</p>@elseif (!empty($health['detail']))<p><code dir="ltr">{{ $health['detail'] }}</code></p>@endif
        <p>
            @if ($health['state'] === 'rollup_never_ran')
                <a href="{{ route('admin.monitoring.section', ['section' => 'scheduler']) }}">{{ translate('check_whether_the_scheduler_is_running') }}</a>
            @else
                <a href="{{ route('admin.monitoring.section', ['section' => 'overview']) }}">{{ translate('check_the_state_of_the_server') }}</a>
            @endif
        </p>
    </div>
</div>
