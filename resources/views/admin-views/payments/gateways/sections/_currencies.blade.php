@if ($assignments === [])
    @include('admin-views.payments.gateways.sections._no-markets')
@else
    <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'currencies']) }}" method="post" class="k-pane k-sheet" data-k-save-bar>
        @csrf
        <x-k.part :title="translate('gateway_section_currencies')" :lead="translate('an_empty_limit_is_no_limit')">
            <div class="k-pay-rows">
                @foreach ($assignments as $key => $tie)
                    @php($known = $gateway->currencies[$tie['currency']] ?? null)
                    @php($places = $known['places'] ?? \App\Services\Payments\CurrencyMinorUnit::places(currencyCode: $tie['currency']))
                    @php($n = $loop->index)
                    <fieldset class="k-pay-row">
                        @include('admin-views.payments.gateways.sections._tie')
                        <x-k.field :label="translate('least')" for="least-{{ $n }}"><input class="form-control k-num" id="least-{{ $n }}" name="rows[{{ $key }}][min]" inputmode="decimal" dir="ltr" value="{{ old("rows.$key.min", $tie['min']) }}" placeholder="{{ number_format(0, $places, '.', '') }}"></x-k.field>
                        <x-k.field :label="translate('most')" for="most-{{ $n }}"><input class="form-control k-num" id="most-{{ $n }}" name="rows[{{ $key }}][max]" inputmode="decimal" dir="ltr" value="{{ old("rows.$key.max", $tie['max']) }}"></x-k.field>
                        <x-k.field :label="translate('from_day')" for="from-{{ $n }}"><input class="form-control" type="date" id="from-{{ $n }}" name="rows[{{ $key }}][from]" value="{{ $tie['from'] }}"></x-k.field>
                        <x-k.field :label="translate('until_day')" for="until-{{ $n }}"><input class="form-control" type="date" id="until-{{ $n }}" name="rows[{{ $key }}][until]" value="{{ $tie['until'] }}"></x-k.field>
                        <x-k.field :label="translate('priority')" for="priority-{{ $n }}" :help="translate('where_two_accounts_fit_the_smaller_number_is_taken')"><input class="form-control k-num" type="number" min="1" max="999" id="priority-{{ $n }}" name="rows[{{ $key }}][priority]" value="{{ $tie['priority'] }}" required></x-k.field>
                        <x-k.field :label="translate('state')" for="on-{{ $n }}">
                            <select class="form-select" id="on-{{ $n }}" name="rows[{{ $key }}][on]"><option value="1">{{ translate('it_is_on') }}</option><option value="0" @selected(!$tie['on'])>{{ translate('it_is_off') }}</option></select>
                        </x-k.field>
                        <details class="k-account__keys k-pay-row__more" @if ($tie['countries'] !== [] || $tie['products'] !== [] || $tie['closed'] !== []) open @endif>
                            <summary>{{ translate('which_orders_it_takes') }}</summary>
                            <div class="k-pay-fields">
                                <x-k.field :label="translate('countries_an_order_may_go_to')" for="to-{{ $n }}" :hint="translate('two_letters_each_such_as_AE_SA')"><input class="form-control" id="to-{{ $n }}" name="rows[{{ $key }}][countries]" maxlength="400" dir="ltr" value="{{ old("rows.$key.countries", implode(' ', $tie['countries'])) }}"></x-k.field>
                                <x-k.field :label="translate('financing_products_in_the_contract')" for="plans-{{ $n }}" :hint="translate('by_the_names_the_provider_gives_them')"><input class="form-control" id="plans-{{ $n }}" name="rows[{{ $key }}][products]" maxlength="1000" dir="ltr" value="{{ old("rows.$key.products", implode(' ', $tie['products'])) }}"></x-k.field>
                                <x-k.field :label="translate('categories_it_does_not_take')" for="closed-{{ $n }}">
                                    <input type="hidden" name="rows[{{ $key }}][closed][]" value="">
                                    <select class="form-select" id="closed-{{ $n }}" name="rows[{{ $key }}][closed][]" multiple size="4">@foreach ($categories as $id => $name)<option value="{{ $id }}" @selected(in_array($id, $tie['closed'], true))>{{ $name }}</option>@endforeach</select>
                                </x-k.field>
                            </div>
                        </details>
                        <p class="k-pay-row__fact">{{ translate('decimals') }}: <b class="k-num">{{ $places }}</b>@if (($known['step'] ?? 1) > 1)<span> {{ translate('smallest_step') }}: <bdi class="k-num">{{ number_format($known['step'] / 10 ** $places, $places, '.', '') }} {{ $tie['currency'] }}</bdi></span>@endif @if ($gateway->currencies === null)<span>{{ translate('the_provider_names_no_list_of_currencies') }}</span>@endif</p>
                    </fieldset>
                @endforeach
            </div>
        </x-k.part>
        @include('admin-views.payments.gateways._keep')
    </form>

    @php($more = array_keys($gateway->currencies ?? []))
    @if (count($more) > 1 && \App\Services\Payments\Panel\PaymentPanelPermissionService::can(permission: \App\Services\Payments\Panel\PaymentPanelPermissionService::APPROVE_LINKS))
        <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'another-currency']) }}" method="post" class="k-pane k-pay-more">
            @csrf
            <h2>{{ translate('one_more_currency_in_a_market') }}</h2>
            <x-k.field :label="translate('merchant_account')" for="more-account"><select class="form-select" id="more-account" name="rows[account]">@foreach ($accounts as $id => $account)<option value="{{ $id }}">{{ $account->label }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('market')" for="more-market"><select class="form-select" id="more-market" name="rows[market]">@foreach ($markets as $market)<option value="{{ $market->key }}">{{ $market->name }}</option>@endforeach</select></x-k.field>
            <x-k.field :label="translate('currency')" for="more-currency"><select class="form-select" id="more-currency" name="rows[currency]">@foreach ($more as $currency)<option>{{ $currency }}</option>@endforeach</select></x-k.field>
            <x-k.button type="submit">{{ translate('add_to_the_draft') }}</x-k.button>
        </form>
    @endif
@endif
