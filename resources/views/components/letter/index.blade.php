@use('App\Services\Storefront\MarketLanguage')
@props(['title' => null, 'logo' => null])
<!DOCTYPE html>
<html lang="{{ getLanguageCode(country_code: getDefaultLanguage()) }}" dir="{{ MarketLanguage::directionOfLocale(locale: getDefaultLanguage()) }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title ?: getWebConfig(name: 'company_name') }}</title>
    <style>
        @font-face { font-family: 'Tajawal'; font-weight: 400; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-400-normal.woff2') }}') format('woff2'); unicode-range: U+0600-06FF, U+FE70-FEFF; }
        @font-face { font-family: 'Tajawal'; font-weight: 700; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-700-normal.woff2') }}') format('woff2'); unicode-range: U+0600-06FF, U+FE70-FEFF; }
        @font-face { font-family: 'Tajawal'; font-weight: 400; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-latin-400-normal.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+2000-206F; }
        @font-face { font-family: 'Tajawal'; font-weight: 700; src: url('{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-latin-700-normal.woff2') }}') format('woff2'); unicode-range: U+0000-00FF, U+2000-206F; }
    </style>
    <style>
        body { margin: 0; padding: 0; background-color: #F7F4EA; }
    </style>
</head>
<body bgcolor="#F7F4EA">
<!--[if mso]><table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
<x-letter.frame :logo="$logo">{{ $slot }}</x-letter.frame>
<!--[if mso]></td></tr></table><![endif]-->
</body>
</html>
