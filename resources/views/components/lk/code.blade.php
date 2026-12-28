@props(['seconds' => 0])
{{-- A code of six figures in its places, and when a new one can be asked for. What is typed, pasted or put in by the phone is gathered in the hidden field .otp-value of the page's form (areas/doors.js); custom.js and theme.js count the time in .verifyCounter.
     The default slot holds the button that asks for a new code. --}}
<div class="lk-field">
    <span class="lk-field__label" id="code-label">{{ translate('the_code_of_six_figures') }}</span>
    <div class="lk-door__code" role="group" aria-labelledby="code-label">
        @for ($place = 1; $place <= 6; $place++)
            <input class="otp-field" type="text" name="opt-field[]" inputmode="numeric" @if ($place === 1) autocomplete="one-time-code" maxlength="6" @else autocomplete="off" maxlength="1" @endif aria-label="{{ translate('figure') }} {{ $place }}">
        @endfor
    </div>
</div>
<div class="lk-door__again">
    <p class="resend_otp_custom {{ $seconds <= 0 ? 'd--none' : '' }}">{{ translate('a_new_code_can_be_sent_in') }} <b class="verifyCounter" data-second="{{ (int) $seconds }}"></b></p>
    {{ $slot }}
</div>
