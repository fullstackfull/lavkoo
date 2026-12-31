{{-- intl-tel-input, pulled in only by pages that render a phone field.

     355 KB (the library plus its utils bundle) used to load on every storefront
     page, including the home page, which has no phone input at all.
     intlTelInout-validation.js auto-initialises any input[type="tel"] on
     DOMContentLoaded, so a page opts in by pushing these assets — there is no init
     code to call, and rendering them from a stack keeps the exact script position
     and execution order the layout had. --}}
<script>
    // The field leaves room for its flag as wide as it is measured; measured before the sheet came, that is the whole field.
    window.lkNeeds('phone').then(() => document.querySelectorAll('.iti--show-selected-dial-code').forEach((field) => {
        const flag = field.querySelector('.iti__selected-flag'), input = field.querySelector('input[type="tel"]');
        if (flag?.offsetWidth && input) input.style[input.style.paddingRight ? 'paddingRight' : 'paddingLeft'] = `${flag.offsetWidth + 6}px`;
    }));
</script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInput.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/utils.js') }}"></script>
@include('partials._words-of-borrowed-parts')
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInout-validation.js') }}"></script>
