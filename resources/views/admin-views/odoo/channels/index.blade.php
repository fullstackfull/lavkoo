@php
    use App\Services\Odoo\Channels\InWords;
    use App\Services\Odoo\Channels\SourceKind;
    use App\Services\Odoo\Channels\Statements\StatementReader;
@endphp
@extends('layouts.admin.app')

@section('title', translate('what_the_channels_owe'))

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('what_the_channels_owe')" :subtitle="translate('from_each_statement_to_the_line_of_the_bank')">
            <x-slot:actions>
                @if ($readsTheBank)<x-k.button icon="bank" :href="route('admin.accounting.odoo.settlements.bank.index')">{{ translate('lines_of_the_bank') }}</x-k.button>@endif
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('add_a_source') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.engine._menu')

        <x-k.maker :open="$errors->any()">
            <form class="k-pane k-sheet k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.open') }}">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('name')" for="k-source-name" :error="$errors->first('name')" required>
                        <input class="form-control" type="text" id="k-source-name" name="name" maxlength="160" value="{{ old('name') }}" required>
                    </x-k.field>
                    <x-k.field :label="translate('kind_of_statement')" for="k-source-template" :error="$errors->first('template')" required>
                        <select class="form-select" id="k-source-template" name="template" required>
                            @foreach ($templates as $template)
                                <option value="{{ $template->key }}" @selected(old('template') === $template->key)>{{ $template->inWords() }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('account_of_the_channel')" for="k-source-account" :error="$errors->first('account_id')" :hint="translate('it_brings_its_country_and_company_with_it')">
                        <select class="form-select" id="k-source-account" name="account_id">
                            <option value="">{{ translate('none') }}</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected((int) old('account_id') === $account->id)>{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    @if (count($countries) === 1)
                        <input type="hidden" name="storefront_country" value="{{ $countries[0] }}">
                    @else
                        <x-k.field :label="translate('country')" for="k-source-country" :error="$errors->first('storefront_country')">
                            <select class="form-select" id="k-source-country" name="storefront_country">
                                <option value=""></option>
                                @foreach ($countries as $country)
                                    <option value="{{ $country }}" @selected(old('storefront_country') === $country)>{{ InWords::country($country) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    @endif
                    <x-k.field :label="translate('currency')" for="k-source-currency" :error="$errors->first('currency')" required>
                        <input class="form-control" type="text" id="k-source-currency" name="currency" maxlength="3" value="{{ old('currency') }}" dir="ltr" required>
                    </x-k.field>
                    <x-k.field :label="translate('it_pays_into')" for="k-source-bank" :error="$errors->first('bank_account_id')">
                        <select class="form-select" id="k-source-bank" name="bank_account_id">
                            <option value="">{{ translate('not_chosen_yet') }}</option>
                            @foreach ($bankAccounts as $account)
                                <option value="{{ $account->id }}" @selected((int) old('bank_account_id') === $account->id)>{{ $account->name }} {{ $account->ending }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('days_until_a_payout_arrives')" for="k-source-days" :error="$errors->first('days_to_arrive')">
                        <input class="form-control" type="number" min="0" max="120" id="k-source-days" name="days_to_arrive" value="{{ old('days_to_arrive') }}" dir="ltr">
                    </x-k.field>
                    <x-k.field :label="translate('how_it_writes_what_it_takes')" for="k-source-signs" :error="$errors->first('costs_are_written')">
                        <select class="form-select" id="k-source-signs" name="costs_are_written">
                            <option value="">{{ translate('the_file_shows_it') }}</option>
                            <option value="{{ StatementReader::COSTS_BELOW_NOUGHT }}">{{ translate('with_a_minus') }}</option>
                            <option value="{{ StatementReader::COSTS_ABOVE_NOUGHT }}">{{ translate('without_a_minus') }}</option>
                        </select>
                    </x-k.field>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('add_the_source') }}</button>
            </form>
        </x-k.maker>

        @forelse ($sources->groupBy('kind') as $kind => $ofKind)
            <section class="k-settle__kind">
                <h2 class="k-title">{{ SourceKind::from($kind)->inWords() }}</h2>
                <ul class="k-settle__sources">
                    @foreach ($ofKind as $source)
                        @php $of = $open->get($source->id); $reach = $reached[$source->id]; @endphp
                        <li>
                            <a href="{{ route('admin.accounting.odoo.settlements.source', $source->id) }}">
                                <span class="k-settle__who"><b><bdi>{{ $source->name }}</bdi></b><small>{{ InWords::country($source->storefront_country) }} <bdi dir="ltr">{{ $source->currency }}</bdi></small></span>
                                @if ($of === null)
                                    <span class="k-settle__none">{{ translate('no_statement_yet_so_nothing_is_known') }}</span>
                                @else
                                    <span class="k-settle__owes"><b class="k-num" dir="ltr">{{ amountWithCode($of['owed']->toStorage(), $source->currency) }}</b><small>{{ translate('owed_and_not_seen_in_the_bank') }}</small></span>
                                    <span class="k-settle__owes is-held"><b class="k-num" dir="ltr">{{ amountWithCode($of['held']->toStorage(), $source->currency) }}</b><small>{{ translate('held_back') }}</small></span>
                                @endif
                                <span class="k-settle__reach">
                                    <x-k.badge :tone="$reach['state'] === 'connected' ? 'success' : 'neutral'">{{ translate('money_reach_' . $reach['state']) }}</x-k.badge>
                                    @if ($reach['last_until'])<small>{{ translate('statements_until') }} {{ dateForItsReaders($reach['last_until'], 'j M Y') }}</small>@endif
                                    @if (($of['to_decide'] ?? 0) > 0)<small class="is-asking">{{ translate('statements_that_wait_for_a_decision') }}: <span class="k-num">{{ $of['to_decide'] }}</span></small>@endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <x-k.empty scene="rings" :title="translate('nobody_sends_statements_yet')">{{ translate('add_a_marketplace_a_gateway_or_a_carrier_and_bring_its_first_file') }}</x-k.empty>
        @endforelse
    </div>
@endsection
