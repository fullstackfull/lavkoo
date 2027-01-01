{{-- A payment that is made outside the shop, for every gateway (App\Services\Payments\Doors\Shown\PageOfAPayment): a code to scan, a number to pay at an outlet, a request in the app of the bank
     or a link, and how each of them ended. It stands alone: the app opens it in a window without a session, and somebody may come back to it days later. --}}
@use('App\Services\Payments\Doors\Shown\PageOfAPayment')
@use('App\Services\Payments\Engine\Data\ShownToPay')
@use('App\Services\Payments\Engine\StartsAPayment')
@php
    $isWaiting = $stands === PageOfAPayment::WAITING;
    $isOpen = in_array($stands, [PageOfAPayment::WAITING, PageOfAPayment::LATE, PageOfAPayment::LOOKED_AT], true);
    $title = match (true) {
        $stands === PageOfAPayment::LATE => translate('the_time_to_pay_is_over_we_are_asking_whether_you_paid'),
        $stands === PageOfAPayment::ENDED => translate($shown->as === ShownToPay::CODE ? 'this_number_is_no_longer_valid' : 'the_time_to_pay_is_over'),
        $stands === PageOfAPayment::REFUSED => translate('the_payment_was_refused'),
        $stands === PageOfAPayment::CANCELLED => translate('the_payment_was_cancelled'),
        $stands === PageOfAPayment::LOOKED_AT => translate('we_are_looking_at_your_payment'),
        $shown->as === ShownToPay::QR => translate($otherForms === [] && $apps === [] ? 'scan_to_pay' : 'pay_from_the_app_of_your_bank'),
        $shown->as === ShownToPay::CODE => translate('pay_with_this_number'),
        $shown->as === ShownToPay::REQUEST_SENT => translate('we_sent_you_a_request_to_pay'),
        default => translate('continue_to_the_payment'),
    };
    $means = match ($stands) {
        PageOfAPayment::LATE => translate('if_you_paid_it_shows_here_by_itself_do_not_pay_again_before_that'),
        PageOfAPayment::ENDED => translate('no_money_was_taken_what_you_chose_is_still_there_and_you_can_pay_again'),
        PageOfAPayment::REFUSED => translate('your_bank_did_not_take_the_money_choose_another_way_or_try_again'),
        PageOfAPayment::CANCELLED => translate('no_money_was_taken_what_you_chose_is_still_there_and_you_can_pay_again'),
        PageOfAPayment::LOOKED_AT => translate('something_has_to_be_checked_by_hand_do_not_pay_again_we_will_write_to_you'),
        default => null,
    };
    $steps = match (true) {
        !$isWaiting => [],
        $shown->as === ShownToPay::QR => ['open_the_app_you_pay_with_on_your_phone', 'scan_this_code_and_look_at_the_amount', 'agree_in_your_app_and_come_back_here'],
        $shown->as === ShownToPay::CODE => ['go_to_an_outlet_or_open_its_app', 'say_this_number_and_pay_the_whole_amount', 'keep_the_receipt_your_order_goes_on_by_itself'],
        $shown->as === ShownToPay::REQUEST_SENT => ['open_the_app_of_your_bank', 'look_at_the_name_and_the_amount_and_agree', 'come_back_here_it_shows_by_itself'],
        default => [],
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }}</title>
    @include('partials.plain-page.look')
    <style>
        .lk-card { display: grid; gap: 16px; }
        .lk-card::before { margin-bottom: 0; }
        .lk-card :is(h1, h2, p) { margin: 0; }
        .scene { display: block; margin: 0 auto; }
        .sum { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: center; gap: 2px 10px; color: var(--soft); font-size: 15px; }
        .sum b { color: var(--strong); font-size: 26px; line-height: 1.4; }
        .qr { justify-self: center; padding: 10px; border-radius: 22px; background: #fff; line-height: 0; }
        .qr :is(svg, img) { width: min(232px, 62vw); height: auto; }
        .code { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 18px; border: 1.5px dashed var(--line); border-radius: 20px; background: var(--fill); }
        .code output { min-width: 0; color: var(--strong); font-size: clamp(22px, 7.4vw, 30px); font-weight: 700; letter-spacing: .04em; overflow-wrap: anywhere; }
        @media (max-width: 430px) { .code { justify-content: center; } .code output, .code button { flex: 1 0 100%; } }
        .code button { flex: none; min-height: 48px; padding: 8px 20px; border: 0; border-radius: 999px; background: var(--press); color: var(--on-press); font: 700 15px/1.4 Montserrat, Tajawal, system-ui, sans-serif; cursor: pointer; }
        .until { color: var(--ink); font-size: 15px; }
        .until b { color: var(--strong); font-variant-numeric: tabular-nums; }
        .steps { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; counter-reset: step; text-align: start; font-size: 15px; }
        .steps li { display: grid; grid-template-columns: 30px minmax(0, 1fr); gap: 12px; align-items: start; counter-increment: step; }
        .steps li::before { content: counter(step); display: grid; place-items: center; width: 30px; height: 30px; border-radius: 50%; background: var(--fill); color: var(--strong); font-weight: 700; font-size: 14px; }
        .other { display: grid; gap: 12px; padding-top: 18px; border-top: 1px dashed var(--line); text-align: start; }
        .other h2 { font-size: 17px; }
        .other label { color: var(--ink); font-size: 15px; font-weight: 700; }
        .other input[type="text"] { width: 100%; min-height: 50px; margin-top: 6px; padding: 10px 16px; border: 1.5px solid var(--line); border-radius: 16px; background: var(--paper); color: var(--ink); font: 400 16px/1.4 Montserrat, Tajawal, system-ui, sans-serif; text-align: start; }
        .other .agree { display: flex; gap: 10px; align-items: flex-start; font-weight: 400; }
        .other .agree input { flex: none; width: 22px; height: 22px; margin: 2px 0 0; accent-color: var(--press); }
        .other button { width: 100%; margin: 0; }
        .wrong { padding: 10px 14px; border-radius: 14px; background: var(--bad-fill); color: var(--bad) !important; font-weight: 700; }
        .stands { display: flex; align-items: center; justify-content: center; gap: 10px; color: var(--soft); font-size: 14px; }
        .stands::before { content: ""; flex: none; width: 10px; height: 10px; border-radius: 50%; background: var(--gold); animation: breathes 1.8s ease-in-out infinite; }
        @keyframes breathes { 50% { opacity: .3; } }
        .do { display: grid; gap: 10px; }
        .do .lk-button { margin: 0; }
        .ref { color: var(--soft); font-size: 13px; overflow-wrap: anywhere; }
        /* On the phone that pays, nobody can scan their own screen: the request comes first there and the code is for whoever has a second device. */
        .beside { display: none; }
        @media (max-width: 760px) and (pointer: coarse) { .has-request .of-the-code { order: 3; padding-top: 18px; border-top: 1px dashed var(--line); } .has-request .other { order: 2; } .has-request .tail { order: 4; } .has-request .beside { display: block; } .has-request .other { padding-top: 0; border: 0; } }
        .apps { display: none; }
        .by-hand { display: grid; gap: 8px; text-align: start; }
        .by-hand p ~ .code output { font-size: clamp(18px, 5.4vw, 24px); }
        .apps .lk-button { margin: 0; }
        @media (pointer: coarse) { .apps { display: grid; gap: 10px; } .apps ~ .beside { display: block; padding-top: 18px; border-top: 1px dashed var(--line); } }
        .of-the-code, .tail { display: grid; gap: 16px; }
        @media (prefers-reduced-motion: reduce) { .stands::before { animation: none; } }
    </style>
</head>
<body>
    <main @class(['lk-card', 'has-request' => in_array(ShownToPay::REQUEST_SENT, $otherForms, true)])>
        @if (!$isWaiting || $shown->as === ShownToPay::REQUEST_SENT)
            <img class="scene" src="{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/' . ($isWaiting ? 'bell' : ($isOpen ? 'hourglass' : 'card')) . '.webp') }}" alt="" height="110">
        @endif
        <h1>{{ $title }}</h1>
        <p class="sum">@if ($programme)<span>{{ $programme }}</span>@endif <b><bdi>{{ amountWithCode(amount: $attempt->route->amount, currencyCode: $attempt->route->currency) }}</bdi></b></p>
        @if ($means)<p role="status">{{ $means }}</p>@endif
        @if (session('error') && $isOpen)<p class="wrong" role="alert">{{ session('error') }}</p>@endif

        @if ($isWaiting)
            <div class="of-the-code">
                @if ($apps)
                    <div class="apps">@foreach ($apps as $address => $app)<a @class(['lk-button', 'lk-button--quiet' => !$loop->first]) href="{{ $address }}" rel="noreferrer">{{ $app }}</a>@endforeach</div>
                @endif
                @if ($qr)
                    <h2 class="beside">{{ translate('have_a_second_device_scan_from_it') }}</h2>
                    <div class="qr" role="img" aria-label="{{ translate('scan_to_pay') }}">{!! $qr !!}</div>
                @elseif ($picture)
                    <h2 class="beside">{{ translate('have_a_second_device_scan_from_it') }}</h2>
                    <div class="qr"><img src="{{ $picture }}" alt="{{ translate('scan_to_pay') }}" width="232" height="232" referrerpolicy="no-referrer"></div>
                @elseif ($sentTo)
                    <p>{{ translate('the_request_was_sent_to') }} <bdi dir="ltr">{{ $sentTo }}</bdi></p>
                @elseif ($link)
                    <a class="lk-button" href="{{ $link }}">{{ translate('open_the_payment') }}</a>
                @endif
                @if ($code)
                    <div class="by-hand">
                        @if ($shown->as !== ShownToPay::CODE)<p>{{ translate('or_write_this_code_in_the_app') }}</p>@endif
                        <div class="code"><output id="number" dir="ltr">{{ $code }}</output><button type="button" data-copies="number" data-said="{{ translate('copied') }}">{{ translate('copy') }}</button></div>
                    </div>
                @endif

                @if ($endsAt)
                    <p class="until">
                        @if ($shown->as === ShownToPay::CODE)
                            {{ translate('pay_before') }} <b><bdi>{{ dateForItsReaders(date: $endsAt, format: 'l j F, g:i a') }}</bdi></b>@if ($market)<br>{{ translate('by_the_time_of') }} {{ $market }}@endif
                        @else
                            {{ translate('the_time_that_is_left') }} <b data-left="{{ max(0, now()->diffInSeconds($endsAt, false)) }}" role="timer"></b>
                        @endif
                    </p>
                @endif

                @if ($steps)
                    <ol class="steps">@foreach ($steps as $step)<li><span>{{ translate($step) }}</span></li>@endforeach</ol>
                @endif
            </div>

            @if (in_array(ShownToPay::REQUEST_SENT, $otherForms, true))
                <form class="other" method="post" action="{{ route('payments.attempt.instead', ['attempt' => $attempt->id]) }}">
                    @csrf
                    <input type="hidden" name="as" value="{{ ShownToPay::REQUEST_SENT }}">
                    <h2>{{ translate('pay_from_this_phone_with_a_request') }}</h2>
                    <div>
                        <label for="address">{{ translate($isToANumber ? 'the_number_of_your_wallet' : 'your_address_at_the_app_you_pay_with') }}</label>
                        <input type="text" id="address" name="address" value="{{ old('address') }}" dir="ltr" inputmode="{{ $isToANumber ? 'tel' : 'email' }}" autocapitalize="none" autocomplete="off" spellcheck="false" @if (!$isToANumber) placeholder="name@instapay" @endif required maxlength="127" aria-describedby="secret">
                    </div>
                    @foreach ($errors->all() as $error)<p class="wrong" role="alert">{{ $error }}</p>@endforeach
                    <label class="agree"><input type="checkbox" name="agreed" value="1" required><span>{{ translate('i_agree_that_you_send_a_request_for_this_amount_to_this_address') }}</span></label>
                    <button type="submit" class="lk-button">{{ translate('send_me_the_request') }}</button>
                    <p class="ref" id="secret">{{ translate('agree_to_it_in_your_app_alone_we_never_ask_for_your_pin_or_a_code_you_were_sent') }}</p>
                </form>
            @elseif (in_array(ShownToPay::QR, $otherForms, true))
                <form class="other" method="post" action="{{ route('payments.attempt.instead', ['attempt' => $attempt->id]) }}">
                    @csrf
                    <input type="hidden" name="as" value="{{ ShownToPay::QR }}">
                    <h2>{{ translate('did_the_request_not_arrive') }}</h2>
                    <button type="submit" class="lk-button lk-button--quiet">{{ translate('cancel_it_and_show_me_a_code_to_scan') }}</button>
                </form>
            @endif
        @endif

        <div class="tail">
            @if ($isOpen)
                <p class="stands" role="status">{{ translate($shown->as === ShownToPay::CODE && $isWaiting ? 'not_paid_yet_you_can_close_this_page_and_come_back_to_the_same_number' : 'we_are_waiting_for_the_answer_of_your_bank_you_can_close_this_page') }}</p>
                <div class="do"><a class="lk-button lk-button--quiet" href="{{ PageOfAPayment::addressOf($attempt) }}">{{ translate('i_paid_check_it_now') }}</a></div>
            @else
                <div class="do"><a class="lk-button" href="{{ $wayOn }}">{{ translate('choose_how_to_pay_again') }}</a></div>
            @endif
            <p class="ref">{{ translate('reference') }}: <bdi>{{ $attempt->id }}</bdi></p>
        </div>
    </main>

    <script>
        'use strict';
        (function () {
            document.querySelectorAll('[data-copies]').forEach(function (button) {
                var words = button.textContent;
                button.addEventListener('click', function () {
                    var number = document.getElementById(button.dataset.copies), said = function () { button.textContent = button.dataset.said; setTimeout(function () { button.textContent = words; }, 2000); };
                    var byHand = function () { var range = document.createRange(); range.selectNodeContents(number); getSelection().removeAllRanges(); getSelection().addRange(range); if (document.execCommand('copy')) said(); };
                    navigator.clipboard ? navigator.clipboard.writeText(number.textContent.trim()).then(said, byHand) : byHand();
                });
            });
            @if ($isOpen)
            var state = @json(route('payments.attempt.state', ['attempt' => $attempt->id])), then = @json(PageOfAPayment::addressOf($attempt)), pauses = [4, 6, 10, 15, 20, 30], next, lastAsked = 0;
            var look = function (isAsked) {
                clearTimeout(next);
                // A page nobody looks at asks nothing; it asks the moment it is looked at again.
                if (document.hidden) return;
                if (isAsked) { if (Date.now() - lastAsked < 5000) isAsked = false; else lastAsked = Date.now(); }
                fetch(state + (isAsked ? '?ask=1' : ''), { headers: { Accept: 'application/json' }, cache: 'no-store' })
                    .then(function (answer) { return answer.ok ? answer.json() : { state: 'waiting' }; })
                    .then(function (told) { told.state === 'waiting' ? wait() : location.replace(then); }, wait);
            };
            var wait = function () { next = setTimeout(look, (pauses.length > 1 ? pauses.shift() : pauses[0]) * 1000); };
            document.addEventListener('visibilitychange', function () { if (!document.hidden) look(true); });
            wait();

            var left = document.querySelector('[data-left]');
            if (left) {
                var end = performance.now() + left.dataset.left * 1000, two = function (figure) { return String(figure).padStart(2, '0'); };
                (function tick() {
                    var seconds = Math.max(0, Math.round((end - performance.now()) / 1000)), hours = Math.floor(seconds / 3600);
                    left.textContent = (hours ? hours + ':' : '') + two(Math.floor(seconds / 60) % 60) + ':' + two(seconds % 60);
                    seconds ? setTimeout(tick, 1000) : location.replace(then);
                })();
            }
            @endif
        })();
    </script>
</body>
</html>
