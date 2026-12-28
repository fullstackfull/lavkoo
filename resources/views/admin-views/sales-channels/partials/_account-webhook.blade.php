{{-- Trendyol order-package webhook. Registering is a write; listing asks Trendyol only when the button is pressed.
     Expects $account, $webhook (address, statuses), $secretsSet, $writeState, $errors. --}}
@php($loaded = session('loaded_webhooks'))
<x-k.part :title="translate('trendyol_webhook')" :lead="translate('trendyol_webhook_help')">
    <div class="k-bellline">
        <x-k.field :label="translate('webhook_address_to_register')" for="webhook-address">
            <div class="k-bellline__address">
                <input class="form-control" id="webhook-address" type="text" dir="ltr" readonly value="{{ $webhook['address'] }}" onfocus="this.select()">
                <button type="button" class="k-round" data-k-copy="{{ $webhook['address'] }}" data-k-copied="{{ translate('Copied') }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="18" /></button>
            </div>
        </x-k.field>
        <p><x-k.badge :tone="($secretsSet['webhook_api_key'] ?? false) ? 'success' : 'neutral'">{{ ($secretsSet['webhook_api_key'] ?? false) ? translate('secret_is_set') : translate('secret_is_not_set') }}</x-k.badge> {{ translate('webhook_key_help') }}</p>

        <form method="POST" action="{{ route('admin.sales-channels.accounts.webhook', $account) }}">@csrf
            <details class="k-bellline__which">
                <summary>{{ translate('limit_to_these_statuses') }}</summary>
                <div dir="ltr">
                    @foreach ($webhook['statuses'] as $status)
                        <label><input class="form-check-input" type="checkbox" name="statuses[]" value="{{ $status }}"><span>{{ $status }}</span></label>
                    @endforeach
                </div>
                <p>{{ translate('all_statuses_when_none_is_ticked') }}</p>
            </details>
            @if ($writeState->sendsForReal())
                <label class="k-tickline"><input class="form-check-input" type="checkbox" name="confirm_live" value="1"><span>{{ translate('confirm_that_this_is_sent_for_real') }}</span></label>
            @elseif ($writeState->isRehearsal())
                <p>{{ translate('rehearsal_only_nothing_is_sent') }}</p>
            @endif
            @if ($errors->getBag('webhook')->any())<p class="k-field__error" role="alert">{{ $errors->getBag('webhook')->first() }}</p>@endif
            <x-k.step-up id="channel-webhook" action="credential_change" />
            <x-k.button type="submit" icon="bell">{{ translate('register_webhook') }}</x-k.button>
        </form>
        <form method="POST" action="{{ route('admin.sales-channels.accounts.webhook.list', $account) }}">@csrf
            <x-k.button type="submit" icon="list">{{ translate('load_registered_webhooks') }}</x-k.button>
            <p>{{ translate('load_registered_webhooks_help') }}</p>
        </form>

        @if (is_array($loaded))
            <ul class="k-bellline__held">
                @forelse ($loaded as $held)
                    <li>
                        <b class="k-num" title="{{ translate('webhook_id') }}">{{ $held['id'] ?? '—' }}</b>
                        <bdi dir="ltr" title="{{ translate('webhook_address') }}">{{ $held['url'] ?? '—' }}</bdi>
                        <span>{{ translate('status') }}: <bdi>{{ $held['status'] ?? '—' }}</bdi></span>
                        <span>{{ translate('statuses') }}: <bdi>{{ ($held['subscribedStatuses'] ?? '') !== '' ? $held['subscribedStatuses'] : translate('all_statuses') }}</bdi></span>
                    </li>
                @empty
                    <li>{{ translate('no_webhooks_registered') }}</li>
                @endforelse
            </ul>
        @endif
    </div>
</x-k.part>
