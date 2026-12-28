@use('App\Services\Storefront\LonePage')
{{-- Every refusal of its hundred that has no page of its own. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('this_did_not_work_as_asked')" scene="pin" shape="arch" :code="$exception->getStatusCode()">
    <p>{{ translate('the_page_could_not_be_opened_this_way') }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
        @if (LonePage::before())<x-lk.button kind="line" :href="LonePage::before()">{{ translate('back_to_the_page_before') }}</x-lk.button>@endif
    </x-slot:do>
</x-lk.lone>
