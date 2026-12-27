@use('App\Services\Notification\LetterBrand')
@php
    $pages = [
        'privacy_policy' => ['privacy-policy', route('business-page.view', ['slug' => 'privacy-policy']), translate('privacy_Policy')],
        'refund_policy' => ['refund-policy', route('business-page.view', ['slug' => 'refund-policy']), translate('refund_Policy')],
        'cancellation_policy' => ['cancellation-policy', route('business-page.view', ['slug' => 'cancellation-policy']), translate('cancellation_Policy')],
        'contact_us' => ['contact-us', route('contacts'), translate('contact_Us')],
    ];
    $chosenPages = $template['pages'] ?: array_keys($pages);
@endphp
<div class="lk-mail-foot">
    <div class="lk-mail-foot-name">{{ getWebConfig(name: 'company_name') }}</div>
    <ul id="selected-pages">
        @foreach($pages as $key => [$class, $address, $name])
            <li class="{{ $class }} {{ in_array($key, $chosenPages) ? '' : 'd-none' }}"><a href="{{ $address }}">{{ $name }}</a></li>
        @endforeach
    </ul>
    <div class="lk-mail-social" id="selected-social-media">
        @foreach($socialMedia as $media)
            <a class="{{ $media['name'] }} {{ empty($template['social_media']) || in_array($media['name'], $template['social_media']) ? '' : 'd-none' }}" href="{{ $media['link'] }}" target="_blank">
                <img src="{{ LetterBrand::social(name: $media['name']) }}" width="32" height="32" alt="{{ $media['name'] }}">
            </a>
        @endforeach
    </div>
    <p class="view-copyright-text">{{ $copyrightText }}</p>
</div>
