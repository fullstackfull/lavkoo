{{-- The foot of an invoice: who to ask, and which sheet of how many this is. $name of the document is said again at the head of every sheet after the first; x-paper.invoice-style hangs both on their sheets. --}}
@props(['name'])
@php
    $isRightToLeft = (session('direction') ?? 'ltr') === 'rtl';
    $start = $isRightToLeft ? 'right' : 'left';
    $end = $isRightToLeft ? 'left' : 'right';
    $cell = 'font-family:tajawal;font-size:8pt;color:#5C6A63;border-top:0.15mm solid #9AA39E;padding-top:2.5mm;';
@endphp
<htmlpageheader name="again"><div class="deed-again" align="{{ $start }}">{{ $name }}</div></htmlpageheader>
<htmlpagefooter name="deed">
    <table width="100%" style="border-collapse:collapse;">
        <tr>
            <td width="84%" align="{{ $start }}" style="{{ $cell }}">{{ getWebConfig(name: 'company_name') }} &nbsp;&nbsp; <span dir="ltr">{{ getWebConfig(name: 'company_phone') }}</span> &nbsp;&nbsp; {{ getWebConfig(name: 'company_email') }} &nbsp;&nbsp; <span dir="ltr">{{ preg_replace('#^https?://#', '', url('/')) }}</span></td>
            <td width="16%" align="{{ $end }}" style="{{ $cell }}"><span dir="ltr">{PAGENO} / {nbpg}</span></td>
        </tr>
    </table>
</htmlpagefooter>
