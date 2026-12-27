<x-letter :title="$data['title']">
    <div class="lk-mail-body">
        <x-letter.opening icon="welcome">{{ $data['title'] }}</x-letter.opening>
        <p>{{ translate('hi') }} {{ $data['name'] }}</p>
        <p>{{ $data['message'] }}</p>
        <div class="lk-mail-action">
            <a href="{{ $data['resetRoute'] }}" target="_blank">{{ translate('reset_password') }}</a>
        </div>
        <x-letter.shop-address/>
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
