@php($brandFolder = 'public/assets/lavkoo/brand/')
<span class="lk-logo">
    <img class="lk-logo__light" src="{{ dynamicAsset(path: $brandFolder . 'lavkoo-logo-green.svg') }}" alt="{{ $web_config['company_name'] }}" width="150" height="48" decoding="async">
    <img class="lk-logo__dark" src="{{ dynamicAsset(path: $brandFolder . 'lavkoo-logo-ivory.svg') }}" alt="{{ $web_config['company_name'] }}" width="150" height="48" decoding="async">
</span>
