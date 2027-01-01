{{-- What OTO told us and what we asked it. Expects $notifications, $calls. --}}
<h2 class="k-title">{{ translate('oto_messages') }}</h2>
@if ($notifications->isEmpty())
    <p class="k-rounds__quiet">{{ translate('oto_no_messages_yet') }}</p>
@else
    <div class="k-table-wrap"><table class="k-table k-table--folds">
        <thead><tr><th>{{ translate('oto_message_kind') }}</th><th>{{ translate('order') }}</th><th>{{ translate('status') }}</th><th>{{ translate('occurred') }}</th><th>{{ translate('oto_what_came_of_it') }}</th></tr></thead>
        <tbody>@foreach ($notifications as $message)
            <tr><td class="k-cell--grows"><bdi dir="ltr">{{ $message->kind }}</bdi></td><td><bdi class="k-num">{{ $message->order_reference }}</bdi></td><td><bdi dir="ltr">{{ $message->status_word ?? '—' }}</bdi></td>
                <td>{{ dateForItsReaders($message->happened_at, 'j M, h:i A') }}</td><td><x-k.badge :tone="$message->handled_at ? 'neutral' : 'warning'">{{ translate('oto_outcome_' . $message->outcome) }}</x-k.badge></td></tr>
        @endforeach</tbody></table></div>
@endif
<h2 class="k-title">{{ translate('what_was_said_between_us') }}</h2>
@if ($calls->isEmpty())
    <p class="k-rounds__quiet">{{ translate('nothing_has_run_yet') }}</p>
@else
    <div class="k-table-wrap"><table class="k-table k-table--folds">
        <thead><tr><th>{{ translate('oto_question') }}</th><th class="k-table__num">{{ translate('status') }}</th><th>{{ translate('occurred') }}</th><th>{{ translate('message') }}</th></tr></thead>
        <tbody>@foreach ($calls as $call)
            <tr><td class="k-cell--grows">{{ translate('oto_can_' . $call->operation) }}</td><td class="k-table__num"><x-k.badge :tone="$call->success ? 'success' : 'danger'">{{ $call->http_status ?? translate($call->success ? 'yes' : 'no') }}</x-k.badge></td><td>{{ dateForItsReaders($call->created_at, 'j M, h:i A') }}</td><td><bdi>{{ \Illuminate\Support\Str::limit((string) $call->error_message, 120) }}</bdi></td></tr>
        @endforeach</tbody></table></div>
@endif
