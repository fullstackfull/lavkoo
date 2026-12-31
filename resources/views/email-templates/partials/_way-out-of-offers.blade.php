@use('App\Services\Notification\LetterLook')
<p {{ LetterLook::of(part: 'foot-said') }}>{{ $why }}</p>
@if ($unsubscribeUrl)
    <p {{ LetterLook::of(part: 'foot-said') }}><a href="{{ $unsubscribeUrl }}" {{ LetterLook::of(part: 'foot-stop') }}>{{ translate('stop_offers_and_news_by_email') }}</a></p>
@endif
