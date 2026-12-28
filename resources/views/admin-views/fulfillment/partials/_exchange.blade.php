{{-- One question to a carrier and what came back, as two people speak: ours at the one side, its answer at the other. Expects $log. --}}
@php
    $carrier = config("fulfillment.providers.{$log->provider}.label", $log->provider);
    $isSilent = ! $log->success && $log->response_status === null;
@endphp
<li @class(['k-talk__pair', 'is-refused' => ! $log->success, 'is-silent' => $isSilent])>
    <div class="k-talk__ours">
        <p>{{ \App\Services\Fulfillment\WordsOfACall::of(operation: $log->operation) }}</p>
        <small><time class="k-num">{{ $log->created_at ? dateForItsReaders($log->created_at, 'h:i A') : '—' }}</time>@if ($log->provider_fulfillment_id)<a href="{{ route('admin.fulfillment-providers.fulfillments.show', $log->provider_fulfillment_id) }}">{{ translate('its_parcel') }}</a>@endif</small>
    </div>
    <div class="k-talk__theirs">
        <p><x-k.icon :name="$log->success ? 'check' : ($isSilent ? 'hourglass' : 'alert')" :size="17" /><b><bdi>{{ $carrier }}</bdi></b><span>{{ translate($log->success ? 'it_answered' : ($isSilent ? 'no_answer_came' : 'it_refused')) }}</span></p>
        @if ($log->error_message)<p class="k-talk__why"><bdi>{{ \Illuminate\Support\Str::limit($log->error_message, 160) }}</bdi></p>@endif
        <details>
            <summary>@if ($log->duration_ms !== null)<span>{{ translate('it_took') }}: <span class="k-num">{{ round($log->duration_ms / 1000, 2) }}</span> {{ lcfirst(translate('seconds_short')) }}</span>@endif<b>{{ translate('for_the_technician') }}<x-k.icon name="chevron-down" :size="15" /></b></summary>
            @include('admin-views.fulfillment.partials._call-details')
        </details>
    </div>
</li>
