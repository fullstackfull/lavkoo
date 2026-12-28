@use('App\Services\Storefront\LonePage')
{{-- The whole shop is stopped for a moment: night, and a candle that is lit again soon. --}}
@php
    LonePage::speak();
    $again = request()->isMethod('GET') ? request()->fullUrl() : (LonePage::before() ?? LonePage::home());
@endphp
<x-lk.lone :title="translate('site_under_maintenance')" :heading="translate('closed_for_a_moment')" scene="candle_out" shape="arch" code="503" night>
    <p>{{ translate('the_store_is_under_a_short_maintenance_break_and_will_be_back_within_minutes') }}</p>
    <x-slot:do>
        <x-lk.button kind="main" :href="$again" icon="refresh">{{ translate('try_once_more') }}</x-lk.button>
    </x-slot:do>
</x-lk.lone>
