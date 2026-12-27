<x-letter :title="$data['title']">
    <div class="lk-mail-body">
        <x-letter.opening :icon="$data['status'] == 'denied' ? 'denied' : 'store'">{{ $data['title'] }}</x-letter.opening>
        <p>{{ translate('hi') }} {{ $data['name'] }}</p>
        <p>{{ $data['message'] }}</p>
        @if($data['status'] == 'pending')
            <x-letter.shop-address/>
        @elseif($data['status'] == 'approved')
            <p class="lk-mail-quiet">{{ translate('Click here to login to your account') }}</p>
            <div class="lk-mail-link" dir="ltr"><a href="{{ route('vendor.auth.login') }}" target="_blank">{{ url('vendor/auth/login') }}</a></div>
        @endif
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
