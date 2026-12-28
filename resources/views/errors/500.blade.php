@use('App\Services\Storefront\LonePage')
{{-- Our own fault, said as such. Nothing here may need what has just failed. --}}
@php
    LonePage::speak();
    $again = request()->isMethod('GET') ? request()->fullUrl() : (LonePage::before() ?? LonePage::home());
@endphp
<x-lk.lone :title="translate('We_are_sorry_server_is_not_responding')" :heading="translate('something_broke_on_our_side')" scene="rings_apart" shape="halves" code="500">
    <p>{{ translate('it_is_not_your_doing_try_again_in_a_moment') }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="$again" icon="refresh">{{ translate('try_once_more') }}</x-lk.button>
        <x-lk.button kind="line" :href="LonePage::home()">{{ translate('home') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
