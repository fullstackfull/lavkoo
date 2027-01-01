@use('App\Services\Odoo\Taxes\TaxWords')
<form method="POST" action="{{ route('admin.accounting.odoo.taxes.who.registration', $of) }}">
    @csrf
    <input type="hidden" name="party" value="{{ $party }}">
    <div class="k-fields">
        @if ($parties)
            <x-k.field :label="translate('tax_company_name')" :for="$id . '-party'" required><select class="form-select" id="{{ $id }}-party" name="party_id">@foreach ($parties as $number => $name)<option value="{{ $number }}">{{ $name }}</option>@endforeach</select></x-k.field>
        @else
            <x-k.field :label="translate('tax_seller_number')" :for="$id . '-party'" required><input class="form-control" type="number" min="1" id="{{ $id }}-party" name="party_id" required></x-k.field>
        @endif
        @if ($asksCountry)<x-k.field :label="translate('tax_registered_for_the_tax_of')" :for="$id . '-country'" :hint="translate('tax_country_code_help')"><input class="form-control" id="{{ $id }}-country" name="registered_for" dir="ltr" maxlength="2" pattern="[A-Z]{2}" value="{{ $country }}"></x-k.field>@endif
        <x-k.field :label="translate('tax_state')" :for="$id . '-state'" required><select class="form-select" id="{{ $id }}-state" name="state">@foreach (\App\Enums\Odoo\TaxRegistrationState::cases() as $state)<option value="{{ $state->value }}">{{ TaxWords::say('tax_registration_' . $state->value) }}</option>@endforeach</select></x-k.field>
        <x-k.field :label="translate('tax_registration_number')" :for="$id . '-number'" :hint="translate('tax_registration_number_help')"><input class="form-control" id="{{ $id }}-number" name="number" dir="ltr" autocomplete="off" maxlength="64"></x-k.field>
        <x-k.field :label="translate('tax_first_day')" :for="$id . '-begins'" required><input class="form-control" type="date" id="{{ $id }}-begins" name="begins_on" required></x-k.field>
        <x-k.field :label="translate('tax_last_day')" :for="$id . '-ends'"><input class="form-control" type="date" id="{{ $id }}-ends" name="ends_on"></x-k.field>
        <x-k.field :label="translate('tax_evidence')" :for="$id . '-evidence'"><input class="form-control" id="{{ $id }}-evidence" name="evidence" maxlength="500"></x-k.field>
    </div>
    <button class="k-btn k-btn--primary" type="submit">{{ translate('tax_add_registration') }}</button>
</form>
