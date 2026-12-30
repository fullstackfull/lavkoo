{{-- The question of the cookies for a layout that does not write its own. Both answers look the same, because one is as good as the other. --}}
@php($cookie = $web_config['cookie_setting'] ? json_decode($web_config['cookie_setting']['value'], true) : null)
<script>
    window.askForConsent = () => $('#cookie-section').html(`
        <div class="cookie-section">
            <div class="container">
                <div class="d-flex flex-wrap align-items-center justify-content-between column-gap-4 row-gap-3">
                    <div class="text-wrapper"><h5 class="title">{{ translate('Your_Privacy_Matter') }}</h5><div class="cookie-text"></div></div>
                    <div class="btn-wrapper">
                        <button type="button" class="btn btn-success" id="cookie-reject">{{ translate('no_thanks') }}</button>
                        <button type="button" class="btn btn-success" id="cookie-accept">{{ translate('i_Accept') }}</button>
                    </div>
                </div>
            </div>
        </div>`).show().find('.cookie-text').text(@js((string) ($cookie['cookie_text'] ?? '')));
</script>
