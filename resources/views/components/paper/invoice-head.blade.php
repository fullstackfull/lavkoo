{{-- The head of an invoice or a credit note: whose paper it is, what it is, and its number. --}}
@use('App\Services\Documents\PaperLogo')
@props(['title', 'number' => null, 'order' => null])
@php($logo = PaperLogo::path())
<table>
    <tr>
        <td width="55%">
            @if ($logo)
                <img height="46" src="{{ $logo }}" alt="{{ getWebConfig(name: 'company_name') }}">
            @else
                <span class="deed-mark">{{ getWebConfig(name: 'company_name') }}</span>
            @endif
        </td>
        <td width="45%" class="is-end">
            <span class="deed-title">{{ $title }}</span><br><x-paper.invoice-number :number="$number" :order="$order"/>
        </td>
    </tr>
</table>
