{{-- The logo of the site, for a light ground and for a dark one: drawn with the look, or the pictures of the owner. $isForAPhone: the short one, for the head of a phone. --}}
@php($uploadedLogos = app(\App\Services\Theme\UploadedLogos::class))
@if ($uploadedLogos->areWorn())
    @php($pictures = $uploadedLogos->pictures(webConfig: $web_config, isForAPhone: $isForAPhone ?? false))
    <span class="lk-logo is-uploaded{{ ($isForAPhone ?? false) ? ' is-for-a-phone' : '' }}">
        <img class="lk-logo__light" src="{{ $pictures['light'] }}" alt="{{ $web_config['company_name'] }}" decoding="async">
        <img class="lk-logo__dark" src="{{ $pictures['dark'] }}" alt="{{ $web_config['company_name'] }}" decoding="async">
    </span>
@else
    @php($brandFolder = 'public/assets/lavkoo/brand/')
    <span class="lk-logo">
        <img class="lk-logo__light" src="{{ dynamicAsset(path: $brandFolder . 'lavkoo-logo-green.svg') }}" alt="{{ $web_config['company_name'] }}" width="150" height="48" decoding="async">
        <img class="lk-logo__dark" src="{{ dynamicAsset(path: $brandFolder . 'lavkoo-logo-ivory.svg') }}" alt="{{ $web_config['company_name'] }}" width="150" height="48" decoding="async">
    </span>
@endif
