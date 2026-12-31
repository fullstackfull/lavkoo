{{-- News of an order: where it stands on its way, which parcel to ask for, and the page that follows it. --}}
@use('App\Services\CustomerMessages\MessageKind')
@use('App\Services\Notification\LetterLook')
@php
    $kind = $draft->letter['kind'];
    $isOnItsWay = in_array($kind, [MessageKind::OrderShipped, MessageKind::OrderDelivered], true);
@endphp
<x-letter :title="$draft->title" :glimpse="$draft->text">
    <x-letter.opening :scene="$kind->scene()" :number="'#' . $draft->letter['order']">
        {{ $draft->title }}
        @if ($isOnItsWay)
            <x-slot:under>
                <x-letter.road :stations="[translate('letter_road_received'), translate('letter_road_prepared'), translate('letter_road_on_the_way'), translate('letter_road_with_you')]" :reached="$kind === MessageKind::OrderDelivered ? 4 : 3"/>
            </x-slot:under>
        @endif
    </x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ $draft->text }}</p>
        @if ($isOnItsWay)
            <x-letter.facts :facts="[translate('delivered_by') => $draft->letter['courier']]"/>
            @foreach ($draft->letter['parcels'] as $parcel)
                <p align="center" {{ LetterLook::of(part: 'quiet') }}>{{ translate('tracking_number') }}
                    @if ($parcel['link'])
                        <a href="{{ $parcel['link'] }}" dir="ltr">{{ $parcel['number'] }}</a>
                    @else
                        <span dir="ltr">{{ $parcel['number'] }}</span>
                    @endif
                </p>
            @endforeach
        @endif
        <x-letter.press :href="$draft->link">{{ $kind === MessageKind::OrderShipped ? translate('follow_my_order') : translate('see_my_order') }}</x-letter.press>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
