{{-- One product with its photograph, and beside it what the letter has to say of it. --}}
@use('App\Services\Notification\LetterLook')
<table {{ LetterLook::table() }}>
    <tr>
        <td width="96" {{ LetterLook::of(part: 'photo-place') }}>
            @if ($draft->image)
                <img src="{{ $draft->image }}" width="88" height="99" alt="{{ $draft->letter['name'] }}" {{ LetterLook::of(part: 'photo') }}>
            @endif
        </td>
        <td {{ LetterLook::of(part: 'goods') }}>
            <span dir="auto">{{ $draft->letter['name'] }}</span>
            @isset($draft->letter['is'])
                <br><span dir="ltr" {{ LetterLook::of(part: 'sum') }}>{{ $draft->letter['is'] }}</span>
                <br><span {{ LetterLook::of(part: 'detail') }}>{{ translate('its_lowest_price_in_the_last_30_days_was') }} <s dir="ltr">{{ $draft->letter['was'] }}</s></span>
            @endisset
        </td>
    </tr>
</table>
