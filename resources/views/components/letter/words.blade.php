{{-- What the merchant wrote for this letter. Its paragraphs and links get their measure and colour here, because a mail program would give them its own; the empty lines an editor leaves at its end are not sent. --}}
@use('App\Services\Notification\LetterLook')
@php
    $written = preg_replace('~(?:\s|&nbsp;|<br\s*/?>|<(p|div)\b[^>]*>(?:\s|&nbsp;|<br\s*/?>)*</\1>)+$~iu', '', $slot->toHtml()) ?? $slot->toHtml();
@endphp
<div dir="auto" {{ LetterLook::of(part: 'words', also: (string) $attributes->get('class')) }}>{!! strtr($written, [
    '<p>' => '<p style="margin:0 0 12px;">',
    '<font color="#0000ff">' => '<font color="#1e5b4c">',
    '<a href' => '<a style="color:#1e5b4c;font-weight:700;" href',
]) !!}</div>
