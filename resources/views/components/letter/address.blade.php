{{-- Where an order goes, as the label on its parcel. --}}
@use('App\Services\Notification\LetterLook')
@props(['name', 'address'])
<table {{ LetterLook::table() }}>
    <tr><td {{ LetterLook::of(part: 'ruled') }}>&nbsp;</td></tr>
    <tr>
        <td {{ LetterLook::of(part: 'label') }}>
            <span {{ LetterLook::of(part: 'detail') }}>{{ translate('delivery_Address') }}</span><br>
            <strong dir="auto">{{ $name }}</strong><br><bdi>{{ $address }}</bdi>
        </td>
    </tr>
</table>
