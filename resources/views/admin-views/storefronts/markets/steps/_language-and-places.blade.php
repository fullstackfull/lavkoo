@use('App\Enums\Markets\CustomerEmail')
<x-k.part :title="translate('market_step_language_and_places')">
    @include('admin-views.storefronts.markets.partials._phone', ['market' => $setup['market']])
    <form method="POST" action="{{ route('admin.storefronts.markets.update', $code) }}">@csrf
        <input type="hidden" name="parts[]" value="language_and_places">
        <fieldset @disabled(!$mayDescribe)>
            @include('admin-views.storefronts.markets.partials._places-fields', [
                'market' => $setup['market'],
                'isShipped' => $setup['is_shipped'],
                'isOfTheCountry' => ($setup['market']['country'] ?? $code) === $code,
            ])
            @if ($mayDescribe)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
<x-k.part :title="translate('email_of_the_customer')" :lead="translate('it_is_asked_for_before_an_order_is_placed_or_a_payment_is_started')">
    <form method="POST" action="{{ route('admin.storefronts.markets.customer-email', $code) }}" data-move="customer-email">@csrf
        <fieldset @disabled(!$mayDescribe)>
            <div class="k-askings">
                <x-k.field :label="translate('is_it_required')" name="customer_email">
                    <select class="form-select" id="customer_email" name="customer_email">
                        <option value="">{{ translate('not_decided_and_asked_for_as_before') }}</option>
                        @foreach (CustomerEmail::cases() as $rule)
                            <option value="{{ $rule->value }}" @selected($customerEmail === $rule)>{{ $rule->label() }}</option>
                        @endforeach
                    </select>
                </x-k.field>
            </div>
            @if ($mayDescribe)
                <x-k.button type="submit" variant="primary">{{ translate('save') }}</x-k.button>
            @endif
        </fieldset>
    </form>
</x-k.part>
