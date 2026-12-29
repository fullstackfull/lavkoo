{{-- One number in, everything that was written down about that request out. A number either matches or not: nothing near it is shown instead. --}}
@php($lookup = $data['lookup'] ?? ['state' => 'waiting', 'note' => null, 'errors' => [], 'trace' => null, 'spans' => []])
<form method="get" class="k-pane k-number">
    <label for="request-id">{{ translate('number_of_the_request') }}</label>
    <div>
        <input type="search" id="request-id" name="request_id" class="form-control" maxlength="40" dir="ltr" value="{{ $lookup['id'] ?? '' }}" placeholder="a1b2c3d4e5f60718" autocomplete="off">
        <button class="k-btn k-btn--primary">{{ translate('find_it') }}</button>
    </div>
    <p>{{ match ($lookup['state']) {
        'invalid' => translate('such_a_number_has_only_the_figures_0_to_9_and_the_letters_a_to_f'),
        'failed' => translate('the_records_could_not_be_read'),
        'not_found' => translate('nothing_is_written_down_under_this_number_a_request_that_did_not_fail_leaves_no_trace_and_old_ones_are_cleared_away'),
        default => translate('it_stands_in_the_answer_as_x_request_id'),
    } }}</p>
    @if ($lookup['state'] === 'failed')<small dir="ltr">{{ $lookup['note'] }}</small>@endif
</form>

@if (($lookup['state'] ?? '') === 'ok')
    @if ($lookup['trace'])
        @php($trace = $lookup['trace'])
        <section class="k-pane k-page">
            <p class="k-signature" dir="ltr">@include('admin-views.telemetry.developer._verb', ['method' => $trace['method']]) @include('admin-views.telemetry.developer._address', ['path' => $trace['route'] ?: '—']) <b class="k-num">{{ $trace['status'] }}</b></p>
            <x-k.figures :rows="[
                ['label' => translate('altogether'), 'value' => ($trace['duration_ms'] ?? '—') . ' ms'],
                ['label' => translate('in_the_database') . ' (' . ($trace['db_queries'] ?? 0) . ')', 'value' => ($trace['db_ms'] ?? '—') . ' ms'],
                ['label' => translate('waiting_for_others'), 'value' => ($trace['external_ms'] ?? '—') . ' ms'],
                ['label' => translate('began'), 'value' => dateForItsReaders(date: $trace['started_at'], format: 'j F, g:i a')],
            ]" />
            <p class="k-note">{{ translate('kept_because') }}: {{ translate($trace['captured_because']) }}@if ($trace['release'])، {{ translate('release') }} <bdi>{{ $trace['release'] }}</bdi>@endif</p>
            @if (!empty($lookup['spans']))
                @php($whole = max(1, (float) $trace['duration_ms'], ...array_map(fn (array $span): float => (float) $span['start_offset_ms'] + (float) $span['duration_ms'], $lookup['spans'])))
                <h2>{{ translate('where_the_time_went') }}</h2>
                <ol class="k-falls" dir="ltr">
                    @foreach ($lookup['spans'] as $span)
                        <li style="--k-from: {{ round((float) $span['start_offset_ms'] / $whole, 4) }}; --k-long: {{ round((float) $span['duration_ms'] / $whole, 4) }}"><span title="{{ $span['name'] }}">{{ $span['name'] }}</span><code>{{ $span['kind'] }}</code><i aria-hidden="true"></i><b class="k-num">{{ $span['duration_ms'] }} ms</b></li>
                    @endforeach
                </ol>
            @endif
        </section>
    @else
        <p class="k-manual__lead">{{ translate('its_course_was_not_kept_only_what_failed_in_it') }}</p>
    @endif
    @foreach ($lookup['errors'] ?? [] as $error)
        <section class="k-pane k-page">
            <h2>{{ translate('what_failed') }}</h2>
            <p class="k-signature" dir="ltr">@include('admin-views.telemetry.developer._verb', ['method' => $error['method']]) @include('admin-views.telemetry.developer._address', ['path' => $error['route'] ?: '—']) <b class="k-num is-bad">{{ $error['status'] ?? '—' }}</b></p>
            <p class="k-apart"><span>{{ dateForItsReaders(date: $error['created_at'], format: 'j F Y, g:i a') }}</span> <a href="{{ route('admin.monitoring.section', ['section' => 'errors', 'group' => $error['group_id']]) }}">{{ translate('all_errors_of_this_kind') }}</a></p>
            @if ($error['context'] !== '')
                <details class="k-unfold"><summary>{{ translate('what_was_requested') }}</summary>@include('admin-views.telemetry.developer._code', ['code' => $error['context'], 'language' => 'json'])</details>
            @endif
            @if ($error['stack_trace'] !== '')
                <details class="k-unfold"><summary>{{ translate('where_in_the_code') }}</summary>@include('admin-views.telemetry.developer._code', ['code' => $error['stack_trace'], 'language' => 'http'])</details>
            @endif
            <p class="k-note">{{ translate('keys_and_secrets_are_taken_out_before_anything_is_shown') }}</p>
        </section>
    @endforeach
@endif
