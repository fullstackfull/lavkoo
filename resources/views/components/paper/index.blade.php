@use('App\Services\Documents\PaperLogo')
@props(['title', 'subject' => null])
@php($isRightToLeft = (session('direction') ?? 'ltr') === 'rtl')
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}{{ $subject ? ' - ' . $subject : '' }}</title>
    <x-paper.style/>
</head>
<body dir="{{ $isRightToLeft ? 'rtl' : 'ltr' }}">
<x-paper.foot/>
<table class="paper-head" width="100%">
    <tr>
        <td align="{{ $isRightToLeft ? 'right' : 'left' }}">
            <div class="paper-title">{{ $title }}</div>
            <div class="paper-quiet">{{ translate('date') }} : <span>{{ dateForItsReaders(date: now(), format: 'j F Y') }}</span></div>
        </td>
        <td align="{{ $isRightToLeft ? 'left' : 'right' }}">
            @if ($logo = PaperLogo::path())
                <img height="42" src="{{ $logo }}" alt="">
            @else
                <span class="paper-mark">{{ getWebConfig(name: 'company_name') }}</span>
            @endif
        </td>
    </tr>
</table>
{{ $slot }}
</body>
</html>
