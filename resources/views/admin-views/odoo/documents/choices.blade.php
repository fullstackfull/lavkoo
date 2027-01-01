@extends('layouts.admin.app')

@section('title', translate('odoo_choices'))

@php
    $kept = static fn (string $field): mixed => old($field, $values[$field] ?? null);
    $sellerWords = ['principal' => 'odoo_choice_our_company_sells_them', 'agent' => 'odoo_choice_the_seller_sells_them'];
    $questions = [
        'points' => ['odoo_choice_points', ['when_used' => 'odoo_choice_points_when_used', 'when_earned' => 'odoo_choice_points_when_earned']],
        'gifts' => ['odoo_choice_gifts', ['marketing' => 'odoo_choice_gifts_marketing', 'discount' => 'odoo_choice_gifts_discount']],
        'riders' => ['odoo_choice_riders', ['service' => 'odoo_choice_riders_service', 'wage' => 'odoo_choice_riders_wage']],
        'cost_of_goods' => ['odoo_choice_cost_of_goods', ['stock' => 'odoo_choice_cost_of_goods_stock', 'costs' => 'odoo_choice_cost_of_goods_costs']],
    ];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_choices')" :subtitle="translate('odoo_choices_help')" />
        @include('admin-views.odoo.engine._menu')
        @include('admin-views.odoo.documents._ways')

        @if ($scopes->isEmpty())
            <x-k.empty scene="rings_apart" :title="translate('no_connection_with_odoo_yet')" :text="translate('no_connection_with_odoo_yet_help')" />
        @else
            <div class="k-row">
                @if ($scopes->count() > 1)
                    <form method="GET" action="{{ route('admin.accounting.odoo.documents.choices.index') }}" class="k-row">
                        <label for="scope-shown">{{ translate('connection_with_odoo') }}</label>
                        <select class="k-select" id="scope-shown" name="scope">@foreach ($scopes as $id => $name)<option value="{{ $id }}" @selected($id === $chosen)>{{ $name }}</option>@endforeach</select>
                        <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
                    </form>
                @else
                    <span>{{ translate('connection_with_odoo') }}: <b><bdi>{{ $scopes->first() }}</bdi></b></span>
                @endif
                <form method="POST" action="{{ route('admin.accounting.odoo.documents.choices.names', $chosen) }}">
                    @csrf
                    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('read_the_names_from_odoo') }}</button>
                </form>
            </div>
            @error('version')<x-k.word tone="danger">{{ $message }}</x-k.word>@enderror

            <form method="POST" action="{{ route('admin.accounting.odoo.documents.choices.save') }}" class="k-sheet" id="document-choices">
                @csrf
                <input type="hidden" name="scope" value="{{ $chosen }}">
                <input type="hidden" name="version" value="{{ $version }}">

                <x-k.part :title="translate('odoo_choice_sellers')" :lead="translate('odoo_choice_sellers_help')">
                    <x-k.line :label="translate('odoo_choice_sellers_all')" for="seller_sales" :hint="$values['seller_sales'] === null ? translate('odoo_choice_nothing_saved_yet') : null">
                        <select class="k-select" id="seller_sales" name="seller_sales"><option value="">{{ translate('not_decided') }}</option>@foreach ($sellerWords as $choice => $word)<option value="{{ $choice }}" @selected($kept('seller_sales') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                    @foreach ($ofSellers as $sellerId => $answer)
                        <x-k.line :label="($shops[$sellerId] ?? translate('seller')) . ' #' . $sellerId" :for="'of_seller_' . $sellerId">
                            <select class="k-select" id="of_seller_{{ $sellerId }}" name="of_seller[{{ $sellerId }}]"><option value="">{{ translate('odoo_choice_as_all_sellers') }}</option>@foreach ($sellerWords as $choice => $word)<option value="{{ $choice }}" @selected(old("of_seller.{$sellerId}", $answer) === $choice)>{{ translate($word) }}</option>@endforeach</select>
                        </x-k.line>
                    @endforeach
                    <x-k.line :label="translate('odoo_choice_another_seller')" for="another_seller" :hint="translate('odoo_choice_another_seller_help')">
                        <div class="k-row">
                            <input class="k-input" type="number" min="1" step="1" dir="ltr" id="another_seller" name="another_seller" value="{{ old('another_seller') }}" placeholder="{{ translate('odoo_choice_number_of_the_seller') }}">
                            <select class="k-select" name="another_sells" aria-label="{{ translate('odoo_choice_sellers_all') }}"><option value="">{{ translate('not_decided') }}</option>@foreach ($sellerWords as $choice => $word)<option value="{{ $choice }}" @selected(old('another_sells') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                        </div>
                        @error('another_seller')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                        @error('another_sells')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('odoo_choice_balances')" :lead="translate('odoo_choice_balances_help')">
                    @foreach ($questions as $field => [$label, $answers])
                        <x-k.line :label="translate($label)" :for="$field" :hint="translate($label . '_help')">
                            <select class="k-select" id="{{ $field }}" name="{{ $field }}"><option value="">{{ translate('not_decided') }}</option>@foreach ($answers as $choice => $word)<option value="{{ $choice }}" @selected($kept($field) === $choice)>{{ translate($word) }}</option>@endforeach</select>
                            @error($field)<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                        </x-k.line>
                        @if ($field === 'points')
                            <div data-k-when="points=when_earned">
                                <x-k.line :label="translate('odoo_choice_point_worth')" for="point_worth" :hint="translate('odoo_choice_point_worth_help')">
                                    <input class="k-input" type="number" min="0" step="0.000001" dir="ltr" id="point_worth" name="point_worth" value="{{ $kept('point_worth') }}">
                                    @error('point_worth')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                                </x-k.line>
                            </div>
                        @endif
                    @endforeach
                </x-k.part>

                <x-k.part :title="translate('odoo_choice_papers_of_sellers')" :lead="translate('odoo_choice_papers_of_sellers_help')">
                    @foreach (['agent_product' => 'services', 'seller_share_product' => 'services', 'seller_share_journal' => 'bill_journals', 'seller_goods_product' => 'services', 'seller_goods_journal' => 'bill_journals'] as $field => $list)
                        <x-k.line :label="translate('odoo_choice_' . $field)" :for="$field">@include('admin-views.odoo.stock-and-orders._named', ['name' => $field, 'options' => $names[$list], 'value' => $values[$field]])</x-k.line>
                    @endforeach
                    <x-k.line :label="translate('odoo_choice_seller_goods_tax')" for="seller_goods_tax" :hint="translate('odoo_choice_seller_goods_tax_help')">
                        <select class="k-select" id="seller_goods_tax" name="seller_goods_tax"><option value="">{{ translate('not_decided') }}</option>@foreach (['none' => 'odoo_choice_no_tax', 'number' => 'odoo_choice_this_tax'] as $choice => $word)<option value="{{ $choice }}" @selected($kept('seller_goods_tax') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                    <div data-k-when="seller_goods_tax=number">
                        <x-k.line :label="translate('number_of_the_tax_in_odoo')" for="seller_goods_tax_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'seller_goods_tax_id', 'options' => $names['taxes'], 'value' => $values['seller_goods_tax_id']])</x-k.line>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('odoo_choice_accounts')" :lead="translate('odoo_choice_accounts_help')">
                    <x-k.line :label="translate('odoo_choice_entry_journal')" for="entry_journal">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'entry_journal', 'options' => $names['entry_journals'], 'value' => $values['entry_journal']])</x-k.line>
                    @foreach ($accounts as $account)
                        <x-k.line :label="translate('odoo_choice_account_' . $account)" :for="'account_' . $account">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'account_' . $account, 'options' => $names['accounts'], 'value' => $values['account_' . $account]])</x-k.line>
                    @endforeach
                </x-k.part>
                <x-k.save form="document-choices"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></x-k.save>
            </form>
        @endif
    </div>
@endsection
