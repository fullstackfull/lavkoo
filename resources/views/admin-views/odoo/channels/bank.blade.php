@php use App\Services\Odoo\Channels\InWords; @endphp
@extends('layouts.admin.app')

@section('title', translate('lines_of_the_bank'))

@section('content')
    <x-k.area name="settlements" />
    <div class="content container-fluid k-settle">
        <x-k.page-header :title="translate('lines_of_the_bank')" :subtitle="translate('only_they_say_that_money_arrived')" :back="route('admin.accounting.odoo.settlements.index')" :back-label="translate('what_the_channels_owe')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('add_a_bank_account') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        <x-k.maker :open="$errors->any()">
            <form class="k-pane k-sheet k-settle__new" method="POST" action="{{ route('admin.accounting.odoo.settlements.bank.open') }}">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('name')" for="k-bank-name" :error="$errors->first('name')" required><input class="form-control" type="text" id="k-bank-name" name="name" maxlength="160" value="{{ old('name') }}" required></x-k.field>
                    <x-k.field :label="translate('its_last_four_signs')" for="k-bank-ending" :error="$errors->first('ending')" :hint="translate('never_write_the_whole_number_here')"><input class="form-control" type="text" id="k-bank-ending" name="ending" maxlength="4" value="{{ old('ending') }}" dir="ltr"></x-k.field>
                    @if (count($countries) === 1)
                        <input type="hidden" name="storefront_country" value="{{ $countries[0] }}">
                    @else
                        <x-k.field :label="translate('country')" for="k-bank-country" :error="$errors->first('storefront_country')" required>
                            <select class="form-select" id="k-bank-country" name="storefront_country" required>
                                <option value=""></option>
                                @foreach ($countries as $country)<option value="{{ $country }}" @selected(old('storefront_country') === $country)>{{ InWords::country($country) }}</option>@endforeach
                            </select>
                        </x-k.field>
                    @endif
                    <x-k.field :label="translate('currency')" for="k-bank-currency" :error="$errors->first('currency')" required><input class="form-control" type="text" id="k-bank-currency" name="currency" maxlength="3" value="{{ old('currency') }}" dir="ltr" required></x-k.field>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('add_the_account') }}</button>
            </form>
        </x-k.maker>

        <ul class="k-settle__sources">
            @forelse ($accounts as $account)
                <li><a href="{{ route('admin.accounting.odoo.settlements.bank.account', $account->id) }}">
                    <span class="k-settle__who"><b><bdi>{{ $account->name }}</bdi></b><small><bdi class="k-num" dir="ltr">{{ $account->ending }}</bdi> {{ InWords::country($account->storefront_country) }} <bdi dir="ltr">{{ $account->currency }}</bdi></small></span>
                    <span class="k-settle__reach"><small>{{ isset($read[$account->id]) ? translate('read_until') . ' ' . dateForItsReaders($read[$account->id], 'j M Y') : translate('no_line_of_it_was_read_yet') }}</small></span>
                </a></li>
            @empty
                <li><x-k.empty scene="rings" :title="translate('no_bank_account_yet')" /></li>
            @endforelse
        </ul>
    </div>
@endsection
