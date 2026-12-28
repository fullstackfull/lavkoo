{{-- The first letter of an order, for a sender that knows only its number. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('Order_Placed')" :glimpse="translate('order_number') . ': ' . $id">
    <x-letter.opening scene="parcel" :number="translate('order_number') . ': ' . $id">
        {{ translate('letter_your_order_reached_us') }}
        <x-slot:under>
            <x-letter.road :stations="[translate('letter_road_received'), translate('letter_road_prepared'), translate('letter_road_on_the_way'), translate('letter_road_with_you')]"/>
        </x-slot:under>
    </x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('letter_follow_your_order_from_your_account') }}</p>
        <x-letter.press :href="route('track-order.index')">{{ translate('track_your_order') }}</x-letter.press>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
