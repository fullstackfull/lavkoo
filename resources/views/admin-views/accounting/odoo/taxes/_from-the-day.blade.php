<div class="k-tax-from">
    <x-k.field :label="translate('tax_from_the_day')" :for="$id" required><input class="form-control" type="date" id="{{ $id }}" name="begins_on" value="{{ $day }}" required></x-k.field>
    <x-k.field :label="translate('tax_why')" :for="$id . '-why'"><input class="form-control" id="{{ $id }}-why" name="because" maxlength="500"></x-k.field>
    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
</div>
