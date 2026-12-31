@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')

<form action="{{route('admin.business-settings.shipping-method.index')}}" method="post" class="k-pane k-sheet k-new-way form-advance-validation  form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-bench>
    @csrf
    <x-k.part :title="translate('a_new_way_of_sending')" :lead="translate('customers_read_these_three_when_they_choose_how_their_order_is_sent')">
        @if ($marketsToChooseFrom !== [])
            <x-k.field :label="translate('market')" for="storefront_country" name="storefront_country" class="k-new-way__market" :hint="translate('a_shipping_method_belongs_to_one_market_and_its_cost_is_typed_in_the_currency_of_that_market')" :error="$errors->first('storefront_country')">
                <select class="form-select" id="storefront_country" name="storefront_country">
                    @unless ($newMarkets->marketOfWhoWorksForNoOther())
                        <option value="" data-k-currency="{{ getCurrencySymbol(type: 'default') }}">{{ StorefrontChoice::nameOf(country: StorefrontResolver::fromConfig()->defaultCountry()) }}</option>
                    @endunless
                    @foreach ($marketsToChooseFrom as $code => $name)
                        <option value="{{ $code }}" data-k-currency="{{ StorefrontResolver::fromConfig()->currencyOf($code) }}" @selected(old('storefront_country') === $code)>{{ $name }}</option>
                    @endforeach
                </select>
                <x-k.choose for="storefront_country" :label="translate('market')" look="words">
                    @unless ($newMarkets->marketOfWhoWorksForNoOther())
                        <x-k.choice value="">{{ StorefrontChoice::nameOf(country: StorefrontResolver::fromConfig()->defaultCountry()) }}</x-k.choice>
                    @endunless
                    @foreach ($marketsToChooseFrom as $code => $name)
                        <x-k.choice :value="$code">{{ $name }}</x-k.choice>
                    @endforeach
                </x-k.choose>
            </x-k.field>
        @endif

        @component('admin-views.shipping-method.partials._on-the-road')
            @slot('door')
                <x-k.field :label="translate('Title')" for="way-title" :hint="translate('Ex') . ': ' . translate('home_delivery')" :error="$errors->first('title')" required>
                    <input type="text" name="title" id="way-title" class="form-control" dir="auto" maxlength="200" value="{{ old('title') }}" data-required-msg="{{ translate('title_is_required') }}" required>
                </x-k.field>
            @endslot
            @slot('road')
                <x-k.field :label="translate('Shipping_Duration')" for="way-duration" :hint="translate('Ex') . ': ' . translate('4_to_6_days')" :error="$errors->first('duration')" required>
                    <input type="text" class="form-control" name="duration" id="way-duration" dir="auto" value="{{ old('duration') }}" data-required-msg="{{ translate('shipping_duration_is_required') }}" required>
                </x-k.field>
            @endslot
            @slot('sign')
                <x-k.field :label="translate('Shipping_Cost')" for="way-cost" :hint="translate('zero_means_the_customer_pays_nothing_for_it')" :error="$errors->first('cost')" required>
                    <span class="k-unit">
                        <input type="number" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}" max="1000000" name="cost" id="way-cost" class="form-control" value="{{ old('cost') }}" data-required-msg="{{ translate('shipping_cost_is_required') }}" required="">
                        <span class="k-unit__of" data-k-unit-of-market>{{ getCurrencySymbol(type: 'default') }}</span>
                    </span>
                </x-k.field>
            @endslot
        @endcomponent
        <x-k.in-other-languages :of="null" :fields="['title' => translate('Title'), 'duration' => translate('Shipping_Duration')]" :most="100" />
        @include('admin-views.shipping-method.partials._carried-by', ['method' => null])
    </x-k.part>
    <x-k.save :making="true">
        <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
        <x-k.button type="submit" variant="primary">{{ translate('add_the_way') }}</x-k.button>
    </x-k.save>
</form>
