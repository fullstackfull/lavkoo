<x-k.way>
    <x-k.way-to :href="route('admin.system-setup.login-settings.customer-login-setup')" :open="Request::is('admin/system-setup/login-settings/customer-login-setup')">{{ translate('ways_to_sign_in') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.login-settings.otp-setup')" :open="Request::is('admin/system-setup/login-settings/otp-setup')">{{ translate('wrong_tries_and_waiting') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.login-settings.login-url-setup')" :open="Request::is('admin/system-setup/login-settings/login-url-setup')">{{ translate('doors_of_the_house') }}</x-k.way-to>
</x-k.way>

