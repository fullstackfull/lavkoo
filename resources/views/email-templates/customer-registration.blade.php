{{-- Welcome: the door of the shop, and the password that opens it. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="$data['title']" :glimpse="$data['message']">
    <x-letter.opening scene="door" ground="street">{{ $data['title'] }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}><strong>{{ translate('hi') }} <bdi>{{ $data['name'] }}</bdi></strong></p>
        <p {{ LetterLook::of(part: 'text') }}>{{ $data['message'] }}</p>
        <x-letter.press :href="$data['resetRoute']">{{ translate('reset_password') }}</x-letter.press>
        <x-letter.shop-address/>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
