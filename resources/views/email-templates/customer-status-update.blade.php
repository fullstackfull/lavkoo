<x-letter :title="$data['title']">
    <div class="lk-mail-body">
        <x-letter.opening :icon="$data['status'] == '0' ? 'denied' : 'approved'">{{ $data['title'] }}</x-letter.opening>
        <p>{{ translate('hi') }} {{ $data['name'] }}</p>
        <p>{{ $data['message'] }}</p>
        @if($data['status'] == 0)
            <x-letter.shop-address/>
        @elseif($data['status'] == 1)
            <p class="lk-mail-quiet">{{ translate('Click_here_to_login_to_your_account') }}</p>
            <div class="lk-mail-link" dir="ltr"><a href="{{ url('/') }}" target="_blank">{{ url('/') }}</a></div>
        @endif
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
