{{-- One question to a carrier and its answer, told in a line on the page of this carrier or parcel; what was sent and what came back stands behind it. Expects $log. --}}
<x-k.moment :name="\App\Services\Fulfillment\WordsOfACall::of(operation: $log->operation)" :when="dateForItsReaders($log->created_at, 'j M, h:i A')" :state="$log->success ? null : 'bad'" :icon="$log->success ? 'check' : 'alert'">
    <p class="k-diary__line">
        <span>{{ $log->success ? translate('it_answered') : translate($log->response_status === null ? 'no_answer_came' : 'it_refused') }}</span>@if ($log->duration_ms !== null)<span><span class="k-num">{{ round($log->duration_ms / 1000, 2) }}</span> {{ lcfirst(translate('seconds_short')) }}</span>@endif
    </p>
    @if ($log->error_message)<p class="k-diary__wrong">{{ \Illuminate\Support\Str::limit($log->error_message, 160) }}</p>@endif
    <details>
        <summary>{{ translate('for_the_technician') }}</summary>
        @include('admin-views.fulfillment.partials._call-details')
    </details>
</x-k.moment>
