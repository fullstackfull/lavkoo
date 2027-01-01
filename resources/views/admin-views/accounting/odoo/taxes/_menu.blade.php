@php $of = array_filter(['entity' => $entity?->id]); @endphp
<x-k.way :label="translate('tax_of_odoo')">
    <x-k.way-to :href="route('admin.accounting.odoo.taxes.index', $of)" :open="Route::is('admin.accounting.odoo.taxes.index', 'admin.accounting.odoo.taxes.rule')">{{ translate('tax_file') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.taxes.who', array_filter(['country' => $country ?? $entity?->country]))" :open="Route::is('admin.accounting.odoo.taxes.who')">{{ translate('tax_who_sells_and_pays') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.taxes.sources', $of)" :open="Route::is('admin.accounting.odoo.taxes.sources')">{{ translate('tax_sources') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.taxes.report', $of)" :open="Route::is('admin.accounting.odoo.taxes.report')">{{ translate('tax_report_of_a_company') }}</x-k.way-to>
</x-k.way>
@isset($companies)
    @if ($companies->count() > 1)
        <x-k.tabs :items="$companies->map(fn ($company): array => ['label' => $company->legal_name . ' (' . $company->country . ')', 'href' => request()->fullUrlWithQuery(['entity' => $company->id]), 'active' => $company->id === $entity->id])->all()" />
    @endif
@endisset
