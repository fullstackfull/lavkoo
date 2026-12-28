{{--
    "We are confirming your payment."

    Standalone rather than extending a storefront theme layout: this page is reached on the way back from
    an external payment page, sometimes in a different browser from the one that started the checkout, and
    it must render even if a theme is mid-switch or a session has gone. It has no dependency beyond the
    translate() helper.

    It reloads itself a few times and then stops. Reloading forever would hammer MyFatoorah through the
    verification on each load, and a payment that has not resolved in a minute needs the webhook or the
    reconciliation sweep, not a browser.
--}}
{{-- Written before the page opens: the first word translated puts the reader's language in force, which is what the next line names. --}}
@php($title = translate('confirming_your_payment'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    @include('partials.plain-page.look')
    <style>
        .lk-sand { display: block; margin: 0 auto 14px; }
        .amount { margin: 18px 0 4px; padding: 12px 18px; border-radius: 18px; background: var(--fill); color: var(--strong); font-size: 24px; font-weight: 700; }
        .ref { margin-top: 18px; color: var(--soft); font-size: 13px; word-break: break-all; }
    </style>
</head>
<body>
    <div class="lk-card">
        <img class="lk-sand" src="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/hourglass.webp') }}" alt="" height="120">

        <h1>{{ translate('we_are_confirming_your_payment') }}</h1>

        <p role="status">
            {{ translate('your_bank_or_wallet_has_not_finished_telling_us_the_result_yet_this_page_will_update_by_itself') }}.
        </p>
        <p>
            <strong>{{ translate('please_do_not_pay_again') }}.</strong>
            {{ translate('if_the_money_has_left_your_account_your_order_will_be_created_automatically') }}.
        </p>

        <div class="amount">{{ amountWithCode(amount: $amount, currencyCode: $currency) }}</div>

        <a class="lk-button" href="{{ $retryUrl }}">{{ translate('check_again') }}</a>

        <div class="ref">{{ translate('reference') }}: <bdi>{{ $reference }}</bdi></div>
    </div>

    <script>
        'use strict';
        // Five automatic checks, then stop and leave it to the button. Each reload re-verifies with
        // MyFatoorah, so an unbounded loop would be a self-inflicted rate limit.
        (function () {
            var key = 'mf-pending-' + @json($reference);
            var tries = 0;
            try { tries = parseInt(sessionStorage.getItem(key) || '0', 10) || 0; } catch (e) { tries = 0; }

            if (tries < 5) {
                try { sessionStorage.setItem(key, String(tries + 1)); } catch (e) {}
                setTimeout(function () { window.location.replace(@json($retryUrl)); }, 6000);
            }
        })();
    </script>
</body>
</html>
