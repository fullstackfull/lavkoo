<x-lk.empty scene="chat" :level="3" :title="translate('we_could_not_send_you_the_code')" :text="translate('write_to_us_and_we_send_you_the_file')">
    @if(auth('customer')->check())
        <x-lk.button kind="main" :href="route('account-tickets')">{{ translate('Open_Support_Ticket')}}</x-lk.button>
    @else
        <x-lk.button kind="main" :href="route('customer.auth.login')">{{ translate('Open_Support_Ticket')}}</x-lk.button>
    @endif
</x-lk.empty>
