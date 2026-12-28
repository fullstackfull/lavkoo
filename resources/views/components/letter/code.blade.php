{{-- A code that is used once, on its ticket. --}}
@use('App\Services\Notification\LetterLook')
<x-letter.ticket :says="translate('the_code')">
    <tr>
        <td dir="ltr" {{ LetterLook::of(part: 'code') }}>{{ $slot }}</td>
    </tr>
</x-letter.ticket>
<p {{ LetterLook::of(part: 'quiet') }}>{{ translate('letter_code_is_for_you_alone') }}</p>
