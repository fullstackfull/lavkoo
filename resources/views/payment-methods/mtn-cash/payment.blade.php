<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>الدفع عبر MTN Cash</title>

    @include('partials.plain-page.look')
    <style>
        .hidden { display: none !important; }
        .logo-title { display: inline-block; margin-bottom: 14px; padding: 4px 16px; border: 1px solid #C9A77E; border-radius: 999px; color: #053522; font-size: 14px; font-weight: 700; }
        .subtitle, .help { color: #4F6B60; font-size: 14px; }
        .amount-box { margin: 20px 0; padding: 16px; border-radius: 18px; background: #F7F4EA; }
        .amount-label { color: #4F6B60; font-size: 13px; }
        .amount { color: #053522; font-size: 25px; font-weight: 700; }
        .form-group { margin-bottom: 16px; text-align: start; }
        .label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 700; }
        input { width: 100%; height: 50px; padding: 0 16px; border: 1px solid #C7D3C2; border-radius: 16px; background: #FFFDF7; color: #0B2E22; font: 400 16px Montserrat, Tajawal, sans-serif; direction: ltr; text-align: left; }
        input:focus { border-color: #053522; }
        .lk-card button { width: 100%; margin-top: 8px; }
        .message { display: none; margin-top: 16px; padding: 13px 14px; border-radius: 16px; font-size: 14px; }
        .message.error { border: 1px solid #E3B7AE; background: #FBEFEC; color: #8A2A1D; }
        .message.success { border: 1px solid #C7D3C2; background: #EEF3EA; color: #053522; }
        .message.info { border: 1px solid #C9A77E; background: #F7F4EA; color: #0B2E22; }
        .loading { opacity: .6; pointer-events: none; }
        .security-note { margin-top: 22px; padding-top: 16px; border-top: 1px solid #E4E2D3; color: #4F6B60; font-size: 13px; }
        .otp-title { margin-bottom: 16px; font-size: 17px; font-weight: 700; }
        .phone-display { margin-bottom: 15px; padding: 10px; border-radius: 16px; background: #F7F4EA; direction: ltr; font-weight: 700; }
    </style>
</head>

<body>

<div class="wrapper">

    <div class="lk-card">

        <div class="logo">
            <div class="logo-title">
                MTN Cash
            </div>
        </div>

        <h2>الدفع عبر MTN Cash</h2>

        <div class="subtitle">
            أدخل رقم MTN المرتبط بمحفظتك لإكمال عملية الدفع
        </div>

        <div class="amount-box">

            <div class="amount-label">
                المبلغ المطلوب
            </div>

            <div class="amount">
                {{ amountWithoutCode(amount: $payment->payment_amount, currencyCode: $payment->currency_code) }}
                {{ $payment->currency_code }}
            </div>

        </div>

        @if(!empty($fatalError))

            <div class="message error"
                 style="display:block; margin-bottom:15px;">
                {{ $fatalError }}
            </div>

        @endif


        <div
            id="phone-section"
            class="{{ !empty($fatalError) ? 'hidden' : '' }}"
        >

            <div class="form-group">

                <label class="label" for="phone">
                    رقم الموبايل
                </label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    placeholder="09XXXXXXXX"
                    autocomplete="tel"
                    maxlength="15"
                >

                <div class="help">
                    يمكنك إدخال الرقم بالشكل 09XXXXXXXX أو 9639XXXXXXXX.
                </div>

            </div>

            <button
                type="button"
                class="lk-button"
                id="send-code-btn"
            >
                إرسال رمز التحقق
            </button>

        </div>


        <div
            id="otp-section"
            class="hidden"
        >

            <div class="otp-title">
                أدخل رمز التحقق
            </div>

            <div
                id="phone-display"
                class="phone-display"
            ></div>

            <div class="form-group">

                <label class="label" for="otp">
                    رمز التحقق المرسل عبر SMS
                </label>

                <input
                    type="text"
                    id="otp"
                    name="otp"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    placeholder="000000"
                >

            </div>

            <button
                type="button"
                class="lk-button"
                id="confirm-btn"
            >
                تأكيد الدفع
            </button>

            <button
                type="button"
                class="lk-button lk-button--quiet"
                id="change-phone-btn"
            >
                تغيير رقم الهاتف
            </button>

        </div>


        <div
            id="message"
            class="message"
        ></div>


        <div class="security-note">
            لا تغلق الصفحة أثناء تنفيذ عملية الدفع.
            لن يتم اعتبار العملية ناجحة إلا بعد التحقق النهائي من MTN Cash.
        </div>

    </div>

</div>


<script>

    const paymentId = @json($payment->id);

    const initiateUrl = @json(route('mtn-cash.initiate'));
    const confirmUrl = @json(route('mtn-cash.confirm'));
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
                message: 'استجابة غير صالحة من الخادم.'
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
                    'يرجى إدخال رقم الهاتف.'
                );

                phoneInput.focus();

                return;
            }


            if (phone.length < 9) {

                showMessage(
                    'رقم الهاتف غير صحيح.'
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
                        'تم الدفع بنجاح.',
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
                        'تعذر إرسال رمز التحقق.'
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
                    'تم إرسال رمز التحقق إلى هاتفك.',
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
                    'تعذر الاتصال بخدمة الدفع. حاول مرة أخرى.'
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
                    'يرجى إدخال رمز التحقق.'
                );

                otpInput.focus();

                return;
            }


            if (otp.length !== 6) {

                showMessage(
                    'رمز التحقق يجب أن يتكون من 6 أرقام.'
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
                        'عملية الدفع ما زالت قيد المعالجة.',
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
                        'تعذر إتمام عملية الدفع.'
                    );

                    otpInput.select();

                    return;
                }


                showMessage(
                    data.message ??
                    'تم الدفع بنجاح. جارٍ تحويلك...',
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
                        'تم الدفع بنجاح، ولكن لم يتم العثور على رابط التحويل.',
                        'success'
                    );
                }


            } catch (error) {

                showMessage(
                    'حدث خطأ أثناء تأكيد عملية الدفع. لم يتم اعتبار العملية مدفوعة.'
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