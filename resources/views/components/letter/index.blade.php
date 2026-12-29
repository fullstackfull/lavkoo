{{-- One letter of the shop. $glimpse is what a mail program shows of it beside its subject before it is opened. --}}
@use('App\Services\Notification\LetterLook')
@props(['title' => null, 'logo' => null, 'glimpse' => null])
<!DOCTYPE html>
<html lang="{{ getLanguageCode(country_code: getDefaultLanguage()) }}" dir="{{ LetterLook::direction() }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $title ?: getWebConfig(name: 'company_name') }}</title>
    @include('email-templates.partials.style')
    <!--[if mso]><style>* { font-family: Tahoma, Arial, sans-serif !important; }</style><![endif]-->
</head>
<body class="lk-mail-page" bgcolor="#e6ede3" style="margin:0;padding:0;background-color:#e6ede3;-webkit-text-size-adjust:100%;">
@if ($glimpse)
<div style="display:none;max-height:0;overflow:hidden;font-size:1px;line-height:1px;color:#e6ede3;mso-hide:all;">{{ $glimpse }}</div>
@endif
<x-letter.frame :logo="$logo">{{ $slot }}</x-letter.frame>
</body>
</html>
