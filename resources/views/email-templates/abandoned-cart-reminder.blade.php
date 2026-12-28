{{-- The bag as it was left: every product with its photograph, and the way back to it. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('you_left_something_in_your_cart')" :glimpse="translate('the_items_below_are_still_waiting_for_you')">
    <x-letter.opening scene="bag_full">{{ translate('you_left_something_in_your_cart') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('the_items_below_are_still_waiting_for_you') }}</p>
        @if ($lines->count())
            <x-letter.paper>
                <table {{ LetterLook::table() }}>
                    @foreach ($lines as $line)
                        <tr>
                            <td width="64" {{ LetterLook::of(part: 'photo-place') }}>
                                @if ($line->thumbnail)
                                    <img src="{{ getStorageImages(path: $line->thumbnail, type: 'backend-product') }}" width="64" height="72" alt="{{ $line->name ?? translate('product') }}" {{ LetterLook::of(part: 'photo') }}>
                                @endif
                            </td>
                            <td {{ LetterLook::of(part: 'goods') }}>
                                <span dir="auto">{{ $line->name ?? optional($line->product)->name }}</span><br>
                                <span dir="ltr" {{ LetterLook::of(part: 'detail') }}>&times; {{ (int) $line->quantity }}</span>
                            </td>
                            <td {{ LetterLook::of(part: 'goods-price') }}><span dir="ltr">{{ webCurrencyConverter(amount: ((float) $line->price - (float) $line->discount) * (int) $line->quantity) }}</span></td>
                        </tr>
                    @endforeach
                </table>
                <table {{ LetterLook::table() }}>
                    <tr><td colspan="2" {{ LetterLook::of(part: 'ruled') }}>&nbsp;</td></tr>
                    <tr>
                        <td {{ LetterLook::of(part: 'sum-name') }}>{{ translate('total') }}</td>
                        <td {{ LetterLook::of(part: 'sum') }}><span dir="ltr">{{ webCurrencyConverter(amount: $cartValue) }}</span></td>
                    </tr>
                </table>
            </x-letter.paper>
        @endif
        <x-letter.press :href="$recoveryUrl">{{ translate('return_to_my_cart') }}</x-letter.press>
        <p align="center" {{ LetterLook::of(part: 'quiet') }}>{{ translate('prices_and_availability_are_confirmed_at_checkout') }}</p>
    </x-letter.body>
    <x-letter.closing :shop="$shopName ?? null">
        <p {{ LetterLook::of(part: 'foot-said') }}>{{ translate('you_are_receiving_this_because_you_left_items_in_your_cart_on_our_store') }}</p>
        @if (!empty($unsubscribeUrl))
            <p {{ LetterLook::of(part: 'foot-said') }}><a href="{{ $unsubscribeUrl }}" {{ LetterLook::of(part: 'foot-stop') }}>{{ translate('stop_offers_and_news_by_email') }}</a></p>
        @endif
    </x-letter.closing>
</x-letter>
