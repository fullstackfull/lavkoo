@php($cell = 'background-color:#053522;color:#F7F4EA;font-size:9.5px;padding:9px 12px;text-align:center;')
<table width="100%" style="border-collapse:collapse;">
    <tr>
        <td width="24%" style="{{ $cell }}">&copy; {{ date('Y') }} {{ getWebConfig(name: 'company_name') }}</td>
        <td width="56%" style="{{ $cell }}"><span dir="ltr">{{ getWebConfig(name: 'company_phone') }}</span> &nbsp; {{ getWebConfig(name: 'company_email') }} &nbsp; {{ url('/') }}</td>
        <td width="20%" style="{{ $cell }}"><span dir="ltr">{PAGENO} / {nbpg}</span></td>
    </tr>
</table>
