@use('App\Services\Storefront\LonePage')
{{-- Every refusal of its hundred that has no page of its own. --}}
@php
    LonePage::speak();
@endphp
<x-lk.lone :title="translate('something_broke_on_our_side')" scene="rings_apart" shape="halves" :code="$exception->getStatusCode()">
    <p>{{ translate('it_is_not_your_doing_try_again_in_a_moment') }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
