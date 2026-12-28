{{-- One question to a carrier and its answer, told in a line; what was sent and what came back stands behind it. Expects $log; $whole adds the carrier and the parcel. --}}
<x-k.moment :name="\App\Services\Fulfillment\WordsOfACall::of(operation: $log->operation)" :when="($day ?? true) ? dateForItsReaders($log->created_at, 'j M, h:i A') : dateForItsReaders($log->created_at, 'h:i A')" :state="$log->success ? null : 'bad'" :icon="$log->success ? 'check' : 'alert'">
    <p class="k-diary__line">
        @if ($whole ?? false)<b><bdi>{{ config("fulfillment.providers.{$log->provider}.label", $log->provider) }}</bdi></b>@endif
        <span>{{ $log->success ? translate('it_answered') : translate($log->response_status === null ? 'no_answer_came' : 'it_refused') }}@if ($log->duration_ms !== null) · <span class="k-num">{{ round($log->duration_ms / 1000, 2) }}</span> {{ translate('seconds_short') }}@endif</span>
        @if (($whole ?? false) && $log->provider_fulfillment_id)<a href="{{ route('admin.fulfillment-providers.fulfillments.show', $log->provider_fulfillment_id) }}">{{ translate('its_parcel') }}</a>@endif
    </p>
    @if ($log->error_message)<p class="k-diary__wrong">{{ \Illuminate\Support\Str::limit($log->error_message, 160) }}</p>@endif
    <details>
        <summary>{{ translate('for_the_technician') }}</summary>
        <dl dir="ltr">
            <div><dt>{{ $log->operation }}</dt><dd>{{ $log->method }} {{ $log->url }}</dd></div>
            <div><dt>HTTP</dt><dd>{{ $log->response_status ?? '—' }}@if ($log->error_class) · {{ class_basename($log->error_class) }}@endif</dd></div>
            @if ($log->response_summary)<div><dt>{{ translate('response') }}</dt><dd>{{ \Illuminate\Support\Str::limit($log->response_summary, 400) }}</dd></div>@endif
            <div><dt>ID</dt><dd>{{ $log->correlation_id }}</dd></div>
        </dl>
    </details>
</x-k.moment>
