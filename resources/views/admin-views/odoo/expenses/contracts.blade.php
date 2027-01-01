@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\Odoo\Expenses\ExpenseContracts')
@use('App\Services\OperationalCosts\Support\Money')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('expenses_that_come_back'))

@section('content')
    <x-k.area name="expenses" script />
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="translate('expenses_that_come_back')" :subtitle="translate('expenses_that_come_back_help')" :back="route('admin.odoo.expenses.index')" :back-label="translate('shop_expenses')">
            <x-slot:actions><button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#k-exp-contract"><x-k.icon name="plus" :size="16" />{{ translate('add_a_contract') }}</button></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.expenses.partials._wrong')
        @if ($contracts->isEmpty())
            <x-k.empty scene="hourglass" :title="translate('no_contracts_yet')" :text="translate('no_expense_contracts_yet_help')" />
        @else
            <ol class="k-exp-again">
                @foreach ($contracts as $contract)
                    @php $total = Money::of((string) $contract->net)->plus((string) $contract->tax_recoverable)->plus((string) $contract->tax_not_recoverable); @endphp
                    <li @class(['is-still' => !$contract->is_active])>
                        <time @if ($next[$contract->id]) datetime="{{ $next[$contract->id]->toDateString() }}" @endif>@if ($next[$contract->id])<b class="k-num">{{ $next[$contract->id]->day }}</b><span>{{ dateForItsReaders($next[$contract->id], 'F Y') }}</span>@else<span>{{ translate('none_is_coming') }}</span>@endif</time>
                        <div><h2><bdi>{{ $contract->name }}</bdi></h2><p><bdi>{{ $contract->party_name }}</bdi></p>
                            <small>{{ ExpenseCategory::tryFrom($contract->category)?->label() ?? $contract->category }}@if (count($countries) > 1) ({{ StorefrontChoice::nameOf(country: $contract->country) }})@endif</small></div>
                        <p class="k-exp-again__sum"><b class="k-num">{{ CostFormat::amount($total, $contract->currency) }}</b><span>{{ translate('expense_every_' . $contract->every) }}</span><small>{{ translate('drafts_written') }}: <span class="k-num">{{ $drafts[$contract->id] ?? 0 }}</span></small></p>
                        <form method="POST" action="{{ route('admin.odoo.expenses.contracts.turn', $contract->id) }}">@csrf<button class="k-btn" type="submit"><x-k.icon :name="$contract->is_active ? 'pause' : 'play'" :size="15" />{{ $contract->is_active ? translate('stop_it') : translate('go_on_with_it') }}</button></form>
                    </li>
                @endforeach
            </ol>
        @endif
        <x-k.dialog id="k-exp-contract" size="wide" :title="translate('add_a_contract')" :lead="translate('one_draft_for_each_period')">
            <form method="POST" action="{{ route('admin.odoo.expenses.contracts.store') }}">@csrf
                <div class="k-fields">
                    <x-k.field :label="translate('name')" for="c-name" required><input class="k-input" id="c-name" name="name" value="{{ old('name') }}" maxlength="191" required></x-k.field>
                    <x-k.field :label="translate('company')" for="c-country" required><select class="k-select" id="c-country" name="country" required>@foreach ($countries as $one)<option value="{{ $one }}" @selected(old('country') === $one)>{{ StorefrontChoice::nameOf(country: $one) }} ({{ $currencies[$one] }})</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('expense_category')" for="c-category" required><select class="k-select" id="c-category" name="category" required>@foreach (ExpenseCategory::cases() as $category)@continue($category === ExpenseCategory::Payroll)<option value="{{ $category->value }}" @selected(old('category') === $category->value)>{{ $category->label() }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('supplier')" for="c-supplier"><select class="k-select" id="c-supplier" name="supplier_id"><option value="">{{ translate('not_in_the_list') }}</option>@foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected((int) old('supplier_id') === $id)>{{ $name }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('payee')" for="c-party" :hint="translate('payee_help')"><input class="k-input" id="c-party" name="party_name" value="{{ old('party_name') }}" maxlength="191"></x-k.field>
                    <x-k.field :label="translate('Currency')" for="c-currency" :hint="translate('empty_means_the_companys')"><input class="k-input" id="c-currency" name="currency" value="{{ old('currency') }}" maxlength="3" dir="ltr"></x-k.field>
                    <x-k.field :label="translate('net_before_tax')" for="c-net" required><input class="k-input" id="c-net" name="net" value="{{ old('net') }}" inputmode="decimal" dir="ltr" required></x-k.field>
                    <x-k.field :label="translate('expense_tax_recoverable')" for="c-tax"><input class="k-input" id="c-tax" name="tax_recoverable" value="{{ old('tax_recoverable') }}" inputmode="decimal" dir="ltr"></x-k.field>
                    <x-k.field :label="translate('expense_tax_not_recoverable')" for="c-tax-not"><input class="k-input" id="c-tax-not" name="tax_not_recoverable" value="{{ old('tax_not_recoverable') }}" inputmode="decimal" dir="ltr"></x-k.field>
                    <x-k.field :label="translate('how_often')" for="c-every" required><select class="k-select" id="c-every" name="every" required>@foreach (ExpenseContracts::EVERY as $every)<option value="{{ $every }}" @selected(old('every', 'month') === $every)>{{ translate('expense_every_' . $every) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('first_day')" for="c-starts" required><input class="k-input" type="date" id="c-starts" name="starts_on" value="{{ old('starts_on') }}" required></x-k.field>
                    <x-k.field :label="translate('last_day')" for="c-ends"><input class="k-input" type="date" id="c-ends" name="ends_on" value="{{ old('ends_on') }}"></x-k.field>
                    <x-k.field :label="translate('days_to_pay')" for="c-days"><input class="k-input" type="number" min="0" max="365" id="c-days" name="days_to_pay" value="{{ old('days_to_pay', 0) }}" dir="ltr"></x-k.field>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('add_a_contract') }}</button>
            </form>
        </x-k.dialog>
    </div>
@endsection
