<x-letter :title="translate('test_Mail') . ' - ' . translate('mail_configuration_check')">
    <div class="lk-mail-body">
        <x-letter.opening icon="test">{{ translate('test_Mail') }} - {{ translate('Mail_Configuration_Check') }}</x-letter.opening>
        <p>{{ translate('dear') }} {{ translate('Sir') }}/{{ translate('Mam') }}</p>
        <p>{{ translate('this_is_a_test_email_to_confirm_that_mail_configuration_is_working_correctly.') }} {{ translate('if_you_received_this_message,_it_means_everything_is_set_up_properly.') }}</p>
        <p>{{ translate('thank_you') }}</p>
        <p>{{ translate('best_regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
