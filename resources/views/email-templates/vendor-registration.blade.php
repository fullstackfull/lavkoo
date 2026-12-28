{{-- What became of the request of a shop: it is read, it was accepted, or it was not. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$data['title']" :glimpse="$data['message']">
    <x-letter.opening :scene="match ($data['status']) { 'denied' => 'rings_apart', 'approved' => 'shelf', default => 'hourglass' }" :ground="$data['status'] == 'denied' ? 'dusk' : 'street'">
        {{ $data['title'] }}
        @if($data['status'] == 'pending')
            <x-slot:under>
                <x-letter.road :stations="[translate('letter_request_received'), translate('letter_request_read'), translate('letter_your_shop_opens')]"/>
            </x-slot:under>
        @endif
    </x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data['name'] }}</bdi></strong></p>
        <p {{ LetterLook::of(part: 'text') }}>{{ $data['message'] }}</p>
        @if($data['status'] == 'pending')
            <x-letter.shop-address/>
        @elseif($data['status'] == 'approved')
            <x-letter.press :href="route('vendor.auth.login')">{{ translate('letter_open_the_desk_of_your_shop') }}</x-letter.press>
        @endif
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
