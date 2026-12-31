{{-- What a price of delivery is made of. $method: the one that is changed, or none for a new one. --}}
<x-k.field :label="translate('the_name_the_customer_reads')" for="k-way-title" :hint="translate('for_example_fast_delivery')" required>
    <input type="text" name="title" id="k-way-title" value="{{ old('title', $method['title'] ?? '') }}" class="form-control" maxlength="200" dir="auto" required>
</x-k.field>
<x-k.field :label="translate('how_long_it_takes')" for="k-way-duration" required>
    <input type="text" name="duration" id="k-way-duration" value="{{ old('duration', $method['duration'] ?? '') }}" class="form-control" placeholder="{{ translate('ex') . ': ' . translate('4_to_6_days') }}" dir="auto" required>
</x-k.field>
<x-k.field :label="translate('what_the_customer_pays_for_it')" for="k-way-cost" required>
    <span class="k-draw__money">
        <input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" max="1000000" name="cost" id="k-way-cost" value="{{ old('cost', isset($method) ? usdToDefaultCurrencyForEditing(amount: $method['cost']) : '') }}" class="form-control" placeholder="{{ translate('ex') . ': ' . usdToDefaultCurrency('10') }}" inputmode="decimal" required>
        <span>{{ getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default')) }}</span>
    </span>
</x-k.field>
<x-k.in-other-languages :of="$method ?? null" :fields="['title' => translate('the_name_the_customer_reads'), 'duration' => translate('how_long_it_takes')]" :most="100" />
