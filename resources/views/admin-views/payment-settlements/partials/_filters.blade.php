@php
    use App\Enums\Payments\PaymentMethodKind;
    use App\Services\Payments\Settlements\Panel\SettlementQuestion;

    $accounts = $choices->accounts();
    $companies = $choices->companies();
    $isAsked = $asked != new SettlementQuestion();
@endphp
<form class="k-settle__filters" method="GET" action="{{ $action }}" role="search" aria-label="{{ translate('Filter') }}">
    @isset($by)<input type="hidden" name="by" value="{{ $by }}">@endisset
    @isset($show)<input type="hidden" name="show" value="{{ $show }}">@endisset
    @isset($searchHint)<x-k.field class="is-search" :label="translate('search')" for="k-settle-search" :hint="$searchHint">
        <input class="form-control" type="search" id="k-settle-search" name="search" maxlength="191" value="{{ $asked->search }}">
    </x-k.field>@endisset
    @if (count($markets) > 1)
        <x-k.field :label="translate('market')" for="k-settle-market">
            <select class="form-select" id="k-settle-market" name="market">
                <option value="">{{ translate('all') }}</option>
                @foreach ($markets as $key => $name)<option value="{{ $key }}" @selected($asked->market === $key)>{{ $name }}</option>@endforeach
            </select>
        </x-k.field>
    @endif
    @if (count($companies) > 1)
        <x-k.field :label="translate('company')" for="k-settle-company">
            <select class="form-select" id="k-settle-company" name="company">
                <option value="">{{ translate('all') }}</option>
                @foreach ($companies as $id => $name)<option value="{{ $id }}" @selected($asked->company === $id)>{{ $name }}</option>@endforeach
            </select>
        </x-k.field>
    @endif
    <x-k.field :label="translate('gateway')" for="k-settle-gateway">
        <select class="form-select" id="k-settle-gateway" name="gateway">
            <option value="">{{ translate('all') }}</option>
            @foreach ($accounts->pluck('gateway')->unique() as $gateway)<option value="{{ $gateway }}" @selected($asked->gateway === $gateway)>{{ Str::headline($gateway) }}</option>@endforeach
        </select>
    </x-k.field>
    <x-k.field :label="translate('merchant_account')" for="k-settle-account">
        <select class="form-select" id="k-settle-account" name="account">
            <option value="">{{ translate('all') }}</option>
            @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected($asked->account === $account->id)>{{ $account->label }}</option>@endforeach
        </select>
    </x-k.field>
    <x-k.field :label="translate('currency')" for="k-settle-currency">
        <select class="form-select" id="k-settle-currency" name="currency">
            <option value="">{{ translate('all') }}</option>
            @foreach ($choices->currencies() as $currency)<option value="{{ $currency }}" @selected($asked->currency === $currency)>{{ $currency }}</option>@endforeach
        </select>
    </x-k.field>
    <x-k.field :label="translate('from')" for="k-settle-from"><input class="form-control" type="date" id="k-settle-from" name="from" value="{{ $asked->from }}"></x-k.field>
    <x-k.field :label="translate('to')" for="k-settle-until"><input class="form-control" type="date" id="k-settle-until" name="until" value="{{ $asked->until }}"></x-k.field>
    @if ($hasWays ?? false)
        <x-k.field :label="translate('way_of_paying')" for="k-settle-way">
            <select class="form-select" id="k-settle-way" name="way">
                <option value="">{{ translate('all') }}</option>
                @foreach (PaymentMethodKind::cases() as $way)<option value="{{ $way->value }}" @selected($asked->way === $way->value)>{{ translate('way_of_paying_' . $way->value) }}</option>@endforeach
            </select>
        </x-k.field>
        @if ($programmes = $choices->programmes())
            <x-k.field :label="translate('bank_or_lender')" for="k-settle-programme">
                <select class="form-select" id="k-settle-programme" name="programme">
                    <option value="">{{ translate('all') }}</option>
                    @foreach ($programmes as $programme)<option value="{{ $programme }}" @selected($asked->programme === $programme)>{{ Str::headline($programme) }}</option>@endforeach
                </select>
            </x-k.field>
        @endif
    @endif
    @if ($hasStates ?? false)
        <x-k.field :label="translate('state_of_the_money')" for="k-settle-state">
            <select class="form-select" id="k-settle-state" name="state">
                <option value="">{{ translate('all') }}</option>
                @foreach (SettlementQuestion::STATES as $state)<option value="{{ $state }}" @selected($asked->state === $state)>{{ translate('settlement_stands_' . $state) }}</option>@endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('kind_of_money')" for="k-settle-of">
            <select class="form-select" id="k-settle-of" name="of">
                <option value="">{{ translate('real_money') }}</option>
                <option value="test" @selected($asked->isOfATest)>{{ translate('payments_of_a_test') }}</option>
            </select>
        </x-k.field>
    @endif
    <div class="k-settle__ask">
        <button class="k-btn k-btn--primary" type="submit">{{ translate('apply') }}</button>
        @if ($isAsked)<a class="k-btn k-btn--ghost" href="{{ $action }}">{{ translate('clear') }}</a>@endif
    </div>
</form>
