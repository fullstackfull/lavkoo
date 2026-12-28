{{-- The way back: the address the provider writes to, and the last letters that came by it. --}}
<section class="k-letters" id="myfatoorah-webhook">
    <div class="k-letters__address">
        <h2 class="k-letters__title">{{ translate('how_do_they_reach_us') }}</h2>
        <label for="mf-webhook-url">{{ translate('register_this_url_in_the_myfatoorah_portal_under_integration_settings_webhook_and_enable_the_secure_key') }}:</label>
        <div class="k-address">
            <input type="text" dir="ltr" value="{{ $webhookUrl }}" readonly id="mf-webhook-url">
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-copy="#mf-webhook-url" data-k-copied="{{ translate('copied') }}"><x-k.icon name="copy" :size="15" /><span>{{ translate('copy') }}</span></button>
        </div>
        <p>
            {{ translate('the_same_url_is_also_sent_with_every_invoice_so_notifications_work_before_it_is_registered') }}.
            {{ translate('deliveries_without_a_valid_signature_are_refused') }}.
        </p>
        @include('admin-views.third-party.payment-method.partials._company-gateway-accounts', ['gatewayAccounts' => $gatewayAccounts])
    </div>

    <div class="k-letters__came">
        <h2 class="k-letters__title">{{ translate('recent_webhook_deliveries') }}</h2>
        @if ($recentEvents->isEmpty())
            <x-k.empty scene="bell" :title="translate('no_webhook_deliveries_yet')" />
        @else
            <ol class="k-letters__all">
                @foreach ($recentEvents as $event)
                    @php
                        [$outcome, $tone] = match ($event->process_result) {
                            'settled' => [translate('payment_applied'), 'good'],
                            'already_settled' => [translate('was_applied_before'), 'good'],
                            'duplicate' => [translate('arrived_twice'), 'good'],
                            'mismatch' => [translate('mismatch'), 'bad'],
                            'settle_failed' => [translate('could_not_be_applied'), 'bad'],
                            'no_attempt' => [translate('no_payment_matches'), 'quiet'],
                            'not_paid' => [translate('was_not_paid'), 'quiet'],
                            'unsupported' => [translate('only_recorded'), 'quiet'],
                            'pending' => [translate('waits_for_the_provider'), 'quiet'],
                            default => [$event->process_result ?? '—', 'quiet'],
                        };
                    @endphp
                    <li class="is-{{ $tone }}">
                        <time datetime="{{ $event->received_at }}" title="{{ translate('received') }}">{{ dateForItsReaders($event->received_at, 'j F, g:i A') }}</time>
                        <div>
                            <b>{{ $outcome }}</b>
                            <span dir="ltr" title="{{ translate('event') }}">{{ $event->event_name ?? $event->event_code }}</span>
                            @if ($event->process_note)<p dir="auto">{{ Str::limit(\App\Services\MyFatoorah\SaidByMyFatoorah::of($event->process_note), 90) }}</p>@endif
                            <div class="k-letters__facts">
                                @if ($event->invoice_id)<span>{{ translate('invoice') }}: <b dir="ltr">{{ $event->invoice_id }}</b></span>@endif
                                @if ($event->invoice_status)<span>{{ translate('invoice_status') }}: <b dir="ltr">{{ $event->invoice_status }}</b></span>@endif
                                @if ($event->transaction_status)<span>{{ translate('transaction_status') }}: <b dir="ltr">{{ $event->transaction_status }}</b></span>@endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>
