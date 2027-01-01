@php($here = $scope === null ? [] : ['scope' => $scope->id])
<x-k.way :label="translate('documents_and_matching')">
    <x-k.way-to :href="route('admin.accounting.odoo.matching.index', $here)" :open="Route::is('admin.accounting.odoo.matching.index', 'admin.accounting.odoo.matching.event')">{{ translate('odoo_matching_differences') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.matching.months', $here)" :open="Route::is('admin.accounting.odoo.matching.months*')">{{ translate('odoo_matching_months') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.matching.record', $here)" :open="Route::is('admin.accounting.odoo.matching.record')">{{ translate('odoo_matching_find_a_record') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.matching.rules', $here)" :open="Route::is('admin.accounting.odoo.matching.rules')">{{ translate('odoo_matching_rules') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.index')">{{ translate('the_connection') }}</x-k.way-to>
</x-k.way>
@if (count($companies) > 1 && $scope !== null)
    <nav class="k-match-companies" aria-label="{{ translate('odoo_matching_company') }}">
        @foreach ($companies as $number => $company)
            <a href="{{ route(Route::is('admin.accounting.odoo.matching.months*') ? 'admin.accounting.odoo.matching.months' : (Route::is('admin.accounting.odoo.matching.rules') ? 'admin.accounting.odoo.matching.rules' : 'admin.accounting.odoo.matching.index'), ['scope' => $number]) }}" @if ($number === $scope->id) aria-current="true" @endif><bdi>{{ $company }}</bdi></a>
        @endforeach
    </nav>
@endif
