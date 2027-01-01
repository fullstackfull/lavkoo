{{-- What a country calls a level. Expects $code, and $names of its template where there are any. --}}
@php($ofALevel = \App\Services\Localization\LanguageOfAFolder::of(app()->getLocale()))
{{ $names[$ofALevel] ?? translate('level_' . $code) }}
