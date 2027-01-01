@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Models\ShopExpense')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('photograph_a_bill'))

@section('content')
    <x-k.area name="expenses" script />
    @php $country = old('country', $countries[0] ?? ''); @endphp
    <div class="content container-fluid k-exp k-exp-quick">
        <x-k.page-header :title="translate('photograph_a_bill')" :subtitle="translate('photograph_a_bill_help')" :back="route('admin.odoo.expenses.index')" :back-label="translate('shop_expenses')" />

        @include('admin-views.odoo.expenses.partials._wrong')

        <form method="POST" action="{{ route('admin.odoo.expenses.store') }}" enctype="multipart/form-data" autocomplete="off" data-k-exp-quick data-currencies="{{ json_encode($currencies) }}">
            @csrf
            <input type="hidden" name="document_type" value="receipt">
            <input type="hidden" name="paper_kind" value="receipt">

            <label class="k-exp-shot" for="k-exp-paper" data-k-exp-shot>
                <span class="k-exp-shot__ask"><x-k.icon name="camera" :size="34" /><b>{{ translate('take_a_picture_of_the_paper') }}</b><small>{{ translate('or_choose_a_picture_or_a_pdf') }}</small></span>
                <img alt="{{ translate('the_paper') }}" hidden>
                <span class="k-exp-shot__name" hidden><x-k.icon name="file-text" :size="20" /><bdi></bdi></span>
                <input class="visually-hidden" type="file" id="k-exp-paper" name="papers[]" data-picture="expense_paper" accept="image/jpeg,image/png,image/webp,application/pdf">
            </label>
            <x-media-guide for="expense_paper" />
            <p class="k-exp-stays"><x-k.icon name="lock" :size="15" />{{ translate('papers_stay_in_the_shop') }}</p>

            @if (count($countries) > 1)
                <fieldset class="k-exp-where"><legend>{{ translate('company') }}</legend>
                    @foreach ($countries as $one)
                        <label><input type="radio" name="country" value="{{ $one }}" @checked($country === $one)><span>{{ StorefrontChoice::nameOf(country: $one) }}</span></label>
                    @endforeach
                </fieldset>
            @else
                <input type="hidden" name="country" value="{{ $country }}">
            @endif

            <div class="k-exp-sum">
                <label for="net">{{ translate('how_much_does_it_say') }}</label>
                <span><input id="net" name="net" inputmode="decimal" value="{{ old('net') }}" placeholder="0" required maxlength="18" dir="ltr"><b data-k-exp-currency>{{ $currencies[$country] ?? '' }}</b></span>
                <small>{{ translate('the_tax_is_parted_when_it_is_looked_through') }}</small>
            </div>

            <fieldset class="k-exp-kinds"><legend>{{ translate('what_was_it_for') }}</legend>
                @foreach (ExpenseCategory::cases() as $category)
                    <label><input type="radio" name="category" value="{{ $category->value }}" required @checked(old('category') === $category->value)><span><x-k.icon :name="$category->icon()" :size="20" />{{ $category->label() }}</span></label>
                @endforeach
            </fieldset>

            <div class="k-fields">
                <x-k.field :label="translate('payee')" for="party_name" required :error="$errors->first('party_name')">
                    <input class="k-input" id="party_name" name="party_name" value="{{ old('party_name') }}" maxlength="191" required list="k-exp-payees">
                    <datalist id="k-exp-payees">@foreach ($suppliers as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
                </x-k.field>
                <x-k.field :label="translate('day_of_the_paper')" for="issued_on" required :error="$errors->first('issued_on')">
                    <input class="k-input" type="date" id="issued_on" name="issued_on" value="{{ old('issued_on', today()->toDateString()) }}" required>
                </x-k.field>
                <x-k.field :label="translate('number_on_the_paper')" for="document_number"><input class="k-input" id="document_number" name="document_number" value="{{ old('document_number') }}" maxlength="120" dir="ltr"></x-k.field>
            </div>

            <fieldset class="k-exp-who"><legend>{{ translate('whose_money_was_it') }}</legend>
                <label><input type="radio" name="paid_by" value="{{ ShopExpense::PAID_BY_THE_COMPANY }}" @checked(old('paid_by', ShopExpense::PAID_BY_THE_COMPANY) === ShopExpense::PAID_BY_THE_COMPANY)><span><x-k.icon name="building" :size="18" />{{ translate('the_companys') }}</span></label>
                <label><input type="radio" name="paid_by" value="{{ ShopExpense::PAID_BY_AN_EMPLOYEE }}" @checked(old('paid_by') === ShopExpense::PAID_BY_AN_EMPLOYEE)><span><x-k.icon name="user" :size="18" />{{ translate('my_own_and_i_am_repaid') }}</span></label>
                <input type="hidden" name="employee_id" value="{{ auth('admin')->id() }}">
            </fieldset>

            <div class="k-exp-quick__end">
                <button class="k-btn k-btn--primary" type="submit" name="submit" value="1">{{ translate('hand_it_in') }}</button>
                <button class="k-btn" type="submit">{{ translate('keep_as_a_draft') }}</button>
            </div>
        </form>
    </div>
@endsection
