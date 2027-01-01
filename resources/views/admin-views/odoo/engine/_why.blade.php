@php $words = \App\Services\Odoo\Engine\Words::reason($code); @endphp
{{-- A code nobody gave words to is shown as it came: translate() would write it into the language files. --}}
@if ($words !== null)<span title="{{ $code }}">{{ $words }}</span>@else<code dir="ltr">{{ $code }}</code>@endif
