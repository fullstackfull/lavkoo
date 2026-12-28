{{-- An account that was closed or opened again: the lamp is out, or the door is open and the button leads through it. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$data['title']" :glimpse="$data['message']">
    <x-letter.opening :scene="$data['status'] == '0' ? 'candle_out' : 'door'" :ground="$data['status'] == '0' ? 'dusk' : 'niche'">{{ $data['title'] }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data['name'] }}</bdi></strong></p>
        <p {{ LetterLook::of(part: 'text') }}>{{ $data['message'] }}</p>
        @if($data['status'] == 0)
            <x-letter.shop-address/>
        @elseif($data['status'] == 1)
            <x-letter.press :href="url('/')">{{ translate('letter_sign_in_to_your_account') }}</x-letter.press>
        @endif
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
