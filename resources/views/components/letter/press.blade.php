{{-- The one thing a letter asks for. An address that is not known yet, as in the preview of the panel, leads nowhere. $also: the classes the preview writes its words and its address into. --}}
@use('App\Services\Notification\LetterLook')
@props(['href' => null, 'also' => ''])
<table role="presentation" align="center" border="0" cellpadding="0" cellspacing="0" {{ LetterLook::of(part: 'press') }}>
    <tr>
        <td align="center" bgcolor="#e9c98f" {{ LetterLook::of(part: 'press-ground') }}>
            <a href="{{ $href ?? 'javascript:' }}" target="_blank" rel="noreferrer" {{ LetterLook::of(part: 'press-word', also: trim($also . ($href ? '' : ' cursor-default'))) }}>{{ $slot }}</a>
        </td>
    </tr>
</table>
