{{-- The tax on one kind of paper: none, or one of Odoo. --}}
<x-k.line :label="translate('odoo_choice_' . $paper . '_tax')" :for="$paper . '_tax'" :hint="translate('odoo_choice_' . $paper . '_tax_help')">
    <select class="k-select" id="{{ $paper }}_tax" name="{{ $paper }}_tax"><option value="">{{ translate('not_decided') }}</option>@foreach (['none' => 'odoo_choice_no_tax', 'number' => 'odoo_choice_this_tax'] as $choice => $word)<option value="{{ $choice }}" @selected(old($paper . '_tax', $values[$paper . '_tax']) === $choice)>{{ translate($word) }}</option>@endforeach</select>
</x-k.line>
<div data-k-when="{{ $paper }}_tax=number">
    <x-k.line :label="translate('number_of_the_tax_in_odoo')" :for="$paper . '_tax_id'">@include('admin-views.odoo.stock-and-orders._named', ['name' => $paper . '_tax_id', 'options' => $taxes, 'value' => $values[$paper . '_tax_id']])</x-k.line>
</div>
