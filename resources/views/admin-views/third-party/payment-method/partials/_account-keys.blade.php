{{-- One of the two accounts of the provider, the one of the rehearsal or the one of real money. The radio in its head says which of them takes the payments.

     Write-only: a stored secret is never rendered back here, not even masked, because a prefix of an API key is still a clue. An empty field means "leave
     the stored one alone", which is the normal case. --}}
<fieldset class="k-account">
    <legend class="visually-hidden">{{ $name }}</legend>
    <div class="k-account__head">
        <input type="radio" name="mode" id="mode-{{ $mode }}" value="{{ $mode }}" required @checked($config['mode'] === $mode)>
        <label class="k-account__name" for="mode-{{ $mode }}">{{ $name }}</label>
        <span class="k-account__takes">{{ translate('takes_the_payments') }}</span>
        @if ($host)
            <code class="k-account__host" dir="ltr">{{ $host }}</code>
        @else
            <span class="k-account__host">{{ translate('myfatoorah_address_for_real_payments_in_this_country_is_not_entered_yet') }}</span>
        @endif
    </div>
    @foreach ([
        ['api_key', $file['has_api_key'], $mode === 'test' ? translate('test_api_key') : translate('live_api_key')],
        ['webhook_secret', $file['has_webhook_secret'], $mode === 'test' ? translate('test_webhook_secret_key') : translate('live_webhook_secret_key')],
    ] as [$secret, $isHeld, $label])
        <div class="k-account__key">
            <label for="{{ $mode }}_{{ $secret }}">{{ $label }}</label>
            <x-k.badge :tone="$isHeld ? 'success' : 'warning'">{{ $isHeld ? translate('saved') : translate('missing') }}</x-k.badge>
            <input type="password" class="form-control" dir="ltr" id="{{ $mode }}_{{ $secret }}" name="{{ $mode }}_{{ $secret }}" maxlength="512"
                   autocomplete="new-password" placeholder="{{ $isHeld ? translate('unchanged') : '' }}">
        </div>
    @endforeach
    <div class="k-account__test">
        <p>
            <span>{{ translate('last_connection_test') }}</span>
            @if ($file['last_test_at'])
                <b class="{{ $file['last_test_result'] === 'ok' ? 'is-good' : 'is-bad' }}">{{ $file['last_test_result'] === 'ok' ? translate('the_connection_was_tried') : translate('the_last_connection_test_failed') }}</b>
                <time datetime="{{ $file['last_test_at'] }}">{{ dateForItsReaders(\Illuminate\Support\Carbon::parse($file['last_test_at']), 'j F Y, g:i A') }}</time>
                @if ($file['last_test_message'])<small dir="auto">{{ \App\Services\MyFatoorah\SaidByMyFatoorah::of($file['last_test_message']) }}</small>@endif
            @else
                <b>{{ translate('never_tried_yet') }}</b>
            @endif
        </p>
        <button type="submit" form="myfatoorah-test-{{ $mode }}" class="k-btn k-btn--secondary k-btn--sm" title="{{ translate('tries_the_key_that_is_saved') }}" @disabled(!$environmentEnabled || !$host)>
            <x-k.icon name="plug" :size="15" />{{ $mode === 'test' ? translate('test_sandbox_connection') : translate('test_live_connection') }}
        </button>
    </div>
</fieldset>
