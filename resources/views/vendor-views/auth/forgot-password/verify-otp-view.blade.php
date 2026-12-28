<x-k.entry :title="translate('Verify_OTP')" :heading="translate('Verify_OTP')" :lead="translate('provide_your_otp_and_proceed')" :line="translate('three_doors_and_you_are_back_in_your_shop')">
    <x-slot:under>@include('vendor-views.auth.partials._three-doors', ['at' => 2])</x-slot:under>
    <form id="form-id" class="otp-form" action="{{route('vendor.auth.forgot-password.otp-verification')}}" method="post">
        @csrf
        <div class="k-entry__field js-form-message">
            <div class="k-entry__label"><label for="first-digit">{{ translate('enter_your_OTP') }}</label></div>
            <div class="k-entry__code">
                @for ($digit = 1; $digit <= 6; $digit++)
                    <input class="otp-field form-control" type="text" name="token[]" maxlength="1" inputmode="numeric" autocomplete="off"
                           @if ($digit === 1) id="first-digit" @else aria-label="{{ translate('enter_your_OTP') }} {{ $digit }}" @endif>
                @endfor
            </div>
        </div>
        <div class="k-entry__two">
            <a class="k-entry__button k-entry__button--quiet" href="{{ route('vendor.auth.forgot-password.index') }}">{{ translate('back') }}</a>
            <button type="submit" class="k-entry__button" disabled>{{ translate('proceed') }}</button>
        </div>
    </form>

    <x-slot:scripts>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/theme.min.js') }}"></script>
        <script src="{{ dynamicAsset(path: 'public/assets/backend/vendor/js/auth.js') }}"></script>
    </x-slot:scripts>

    <x-slot:after>
        <script>
            'use strict';
            $(document).ready(function() {
                let $inputs = $(".otp-field");

                $inputs.on("input", function() {
                    if (this.value.length === 1) {
                        $(this).next(".otp-field").focus();
                    }
                    checkOtpFilled();
                });

                $inputs.on("keydown", function(e) {
                    if (e.key === "Backspace" && this.value === "") {
                        $(this).prev(".otp-field").focus();
                    }
                });

                $inputs.on("paste", function(e) {
                    e.preventDefault();
                    let pasteData = (e.originalEvent || e).clipboardData.getData("text");
                    let chars = pasteData.split("");
                    let lastIndex = 0;

                    $inputs.each(function(i) {
                        if (chars[i]) {
                            $(this).val(chars[i]);
                            lastIndex = i;
                        }
                    });

                    $inputs.eq(lastIndex).focus();

                    checkOtpFilled();
                });

                function checkOtpFilled() {
                    let allFilled = true;
                    $inputs.each(function() {
                        if ($(this).val() === "") {
                            allFilled = false;
                        }
                    });
                    $("[type=submit]").prop("disabled", !allFilled);
                }
            });

        </script>
    </x-slot:after>
</x-k.entry>
