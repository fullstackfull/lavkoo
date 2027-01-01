@extends('layouts.admin.app')

@use('App\Enums\DirectSupply\SupplyRole')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\DirectSupply\SupplyAgreements')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', translate('agreements_with_suppliers'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('agreements_with_suppliers')" :subtitle="translate('agreements_with_suppliers_help')">
            <x-slot:actions><button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#new-agreement"><x-k.icon name="plus" :size="16" />{{ translate('new_agreement') }}</button></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.purchases._ways')

        @if ($agreements->isEmpty())
            <x-k.empty scene="rings_apart" :title="translate('no_agreements_yet')" :text="translate('no_agreements_yet_help')" />
        @else
            <x-k.data-view :title="translate('agreements_with_suppliers')" :count="$agreements->count()" :searchable="false">
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('supplier') }}</th><th>{{ translate('what_the_shop_is_in_it') }}</th><th>{{ translate('where_it_holds') }}</th><th>{{ translate('from_until') }}</th><th>{{ translate('state') }}</th><th><span class="visually-hidden">{{ translate('action') }}</span></th></tr></thead>
                    <tbody>
                    @foreach ($agreements as $agreement)
                        @php
                            $where = array_filter([$agreement->provider_code === '' ? null : CostLabels::provider($agreement->provider_code), $agreement->sales_channel === '' ? null : CostLabels::channel($agreement->sales_channel), $agreement->storefront_country, $companies[$agreement->legal_entity_id] ?? null, $agreement->account_id ? '#' . $agreement->account_id : null]);
                        @endphp
                        <tr>
                            <td class="k-cell--key"><bdi>{{ $agreement->supplier?->name }}</bdi>@if ($agreement->contract_ref)<span class="k-table__under"><bdi>{{ $agreement->contract_ref }}</bdi></span>@endif</td>
                            <td>{{ SupplyRole::from($agreement->role)->label() }}<span class="k-table__under">@if ($agreement->commission_percent !== null){{ translate('our_commission') }}: <span class="k-num">{{ CostFormat::percent($agreement->commission_percent) }}</span>@else{{ SupplyWords::of('request_sent_by_' . $agreement->request_sent_by) }}@endif</span></td>
                            <td>{{ $where === [] ? translate('everywhere') : sideBySide($where) }}</td>
                            <td>{{ dateForItsReaders($agreement->starts_on, 'j M Y') }} – {{ $agreement->ends_on ? dateForItsReaders($agreement->ends_on, 'j M Y') : translate('without_an_end') }}</td>
                            <td><x-k.badge :tone="['draft' => 'warning', 'approved' => 'success'][$agreement->status] ?? 'neutral'">{{ SupplyWords::of('agreement_status_' . $agreement->status) }}</x-k.badge></td>
                            <td><div class="k-row">
                                @if ($agreement->status === SupplyAgreements::DRAFT)
                                    <form method="POST" action="{{ route('admin.odoo.purchases.agreements.approve', $agreement->id) }}">@csrf<button class="k-btn k-btn--primary k-btn--sm" type="submit">{{ translate('approve') }}</button></form>
                                @endif
                                @if ($agreement->status !== SupplyAgreements::WITHDRAWN)
                                    <form method="POST" action="{{ route('admin.odoo.purchases.agreements.withdraw', $agreement->id) }}">@csrf<button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('withdraw') }}</button></form>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </x-k.data-view>
        @endif

        <x-k.dialog id="new-agreement" size="wide" :title="translate('new_agreement')" :lead="translate('new_agreement_help')">
            <form method="POST" action="{{ route('admin.odoo.purchases.agreements.store') }}">
                @csrf
                <div class="modal-body k-fields">
                @include('admin-views.odoo.purchases._supplier', ['isNeeded' => true])
                <x-k.field :label="translate('what_the_shop_is_in_it')" for="role" required :error="$errors->first('role')">
                    <select class="k-select" id="role" name="role" required>@foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('our_commission') . ' %'" for="commission_percent" :hint="translate('only_when_the_shop_mediates')" :error="$errors->first('commission_percent')"><input class="k-input" type="number" min="0" max="100" step="any" id="commission_percent" name="commission_percent" value="{{ old('commission_percent') }}"></x-k.field>
                <x-k.field :label="translate('who_sends_the_request')" for="request_sent_by" required :error="$errors->first('request_sent_by')">
                    <select class="k-select" id="request_sent_by" name="request_sent_by" required><option value="shop">{{ translate('request_sent_by_shop') }}</option><option value="odoo" @selected(old('request_sent_by') === 'odoo') @disabled(!$odooMaySend)>{{ translate('request_sent_by_odoo') }}</option></select>
                </x-k.field>
                @include('admin-views.odoo.purchases._day', ['name' => 'starts_on', 'label' => translate('valid_from'), 'isNeeded' => true])
                @include('admin-views.odoo.purchases._day', ['name' => 'ends_on', 'label' => translate('valid_to')])
                <x-k.field :label="translate('sales_channel')" for="sales_channel" :error="$errors->first('sales_channel')">
                    <select class="k-select" id="sales_channel" name="sales_channel"><option value="">{{ translate('every_channel') }}</option>@foreach ($channels as $channel)<option value="{{ $channel->value }}" @selected(old('sales_channel') === $channel->value)>{{ CostLabels::channel($channel->value) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('country_of_the_storefront')" for="storefront_country" :hint="translate('two_letters_or_empty_for_every_country')" :error="$errors->first('storefront_country')"><input class="k-input" id="storefront_country" name="storefront_country" maxlength="2" value="{{ old('storefront_country') }}" dir="ltr"></x-k.field>
                @include('admin-views.odoo.purchases._company')
                <x-k.field :label="translate('service_that_sends_for_them')" for="provider_code" :error="$errors->first('provider_code')">
                    <select class="k-select" id="provider_code" name="provider_code"><option value="">{{ translate('none') }}</option>@foreach ($providers as $provider)<option value="{{ $provider }}" @selected(old('provider_code') === $provider)>{{ CostLabels::provider($provider) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('contract_reference')" for="contract_ref" :error="$errors->first('contract_ref')"><input class="k-input" id="contract_ref" name="contract_ref" maxlength="120" value="{{ old('contract_ref') }}"></x-k.field>
                <x-k.field :label="translate('note')" for="note" :error="$errors->first('note')"><input class="k-input" id="note" name="note" maxlength="500" value="{{ old('note') }}"></x-k.field>
                </div>
                <div class="modal-footer">
                    <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save_as_a_draft') }}</button>
                </div>
            </form>
        </x-k.dialog>
    </div>
@endsection
