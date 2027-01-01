@use('App\Services\Odoo\Taxes\TaxWords')
{{-- The options of one answer, each with what it means. An offer is chosen beforehand and is no answer until a person saves it. --}}
<fieldset class="k-tax-options">
    <legend class="visually-hidden">{{ translate('tax_who_pays_here') }}</legend>
    @foreach ($options as $option)
        <div><label><input class="form-check-input" type="radio" name="answer" value="{{ $option }}" required @checked(($standing ?? $offered) === $option)> <b>{{ TaxWords::say('tax_seat_' . $option) }}</b>@if ($standing === null && $offered === $option) <x-k.badge tone="info">{{ translate('tax_offered_not_saved') }}</x-k.badge>@endif <small>{{ TaxWords::say($means . $option . '_means') }}</small></label></div>
    @endforeach
</fieldset>
