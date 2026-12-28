{{-- Goods that came in, written down: which goods, what they cost, where they came from; what they are worth together adds itself up while one writes. Expects $locations, $currencyCodes, $sourceTypes. --}}
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
<form method="POST" action="{{ route('admin.operational-costs.product-costs.store') }}" autocomplete="off" class="k-came-in" data-k-came-in>
    @csrf
    <p class="k-cost-help">{{ translate('record_a_purchase_cost_help') }}</p>
    @if ($errors->any())
        <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="18" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <fieldset>
        <legend>{{ translate('the_goods') }}</legend>
        <x-k.field class="is-wide k-came-in__find" :label="translate('find_a_product')" for="product-search">
            <input class="k-input" type="search" id="product-search" data-product-search data-url="{{ route('admin.operational-costs.product-costs.product-search') }}" data-nothing="{{ translate('no_product_matches') }}" placeholder="{{ translate('name_code_or_barcode') }}">
            <ul id="product-results" class="k-came-in__found" hidden></ul>
            <p class="k-came-in__chosen" id="product-chosen" aria-live="polite"></p>
        </x-k.field>
        <x-k.field :label="translate('product_id')" for="product_id" required :error="$errors->first('product_id')">
            <input class="k-input" type="number" min="1" step="1" id="product_id" name="product_id" value="{{ old('product_id') }}" required>
        </x-k.field>
        <x-k.field :label="translate('variant_key')" for="variant_key" :error="$errors->first('variant_key')">
            <input class="k-input" id="variant_key" name="variant_key" maxlength="191" value="{{ old('variant_key') }}" dir="auto">
        </x-k.field>
        <x-k.field class="is-wide" :label="translate('location')" for="location_id" required :error="$errors->first('location_id')">
            <select class="k-select" id="location_id" name="location_id" required>
                <option value="">{{ translate('choose') }}</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}" @selected((int) old('location_id') === (int) $location->id)>{{ $location->name }}</option>
                @endforeach
            </select>
        </x-k.field>
    </fieldset>
    <fieldset>
        <legend>{{ translate('what_they_cost') }}</legend>
        <x-k.field :label="translate('quantity')" for="quantity" required :error="$errors->first('quantity')">
            <input class="k-input" type="number" min="1" step="1" id="quantity" name="quantity" value="{{ old('quantity') }}" required>
        </x-k.field>
        <x-k.field :label="translate('unit_cost')" for="unit_cost" required :error="$errors->first('unit_cost')">
            <input class="k-input" type="number" min="0" step="any" id="unit_cost" name="unit_cost" value="{{ old('unit_cost') }}" required>
        </x-k.field>
        <x-k.field :label="translate('Currency')" for="currency" required :error="$errors->first('currency')">
            <input class="k-input" id="currency" name="currency" maxlength="8" value="{{ old('currency') }}" required list="currency-codes" dir="ltr">
            <datalist id="currency-codes">
                @foreach ($currencyCodes as $currencyCode)<option value="{{ $currencyCode }}"></option>@endforeach
            </datalist>
        </x-k.field>
        <x-k.field :label="translate('landed_cost_per_unit')" for="landed_unit_cost" :error="$errors->first('landed_unit_cost')">
            <input class="k-input" type="number" min="0" step="any" id="landed_unit_cost" name="landed_unit_cost" value="{{ old('landed_unit_cost') }}">
        </x-k.field>
        <p class="k-came-in__sum is-wide" data-k-sum hidden><span>{{ translate('comes_into_stock_at') }}</span><b class="k-num"></b></p>
    </fieldset>
    <fieldset>
        <legend>{{ translate('where_they_came_from') }}</legend>
        <x-k.field class="is-wide" :label="translate('source')" for="source_type" required :error="$errors->first('source_type')">
            <select class="k-select" id="source_type" name="source_type" required>
                @foreach ($sourceTypes as $sourceType)
                    <option value="{{ $sourceType }}" @selected(old('source_type') === $sourceType)>{{ CostLabels::of('layer_source', $sourceType) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field class="is-wide" :label="translate('received_on')" for="received_at" required :error="$errors->first('received_at')">
            <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('received_on')])<input type="date" id="received_at" name="received_at" value="{{ old('received_at', now()->toDateString()) }}" required></label>
        </x-k.field>
        <x-k.field class="is-wide" :label="translate('reference')" for="reference" required :help="translate('purchase_reference_help')" :error="$errors->first('reference')">
            <input class="k-input" id="reference" name="reference" maxlength="120" value="{{ old('reference') }}" required dir="auto">
        </x-k.field>
        <x-k.field class="is-wide" :label="translate('supplier')" for="supplier_name" :error="$errors->first('supplier_name')">
            <input class="k-input" id="supplier_name" name="supplier_name" maxlength="160" value="{{ old('supplier_name') }}" dir="auto">
        </x-k.field>
    </fieldset>
    <div class="k-came-in__do">
        @if ($errors->has('confirm_separate_purchase') || old('confirm_separate_purchase'))
            <label for="confirm_separate_purchase"><input class="form-check-input" type="checkbox" id="confirm_separate_purchase" name="confirm_separate_purchase" value="1" @checked(old('confirm_separate_purchase'))>{{ translate('this_is_a_separate_purchase') }}</label>
        @endif
        <button class="k-btn k-btn--primary" type="submit">{{ translate('record_purchase_cost') }}</button>
    </div>
</form>
