{{-- What only some pages need, and its files: fetched by on-demand.js when a page turns out to need them. Stands after jQuery and before the scripts that call them. --}}
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/on-demand.js') }}"
        data-things="{{ json_encode([
            'owl' => [theme_asset(path: 'public/assets/front-end/css/owl.carousel.min.css'), theme_asset(path: 'public/assets/front-end/js/owl.carousel.min.js')],
            'swiper' => [dynamicAsset(path: 'public/assets/front-end/plugin/swiper/swiper-bundle.min.css'), theme_asset(path: 'public/assets/front-end/plugin/swiper/swiper-bundle.min.js')],
            'question' => [theme_asset(path: 'public/assets/front-end/js/sweet_alert.min.js')],
            'easyzoom' => [theme_asset(path: 'public/assets/front-end/plugin/easyzoom/easyzoom.min.js')],
            'lightbox' => [theme_asset(path: 'public/css/lightbox.css'), theme_asset(path: 'public/js/lightbox.min.js')],
            'forms' => [dynamicAsset(path: 'public/assets/backend/file-validation/polyfills.js'), dynamicAsset(path: 'public/assets/backend/file-validation/just-validate.min.js'), dynamicAsset(path: 'public/assets/backend/file-validation/form-advance-validation.js')],
            'phone' => [dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/css/intlTelInput.css')],
            'later' => [dynamicAsset(path: 'public/assets/lavkoo/css/areas/pay-plans.css'), dynamicAsset(path: 'public/assets/lavkoo/js/areas/pay-plans.js')],
            'icons-regular' => [dynamicAsset(path: 'public/assets/backend/webfonts/uicons-regular-rounded.css')],
            'icons-solid' => [dynamicAsset(path: 'public/assets/backend/webfonts/uicons-solid-rounded.css')],
            'icons-panel' => [theme_asset(path: 'public/assets/back-end/vendor/icon-set/style.css')],
            'icons-awesome' => [theme_asset(path: 'public/assets/front-end/css/font-awesome.min.css')],
        ]) }}"></script>
