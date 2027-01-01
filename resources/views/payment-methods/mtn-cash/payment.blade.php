{{-- Paid from an MTN Cash wallet: its number, then the code that was sent to it. The script underneath speaks to our server, which speaks to MTN. --}}
{{-- Written before the page opens: the first word translated puts the reader's language in force, which is what the next line names. --}}
@php($title = translate('pay_with_mtn_cash'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'rtl' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>

    @include('partials.plain-page.look')
    <style>
        .hidden { display: none !important; }
        .amount-box { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin: 20px 0; padding: 14px 18px; border-radius: 18px; background: var(--fill); }
        .amount-label, .help { color: var(--soft); font-size: 14px; }
        .amount { color: var(--strong); font-size: clamp(19px, 5.4vw, 24px); font-weight: 700; white-space: nowrap; }
        .form-group { margin-bottom: 14px; text-align: start; }
        .label { display: block; margin-bottom: 8px; color: var(--strong); font-size: 15px; font-weight: 700; }
        input { width: 100%; height: 54px; padding: 0 16px; border: 1.5px solid var(--line); border-radius: 16px; background: var(--paper); color: var(--ink); font: 400 18px Montserrat, Tajawal, sans-serif; direction: ltr; text-align: left; }
        input::placeholder { color: var(--soft); opacity: 1; }
        #otp { font-size: 24px; letter-spacing: .4em; text-align: center; }
        .help { margin-top: 8px; }
        .lk-card button { width: 100%; margin-top: 10px; }
        .message { display: none; margin-top: 16px; padding: 13px 16px; border-radius: 16px; font-size: 15px; text-align: start; }
        .message.is-shown { display: block; }
        .message.error { background: var(--bad-fill); color: var(--bad); }
        .message.success { background: var(--good-fill); color: var(--good); }
        .message.info { background: var(--warn-fill); color: var(--warn); }
        .loading { opacity: .6; pointer-events: none; }
        .security-note { margin-top: 22px; padding-top: 16px; border-top: 1px solid var(--line); color: var(--soft); font-size: 14px; }
        .phone-display { margin-bottom: 14px; padding: 12px; border-radius: 16px; background: var(--fill); color: var(--strong); font-size: 18px; font-weight: 700; direction: ltr; }
    </style>
</head>

<body>
    <main class="lk-card">
        <h1>{{ $title }}</h1>
        @if(empty($fatalError))
            <p>{{ translate('write_the_mtn_number_your_wallet_belongs_to') }}</p>
        @endif

        <div class="amount-box">
            <span class="amount-label">{{ translate('amount') }}</span>
            <bdi class="amount">{{ amountWithCode(amount: $payment->payment_amount, currencyCode: $payment->currency_code) }}</bdi>
        </div>

        @if(!empty($fatalError))
            <div class="message error is-shown" role="alert">{{ $fatalError }}</div>
            @include('payment.layouts._back')
        @endif

        <div id="phone-section" class="{{ !empty($fatalError) ? 'hidden' : '' }}">
            <div class="form-group">
                <label class="label" for="phone">{{ translate('phone_number') }}</label>
                <input type="tel" id="phone" name="phone" placeholder="09XXXXXXXX" autocomplete="tel" maxlength="15" aria-describedby="phone-help">
                <div class="help" id="phone-help">{{ translate('you_can_write_it_in_both_ways') }}</div>
            </div>
            <button type="button" class="lk-button" id="send-code-btn">{{ translate('send_the_code') }}</button>
        </div>

        <div id="otp-section" class="hidden">
            <div class="form-group">
                <label class="label" for="otp">{{ translate('the_code_we_sent_to_this_number') }}</label>
                <div id="phone-display" class="phone-display"></div>
                <input type="text" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">
            </div>
            <button type="button" class="lk-button" id="confirm-btn">{{ translate('confirm_the_payment') }}</button>
            <button type="button" class="lk-button lk-button--quiet" id="change-phone-btn">{{ translate('use_another_number') }}</button>
        </div>

        <div id="message" class="message" role="status"></div>

        @if(empty($fatalError))
            <div class="security-note">{{ translate('leave_this_page_open_the_payment_counts_when_mtn_confirms_it') }}</div>
        @endif
    </main>


<script>

    const words = {
        the_answer_of_the_server_could_not_be_read: @json(translate('the_answer_of_the_server_could_not_be_read')),
        write_the_phone_number_of_your_wallet: @json(translate('write_the_phone_number_of_your_wallet')),
        this_phone_number_is_too_short: @json(translate('this_phone_number_is_too_short')),
        the_payment_is_done: @json(translate('the_payment_is_done')),
        the_code_could_not_be_sent: @json(translate('the_code_could_not_be_sent')),
        the_code_is_on_its_way_to_your_phone: @json(translate('the_code_is_on_its_way_to_your_phone')),
        the_payment_service_cannot_be_reached_try_again: @json(translate('the_payment_service_cannot_be_reached_try_again')),
        write_the_code_you_received: @json(translate('write_the_code_you_received')),
        the_code_has_6_figures: @json(translate('the_code_has_6_figures')),
        the_payment_is_still_being_worked_on: @json(translate('the_payment_is_still_being_worked_on')),
        the_payment_could_not_be_finished: @json(translate('the_payment_could_not_be_finished')),
        the_payment_is_done_we_take_you_back: @json(translate('the_payment_is_done_we_take_you_back')),
        the_payment_is_done_look_for_your_order_in_the_shop: @json(translate('the_payment_is_done_look_for_your_order_in_the_shop')),
        the_payment_could_not_be_confirmed_it_does_not_count_as_paid: @json(translate('the_payment_could_not_be_confirmed_it_does_not_count_as_paid')),
    };

    const paymentId = @json($payment->id);

    const initiateUrl = @json($sendAddress ?? route('mtn-cash.initiate'));
    const confirmUrl = @json($confirmAddress ?? route('mtn-cash.confirm'));
    const csrfToken = @json(csrf_token());

    const phoneInput = document.getElementById('phone');
    const otpInput = document.getElementById('otp');

    const sendCodeButton =
        document.getElementById('send-code-btn');

    const confirmButton =
        document.getElementById('confirm-btn');

    const changePhoneButton =
        document.getElementById('change-phone-btn');

    const phoneSection =
        document.getElementById('phone-section');

    const otpSection =
        document.getElementById('otp-section');

    const phoneDisplay =
        document.getElementById('phone-display');

    const messageBox =
        document.getElementById('message');


    function showMessage(message, type = 'error') {

        messageBox.className =
            'message ' + type;

        messageBox.innerText = message;

        messageBox.style.display = 'block';
    }


    function clearMessage() {

        messageBox.style.display = 'none';

        messageBox.innerText = '';
    }


    function setLoading(button, loading) {

        if (loading) {

            button.classList.add('loading');
            button.disabled = true;

        } else {

            button.classList.remove('loading');
            button.disabled = false;
        }
    }


    function normalizeVisiblePhone(phone) {

        return phone
            .replace(/\s+/g, '')
            .replace(/[^0-9+]/g, '');
    }


    async function parseJsonResponse(response) {

        try {

            return await response.json();

        } catch (error) {

            return {
                status: false,
                message: words.the_answer_of_the_server_could_not_be_read
            };
        }
    }


    sendCodeButton?.addEventListener(
        'click',
        async function () {

            clearMessage();

            const phone =
                normalizeVisiblePhone(
                    phoneInput.value.trim()
                );

            if (!phone) {

                showMessage(
                    words.write_the_phone_number_of_your_wallet
                );

                phoneInput.focus();

                return;
            }


            if (phone.length < 9) {

                showMessage(
                    words.this_phone_number_is_too_short
                );

                phoneInput.focus();

                return;
            }


            setLoading(
                sendCodeButton,
                true
            );


            try {

                const response =
                    await fetch(
                        initiateUrl,
                        {
                            method: 'POST',

                            headers: {
                                'Content-Type':
                                    'application/json',

                                'Accept':
                                    'application/json',

                                'X-CSRF-TOKEN':
                                    csrfToken
                            },

                            body: JSON.stringify({
                                payment_id:
                                    paymentId,

                                phone:
                                    phone
                            })
                        }
                    );


                const data =
                    await parseJsonResponse(
                        response
                    );


                /*
                 * ممكن initiate يكتشف أن الفاتورة
                 * مدفوعة مسبقاً ويرجع redirect_url.
                 */
                if (
                    data.status === true &&
                    data.redirect_url
                ) {

                    showMessage(
                        data.message ??
                        words.the_payment_is_done,
                        'success'
                    );

                    setTimeout(
                        function () {

                            window.location.href =
                                data.redirect_url;

                        },
                        800
                    );

                    return;
                }


                if (
                    !response.ok ||
                    data.status !== true
                ) {

                    showMessage(
                        data.message ??
                        words.the_code_could_not_be_sent
                    );

                    return;
                }


                phoneDisplay.innerText =
                    phone;


                phoneSection.classList.add(
                    'hidden'
                );


                otpSection.classList.remove(
                    'hidden'
                );


                showMessage(
                    data.message ??
                    words.the_code_is_on_its_way_to_your_phone,
                    'success'
                );


                setTimeout(
                    function () {

                        otpInput.focus();

                    },
                    200
                );


            } catch (error) {

                showMessage(
                    words.the_payment_service_cannot_be_reached_try_again
                );

            } finally {

                setLoading(
                    sendCodeButton,
                    false
                );
            }

        }
    );


    confirmButton?.addEventListener(
        'click',
        async function () {

            clearMessage();

            const otp =
                otpInput.value
                    .trim()
                    .replace(/\D/g, '');


            if (!otp) {

                showMessage(
                    words.write_the_code_you_received
                );

                otpInput.focus();

                return;
            }


            if (otp.length !== 6) {

                showMessage(
                    words.the_code_has_6_figures
                );

                otpInput.focus();

                return;
            }


            setLoading(
                confirmButton,
                true
            );


            try {

                const response =
                    await fetch(
                        confirmUrl,
                        {
                            method: 'POST',

                            headers: {
                                'Content-Type':
                                    'application/json',

                                'Accept':
                                    'application/json',

                                'X-CSRF-TOKEN':
                                    csrfToken
                            },

                            body: JSON.stringify({
                                payment_id:
                                    paymentId,

                                otp:
                                    otp
                            })
                        }
                    );


                const data =
                    await parseJsonResponse(
                        response
                    );


                if (
                    response.status === 202
                ) {

                    showMessage(
                        data.message ??
                        words.the_payment_is_still_being_worked_on,
                        'info'
                    );

                    return;
                }


                if (
                    !response.ok ||
                    data.status !== true
                ) {

                    showMessage(
                        data.message ??
                        words.the_payment_could_not_be_finished
                    );

                    otpInput.select();

                    return;
                }


                showMessage(
                    data.message ??
                    words.the_payment_is_done_we_take_you_back,
                    'success'
                );


                confirmButton.disabled =
                    true;


                changePhoneButton.disabled =
                    true;


                if (data.redirect_url) {

                    setTimeout(
                        function () {

                            window.location.href =
                                data.redirect_url;

                        },
                        900
                    );

                } else {

                    showMessage(
                        words.the_payment_is_done_look_for_your_order_in_the_shop,
                        'success'
                    );
                }


            } catch (error) {

                showMessage(
                    words.the_payment_could_not_be_confirmed_it_does_not_count_as_paid
                );

            } finally {

                setLoading(
                    confirmButton,
                    false
                );
            }

        }
    );


    changePhoneButton?.addEventListener(
        'click',
        function () {

            clearMessage();

            otpInput.value = '';

            otpSection.classList.add(
                'hidden'
            );

            phoneSection.classList.remove(
                'hidden'
            );

            phoneInput.focus();
        }
    );


    /*
     * Enter على رقم الهاتف = إرسال OTP
     */
    phoneInput?.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Enter') {

                event.preventDefault();

                sendCodeButton.click();
            }
        }
    );


    /*
     * Enter على OTP = تأكيد الدفع
     */
    otpInput?.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Enter') {

                event.preventDefault();

                confirmButton.click();
            }
        }
    );


    /*
     * يمنع إدخال أحرف بخانة OTP.
     */
    otpInput?.addEventListener(
        'input',
        function () {

            this.value =
                this.value
                    .replace(/\D/g, '')
                    .slice(0, 6);
        }
    );

</script>

</body>
</html>