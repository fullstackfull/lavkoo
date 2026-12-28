@use('App\Services\Notification\LetterLook')
<x-letter.note>
    <p dir="auto" {{ LetterLook::of(part: 'quiet', also: 'view-footer-text') }}>{{ $footerText }}</p>
</x-letter.note>
