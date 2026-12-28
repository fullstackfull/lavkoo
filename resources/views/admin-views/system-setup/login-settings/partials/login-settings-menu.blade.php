<x-k.way>
    <x-k.way-to :href="route('admin.system-setup.login-settings.customer-login-setup')" :open="Request::is('admin/system-setup/login-settings/customer-login-setup')">{{ translate('Customer_Login') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.login-settings.otp-setup')" :open="Request::is('admin/system-setup/login-settings/otp-setup')">{{ translate('OTP_&_Login_Attempts') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.login-settings.login-url-setup')" :open="Request::is('admin/system-setup/login-settings/login-url-setup')">{{ translate('login_Url') }}</x-k.way-to>
</x-k.way>

