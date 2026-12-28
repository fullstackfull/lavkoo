@use('App\Services\Notification\LetterLook')
<p {{ LetterLook::of(part: 'quiet') }}>{{ strtr(translate('mail_text_visit_the_shop'), ['{companyName}' => getWebConfig(name: 'company_name')]) }}<br><a dir="ltr" href="{{ route('home') }}" target="_blank" {{ LetterLook::of(part: 'link') }}>{{ url('/') }}</a></p>
