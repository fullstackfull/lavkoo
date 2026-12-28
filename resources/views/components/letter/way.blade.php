{{-- The address a button leads to, written out for whoever cannot press it. --}}
@use('App\Services\Notification\LetterLook')
@props(['href'])
<div dir="ltr" {{ LetterLook::of(part: 'way') }}><a href="{{ $href }}" target="_blank" {{ LetterLook::of(part: 'link') }}>{{ trim((string) $slot) ?: $href }}</a></div>
