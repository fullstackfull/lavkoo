{{-- What a contract allows. A list left empty is something the contract does not speak of, and it narrows nothing. $contract is a ContractFacts. --}}
@php
    use App\Enums\GlobalConstant;
    use App\Enums\Payments\PaymentChannel;
    use App\Services\Payments\Panel\WordsOfPaying;

    $terms = $contract->terms;
    $was = static fn (string $field, mixed $said): mixed => old("contract.$field", $said);
    $typed = static fn (string $field, array $said): string => old("contract.terms.$field", implode(' ', $said)) ?? '';
    $ticked = static fn (string $field, string $one, array $said): bool => in_array($one, old('_token') === null ? $said : (array) old("contract.terms.$field", []), true);
    $codes = array_values(array_unique([...array_keys($gateway->currencies ?? []), ...array_column($markets, 'currency'), ...array_keys($contract->currencies)]));
    $confirmed = $contract->confirmed();
@endphp
<div class="k-pay-chips" role="group" aria-label="{{ translate('shops_the_contract_allows') }}">
    <span>{{ translate('shops_the_contract_allows') }}</span>
    @foreach ($markets as $one)
        <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[terms][markets][]" value="{{ $one->key }}" @checked($ticked('markets', $one->key, $terms->markets))><span>{{ $one->name }}</span></label>
    @endforeach
    {{-- A shop this reader does not work in stays in the contract. --}}
    @foreach (array_diff($terms->markets, array_keys($markets)) as $hidden)<input type="hidden" name="contract[terms][markets][]" value="{{ $hidden }}">@endforeach
</div>
<div class="k-pay-chips" role="group" aria-label="{{ translate('channel') }}">
    <span>{{ translate('channel') }}</span>
    @foreach (PaymentChannel::cases() as $channel)
        <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[terms][channels][]" value="{{ $channel->value }}" @checked($ticked('channels', $channel->value, $terms->channels))><span>{{ WordsOfPaying::channel($channel->value) }}</span></label>
    @endforeach
</div>

<h3 class="k-contract__sub">{{ translate('money_the_contract_takes') }}</h3>
<div class="k-contract__money">
    @foreach ($codes as $code)
        @php($agreed = $contract->currencies[$code] ?? null)
        <fieldset>
            <legend><label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[currencies][{{ $code }}][on]" value="1" @checked(old('_token') === null ? $agreed !== null : old("contract.currencies.$code.on"))><span class="k-num">{{ $code }}</span></label></legend>
            <x-k.field :label="translate('least')" :for="'agreed-least-' . $code"><input class="form-control k-num" id="agreed-least-{{ $code }}" name="contract[currencies][{{ $code }}][minimum]" inputmode="decimal" dir="ltr" value="{{ $was("currencies.$code.minimum", $agreed['minimum'] ?? null) }}"></x-k.field>
            <x-k.field :label="translate('most')" :for="'agreed-most-' . $code"><input class="form-control k-num" id="agreed-most-{{ $code }}" name="contract[currencies][{{ $code }}][maximum]" inputmode="decimal" dir="ltr" value="{{ $was("currencies.$code.maximum", $agreed['maximum'] ?? null) }}"></x-k.field>
        </fieldset>
    @endforeach
</div>
<div class="k-pay-fields">
    <x-k.field :label="translate('who_at_the_provider_confirmed_this_money')" for="contract-by" :hint="translate('needed_as_soon_as_a_currency_is_chosen')"><input class="form-control" id="contract-by" name="contract[confirmed_by]" maxlength="120" value="{{ $was('confirmed_by', $confirmed['by']) }}"></x-k.field>
    <x-k.field :label="translate('on_which_day')" for="contract-on"><input class="form-control" type="date" id="contract-on" name="contract[confirmed_on]" max="{{ now()->toDateString() }}" value="{{ $was('confirmed_on', $confirmed['on']) }}"></x-k.field>
</div>

@if ($gateway->namesNoCurrency)
    <p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('this_gateway_never_names_a_currency_so_every_payment_waits_for_two_people') }}</span></p>
    @foreach (count($contract->currencies) === 1 ? array_keys($contract->currencies) : [] as $code)
        <label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[terms][silent_currencies][]" value="{{ $code }}" @checked($ticked('silent_currencies', $code, $terms->silentCurrencies))><span>{{ translate('take_the_currency_of_this_contract_as_the_one_the_gateway_means') }} <bdi class="k-num">{{ $code }}</bdi></span></label>
    @endforeach
@endif

<details class="k-account__keys" @if ($terms->orderCountries !== [] || $terms->domains !== [] || $terms->appIds !== [] || $terms->products !== []) open @endif>
    <summary>{{ translate('only_where_the_contract_says_more') }}</summary>
    <p class="k-pay-quiet">{{ translate('what_you_leave_empty_narrows_nothing') }}</p>
    <div class="k-pay-fields">
        <x-k.field :label="translate('countries_an_order_may_go_to')" for="contract-to" :hint="translate('two_letters_each_such_as_AE_SA')"><input class="form-control" id="contract-to" name="contract[terms][order_countries][]" maxlength="200" dir="ltr" value="{{ is_array($sent = old('contract.terms.order_countries')) ? implode(' ', $sent) : implode(' ', $terms->orderCountries) }}"></x-k.field>
        <x-k.field :label="translate('financing_products_in_the_contract')" for="contract-products" :hint="translate('by_the_names_the_provider_gives_them')"><input class="form-control" id="contract-products" name="contract[terms][products]" maxlength="1000" dir="ltr" value="{{ $typed('products', $terms->products) }}"></x-k.field>
        <x-k.field :label="translate('websites')" for="contract-domains"><input class="form-control" id="contract-domains" name="contract[terms][domains]" maxlength="1000" dir="ltr" value="{{ $typed('domains', $terms->domains) }}" placeholder="shop.example"></x-k.field>
        <x-k.field :label="translate('ids_of_the_apps')" for="contract-apps"><input class="form-control" id="contract-apps" name="contract[terms][app_ids]" maxlength="1000" dir="ltr" value="{{ $typed('app_ids', $terms->appIds) }}"></x-k.field>
    </div>
    <div class="k-pay-chips" role="group" aria-label="{{ translate('currency_a_price_is_shown_in') }}">
        <span>{{ translate('currency_a_price_is_shown_in') }}</span>
        @foreach ($codes as $code)<label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[terms][display_currencies][]" value="{{ $code }}" @checked($ticked('display_currencies', $code, $terms->displayCurrencies))><span class="k-num">{{ $code }}</span></label>@endforeach
    </div>
    <div class="k-pay-chips" role="group" aria-label="{{ translate('languages') }}">
        <span>{{ translate('languages') }}</span>
        @foreach (['ar' => translate('Arabic'), 'en' => translate('english')] as $code => $name)<label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="contract[terms][languages][]" value="{{ $code }}" @checked($ticked('languages', $code, $terms->languages))><span>{{ $name }}</span></label>@endforeach
    </div>
</details>
