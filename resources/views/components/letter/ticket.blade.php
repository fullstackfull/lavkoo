@use('App\Services\Notification\LetterLook')
@props(['says' => null])
@php
    $rounded = ['right' => 'border-radius:12px 0 0 12px;', 'left' => 'border-radius:0 12px 12px 0;'];
@endphp
<table {{ LetterLook::table(part: 'ticket') }} bgcolor="#f0dcb3">
    <tr>
        <td width="12" valign="middle" style="width:12px;padding:0;"><div class="lk-mail-notch" style="{{ LetterLook::style(part: 'notch') . $rounded[LetterLook::start()] }}">&nbsp;</div></td>
        <td style="padding:0;">
            <table {{ LetterLook::table() }}>
                @if ($says)
                    <tr>
                        <td {{ LetterLook::of(part: 'ticket-says') }}>{{ $says }}</td>
                    </tr>
                @endif
                {{ $slot }}
            </table>
        </td>
        <td width="12" valign="middle" style="width:12px;padding:0;"><div class="lk-mail-notch" style="{{ LetterLook::style(part: 'notch') . $rounded[LetterLook::end()] }}">&nbsp;</div></td>
    </tr>
</table>
