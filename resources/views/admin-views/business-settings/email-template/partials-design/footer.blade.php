@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\LetterLook')
@php
    $pages = [
        'privacy_policy' => ['privacy-policy', route('business-page.view', ['slug' => 'privacy-policy']), translate('privacy_Policy')],
        'refund_policy' => ['refund-policy', route('business-page.view', ['slug' => 'refund-policy']), translate('refund_Policy')],
        'cancellation_policy' => ['cancellation-policy', route('business-page.view', ['slug' => 'cancellation-policy']), translate('cancellation_Policy')],
        'contact_us' => ['contact-us', route('contacts'), translate('contact_Us')],
    ];
    $chosenPages = $template['pages'] ?: array_keys($pages);
@endphp
<table {{ LetterLook::table() }}>
    <tr>
        <td align="center" bgcolor="#052a1c" {{ LetterLook::of(part: 'foot') }}>
            <div {{ LetterLook::of(part: 'foot-name') }}>{{ getWebConfig(name: 'company_name') }}</div>
            <div id="selected-pages" {{ LetterLook::of(part: 'foot-ways') }}>
                @foreach($pages as $key => [$class, $address, $name])
                    @unless(isset($data['send-mail']) && !in_array($key, $chosenPages))
                        <span {{ LetterLook::of(part: 'foot-way', also: $class . (in_array($key, $chosenPages) ? '' : ' d-none')) }}><a href="{{ $address }}" target="_blank" {{ LetterLook::of(part: 'foot-link') }}>{{ $name }}</a></span>
                    @endunless
                @endforeach
            </div>
            <div id="selected-social-media" {{ LetterLook::of(part: 'foot-marks') }}>
                @foreach($socialMedia as $media)
                    @php($isChosen = empty($template['social_media']) || in_array($media['name'], $template['social_media']))
                    @unless(isset($data['send-mail']) && !$isChosen)
                        <a href="{{ $media['link'] }}" target="_blank" {{ LetterLook::of(part: 'foot-mark', also: $media['name'] . ($isChosen ? '' : ' d-none')) }}><img src="{{ LetterBrand::social(name: $media['name']) }}" width="32" height="32" alt="{{ $media['name'] }}" {{ LetterLook::of(part: 'foot-picture') }}></a>
                    @endunless
                @endforeach
            </div>
            <p dir="auto" {{ LetterLook::of(part: 'foot-said', also: 'view-copyright-text') }}>{{ $copyrightText }}</p>
        </td>
    </tr>
</table>
