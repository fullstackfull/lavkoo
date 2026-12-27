<x-letter :title="translate('Maintenance_Mode_start')">
    <div class="lk-mail-body">
        <x-letter.opening icon="paused">{{ translate('Our_maintenance_mode_is_start') }}</x-letter.opening>
        <p>{{ translate('hi') }} {{ $data['user_name'] }}</p>
        <p>{{ translate('we_are_currently_undergoing_maintenance') }} {{ translate('please_check_back_later.') }}</p>
        <p>{{ translate('please_contact_us_for_any_queries,_we_are_always_happy_to_help') }}.</p>
        <p>{{ translate('best_regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
