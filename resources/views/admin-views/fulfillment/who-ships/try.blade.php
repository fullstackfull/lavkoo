@extends('layouts.admin.app')

@section('title', translate('try_an_order'))

@php
    use App\Enums\Fulfillment\HowItIsPaid;
    use App\Enums\Fulfillment\ParcelJob;
    use App\Enums\Fulfillment\RuleFact;
    use App\Services\Fulfillment\Centre\NameOfACountry;
    use App\Services\Fulfillment\Centre\ChoicesOfAFact;
    use App\Services\Storefront\ProductCountry;

    $of = static fn (string $name, mixed $else = ''): mixed => $typed[$name] ?? $else;
    $choices = app(ChoicesOfAFact::class);
    $find = static fn (RuleFact $fact): string => route('admin.fulfillment-providers.who-ships.rules.choices', ['fact' => $fact->value]);
    $answer = $tried?->answer;
    $money = static fn (?string $amount, ?string $currency): string => $amount === null ? translate('not_known') : amountWithCode(amount: $amount, currencyCode: $currency);
@endphp

@section('content')
    <x-k.area name="dispatch" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('try_an_order')" :subtitle="translate('try_an_order_subtitle')" :back="route('admin.fulfillment-providers.who-ships.rules')" :back-label="translate('rules_of_shipping')" />

        <div class="k-trial">
            <form method="GET" class="k-pane k-trial__asks">
                <fieldset>
                    <legend>{{ translate('the_parcel') }}</legend>
                    <div class="k-segments" data-k-segments>@foreach (ParcelJob::cases() as $job)<label><input type="radio" name="job" value="{{ $job->value }}" @checked($of('job', 'deliver') === $job->value)>{{ translate($job->labelKey()) }}</label>@endforeach</div>
                    <div class="k-fields">
                        <x-k.field :label="translate('shop_of_the_account')" for="t-market"><select class="form-select" id="t-market" name="market">@foreach (ProductCountry::offered() as $market)<option value="{{ $market }}" @selected($of('market') === $market)>{{ ProductCountry::label(country: $market) }}</option>@endforeach</select></x-k.field>
                        <x-k.field class="k-trial__brought" :label="translate('who_delivered_it')" for="t-brought" :hint="translate('goods_go_back_with_it_where_no_rule_speaks')"><select class="form-select" id="t-brought" name="brought_by"><option value="">{{ translate('not_known') }}</option>@foreach ($accounts as $value => $label)<option value="{{ $value }}" @selected($of('brought_by') === $value)>{{ $label }}</option>@endforeach</select></x-k.field>
                        @foreach (['from' => 'the_goods_leave_from', 'to' => 'the_parcel_goes_to'] as $end => $word)
                            <x-k.field :label="translate($word)" :for="'t-' . $end"><select class="form-select js-select2-custom" id="t-{{ $end }}" name="{{ $end }}"><option value="">{{ translate('not_known') }}</option>@foreach (NameOfACountry::all() as $country => $label)<option value="{{ $country }}" @selected($of($end) === $country)>{{ $label }}</option>@endforeach</select></x-k.field>
                        @endforeach
                        @foreach (['city' => RuleFact::City, 'product' => RuleFact::Product] as $name => $fact)
                            <x-k.field :label="translate($fact->labelKey())" :for="'t-' . $name">
                                <div class="k-tokens k-tokens--one" data-k-tokens="{{ $find($fact) }}" data-name="{{ $name }}" data-one data-none="{{ translate('nothing_by_this_name') }}" data-away="{{ translate('take_away') }}">
                                    <ul>@if ($of($name) !== '')<li><input type="hidden" name="{{ $name }}" value="{{ $of($name) }}"><span>{{ $choices->named($fact, [(string) $of($name)])[(string) $of($name)] }}</span></li>@endif</ul>
                                    <input class="form-control" type="text" autocomplete="off" id="t-{{ $name }}" placeholder="{{ translate('find_by_name') }}">
                                </div>
                            </x-k.field>
                        @endforeach
                        <x-k.field :label="translate('goods_lie_with')" for="t-held"><select class="form-select" id="t-held" name="held_by"><option value="">{{ translate('a_place_of_the_shop') }}</option>@foreach ($accounts as $value => $label)@if (str_ends_with($value, '|'))<option value="{{ rtrim($value, '|') }}" @selected($of('held_by') === rtrim($value, '|'))>{{ $label }}</option>@endif @endforeach</select></x-k.field>
                        <x-k.field :label="translate('quantity')" for="t-quantity"><input class="form-control" type="number" min="1" id="t-quantity" name="quantity" value="{{ $of('quantity', 1) }}"></x-k.field>
                        <x-k.field :label="translate('weight_of_a_piece_in_grams')" for="t-weight"><input class="form-control" type="number" min="1" id="t-weight" name="weight" value="{{ $of('weight') }}"></x-k.field>
                        <x-k.field :label="translate('value_of_the_goods')" for="t-value"><input class="form-control" type="number" min="0" step="0.001" id="t-value" name="value" value="{{ $of('value') }}"></x-k.field>
                        <x-k.field :label="translate('currency')" for="t-currency"><input class="form-control" dir="ltr" maxlength="3" id="t-currency" name="currency" value="{{ $of('currency') }}"></x-k.field>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>{{ translate('payment') }}</legend>
                    <div class="k-fields">
                        <x-k.field :label="translate('how_is_it_paid')" for="t-paid"><select class="form-select" id="t-paid" name="paid">@foreach (HowItIsPaid::cases() as $how)<option value="{{ $how->value }}" @selected($of('paid') === $how->value)>{{ translate($how->labelKey()) }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('cash_at_the_door')" for="t-cash"><input class="form-control" type="number" min="0" step="0.001" id="t-cash" name="cash" value="{{ $of('cash') }}"></x-k.field>
                        <x-k.field :label="translate('the_customer_pays_for_delivery')" for="t-pays"><input class="form-control" type="number" min="0" step="0.001" id="t-pays" name="customer_pays" value="{{ $of('customer_pays') }}"></x-k.field>
                        <x-k.field :label="translate('speed_of_delivery')" for="t-speed"><select class="form-select" id="t-speed" name="speed"><option value="">{{ translate('not_known') }}</option>@foreach (['normal', 'fast', 'scheduled'] as $speed)<option value="{{ $speed }}" @selected($of('speed') === $speed)>{{ translate('speed_' . $speed) }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('a_company_chosen_by_hand')" for="t-choice"><select class="form-select" id="t-choice" name="choice"><option value="">{{ translate('nobody_the_rules_choose') }}</option>@foreach ($accounts as $value => $label)<option value="{{ $value }}" @selected($of('choice') === $value)>{{ $label }}</option>@endforeach</select></x-k.field>
                    </div>
                </fieldset>
                <x-k.button variant="primary" type="submit">{{ translate('who_would_ship_it') }}</x-k.button>
            </form>

            <div class="k-trial__says" aria-live="polite">
                @if ($answer === null)
                    <x-k.empty icon="truck" :title="translate('fill_in_what_you_know')" :text="translate('what_is_empty_stays_unknown')" />
                @else
                    <section class="k-pane k-night k-stage k-verdict">
                        @include('admin-views.fulfillment.partials._rings', ['joined' => $answer->isChosen()])
                        <div>
                            <h2>{{ $answer->isChosen() ? $answer->chosen->name : translate($answer->outcome->labelKey()) }}</h2>
                            @if ($answer->isChosen())
                                <p>{{ sideBySide([translate($answer->chosen->role->labelKey()), $answer->chosen->booking ? translate($answer->chosen->booking->labelKey()) : null]) }}</p>
                                @if ($answer->chosen->ruleTitle)<p>{{ translate('by_the_rule') }}: {{ $answer->chosen->ruleTitle }}</p>@endif
                            @endif
                            @foreach ($answer->reasons as $reason)<p>{{ $reason->text() }}</p>@if ($reason->repair())<p class="k-verdict__repair">{{ $reason->repair() }}</p>@endif
                            @endforeach
                        </div>
                        <dl>
                            <div><dt>{{ translate('the_customer_pays_for_delivery') }}</dt><dd class="k-num">{{ $money($tried->customerPays, $tried->parcel->currency) }}</dd></div>
                            @if ($mayReadCosts)<div><dt>{{ translate('the_company_costs') }}</dt><dd class="k-num">{{ $tried->carrierCost === null ? translate('not_known') : amountWithCode(amount: $tried->carrierCost->amount, currencyCode: $tried->carrierCost->currency) }}</dd></div>
                            <div><dt>{{ translate('cash_that_is_left') }}</dt><dd class="k-num">{{ $money($tried->netCash, $tried->parcel->payment->cashCurrency) }}</dd></div>@endif
                        </dl>
                    </section>
                    @if ($mayReadCosts && $tried->carrierCost)<section class="k-pane k-stood"><h2 class="k-title">{{ translate('how_the_price_of_the_contract_is_made') }}</h2>@include('admin-views.fulfillment.who-ships._contract-price', ['price' => $tried->carrierCost])</section>@endif
                    @foreach ($mayReadCosts ? $tried->open : [] as $reason)<p class="k-held"><x-k.icon name="alert" :size="18" /><span>{{ $reason->text() }} {{ $reason->repair() }}</span></p>@endforeach
                    @if ($answer->candidates !== [])
                        <section class="k-pane k-stood"><h2 class="k-title">{{ translate('who_may') }}</h2>
                            <ol>@foreach ($answer->candidates as $one)<li><b>{{ $one->name }}</b>@if ($mayReadCosts)<span class="k-num">{{ $one->price === null ? translate('not_known') : amountWithCode(amount: $one->price->amount, currencyCode: $one->price->currency) }}</span>@endif @if ($one->ruleTitle)<small>{{ $one->ruleTitle }}</small>@endif</li>@endforeach</ol></section>
                    @endif
                    @if ($answer->leftOut !== [])
                        <section class="k-pane k-stood k-stood--out"><h2 class="k-title">{{ translate('who_was_left_out_and_why') }}</h2>
                            <ul>@foreach ($answer->leftOut as $one)<li><b>{{ $one->name }}</b><div>@foreach ($one->reasons as $reason)<p>{{ $reason->text() }}</p>@if ($reason->repair())<small>{{ $reason->repair() }}</small>@endif
                            @endforeach</div></li>@endforeach</ul></section>
                    @endif
                @endif
            </div>
        </div>
    </div>
@endsection
