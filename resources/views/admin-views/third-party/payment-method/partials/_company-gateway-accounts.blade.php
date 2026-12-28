{{-- Each company's own gateway account: its market, its company, its own webhook address and WHETHER it holds a secret (D2-08, D2-09). Never what
     a secret is. Empty, and so renders nothing at all, while per-company payment accounts are off.

     The environment is a stored value, so it is matched against the two names the registry knows and translated by a fixed key, and anything else is
     printed as it stands. translate() WRITES a key it does not know into resources/lang/<locale>/new-messages.php, and that file is included on every
     single request: a database value handed to it turns a row an operator typed into a permanent edit of a shipped language file. --}}
@if(!empty($gatewayAccounts))
    <div class="k-letters__companies">
        <h3>{{ translate('each_company_account_has_its_own_webhook_url_and_its_own_secret') }}</h3>
        <ul>
            @foreach($gatewayAccounts as $gatewayAccount)
                @php($environmentLabel = match ($gatewayAccount['environment']) {
                    'live' => translate('live'),
                    'test' => translate('test'),
                    default => $gatewayAccount['environment'],
                })
                <li data-gateway-account="{{ $gatewayAccount['id'] }}">
                    <p>
                        <b><bdi>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $gatewayAccount['market']) }}</bdi></b>
                        <span><bdi>{{ $gatewayAccount['company'] ?? translate('not_registered') }}</bdi></span>
                        <span>{{ $environmentLabel }}</span>
                    </p>
                    <p>{{ translate('webhook_secret') }} <x-k.badge :tone="$gatewayAccount['has_webhook_secret'] ? 'success' : 'warning'">{{ $gatewayAccount['has_webhook_secret'] ? translate('saved') : translate('missing') }}</x-k.badge></p>
                    @if($gatewayAccount['replaced'])
                        <p>{{ translate('another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took') }}</p>
                    @endif
                    <div class="k-address">
                        <input type="text" readonly dir="{{ $gatewayAccount['webhook_url'] ? 'ltr' : 'auto' }}" aria-label="{{ translate('webhook') }}" id="mf-webhook-url-{{ $gatewayAccount['id'] }}" value="{{ $gatewayAccount['webhook_url'] ?? translate('no_webhook_address_yet') }}">
                        @if($gatewayAccount['webhook_url'])
                            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-copy="#mf-webhook-url-{{ $gatewayAccount['id'] }}" data-k-copied="{{ translate('copied') }}"><x-k.icon name="copy" :size="15" /><span>{{ translate('copy') }}</span></button>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
@endif
