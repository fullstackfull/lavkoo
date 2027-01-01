@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseAbility')
@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\Odoo\Expenses\ExpenseSettings')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', translate('rules_and_budgets'))

@section('content')
    <x-k.area name="expenses" script />
    @php $isOn = $settings->isOn(switch: ExpenseSettings::ENTRY); @endphp
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="translate('rules_and_budgets')" :subtitle="translate('rules_and_budgets_help')" :back="$isOn ? route('admin.odoo.expenses.index') : null" :back-label="translate('shop_expenses')" />
        @include('admin-views.odoo.expenses.partials._wrong')

        <form method="POST" action="{{ route('admin.odoo.expenses.settings.save') }}" class="k-exp-rules">
            @csrf
            <x-k.part :title="translate('what_is_switched_on')" :lead="translate('what_is_switched_on_help')">
                <ul class="k-exp-switches">
                    @foreach (ExpenseSettings::SWITCHES as $switch)
                        <li><label class="switcher" for="switch-{{ $switch }}"><input class="switcher_input" type="checkbox" id="switch-{{ $switch }}" name="switches[{{ $switch }}]" value="1" @checked($settings->isOn(switch: $switch))><span class="switcher_control"></span></label>
                            <label for="switch-{{ $switch }}"><b>{{ translate('expense_switch_' . $switch) }}</b><small>{{ translate('expense_switch_' . $switch . '_help') }}</small></label></li>
                    @endforeach
                </ul>
                @unless ($isConnected)<x-k.word>{{ translate('expense_odoo_is_not_connected') }}</x-k.word>@endunless
            </x-k.part>
            <x-k.part :title="translate('who_may_do_what')" :lead="translate('who_may_do_what_help')">
                <div class="k-exp-roles">
                    @foreach (ExpenseAbility::cases() as $ability)
                        @php $held = $settings->rolesOf(ability: $ability) ?? []; @endphp
                        <fieldset><legend>{{ $ability->label() }}</legend>
                            @forelse ($roles as $id => $name)<label><input type="checkbox" name="roles[{{ $ability->value }}][]" value="{{ $id }}" @checked(in_array($id, $held, true))><span><bdi>{{ $name }}</bdi></span></label>@empty<p class="k-note">{{ translate('no_other_roles_yet') }}</p>@endforelse
                        </fieldset>
                    @endforeach
                </div>
            </x-k.part>
            <x-k.save><button class="k-btn k-btn--primary" type="submit">{{ translate('save_changes') }}</button></x-k.save>
        </form>

        <x-k.part :title="translate('whose_approval_is_asked')" :lead="translate('whose_approval_is_asked_help')">
            @if ($rules->isNotEmpty())
                <ol class="k-exp-steps">
                    @foreach ($rules as $rule)
                        <li><b><span>{{ translate('from') }}</span> <span class="k-num">{{ CostFormat::amount($rule->from_amount, $rule->currency) }}</span></b>
                            <p>{{ $rule->role_id === null ? translate('anyone_who_may_approve') : ($roles[$rule->role_id] ?? '') }} (<span class="k-num">{{ $rule->approvers }}</span>)
                                <small>{{ $rule->country === null ? translate('every_company') : StorefrontChoice::nameOf(country: $rule->country) }} – {{ $rule->category === null ? translate('every_kind_of_expense') : (ExpenseCategory::tryFrom($rule->category)?->label() ?? $rule->category) }}</small></p>
                            <form method="POST" action="{{ route('admin.odoo.expenses.settings.rules.drop', $rule->id) }}">@csrf @method('DELETE')<button class="k-round" type="submit" aria-label="{{ translate('delete') }}" data-k-tip="{{ translate('delete') }}"><x-k.icon name="trash" :size="16" /></button></form></li>
                    @endforeach
                </ol>
            @endif
            <form method="POST" action="{{ route('admin.odoo.expenses.settings.rules.add') }}">@csrf
                <div class="k-fields">
                    <x-k.field :label="translate('from_this_amount')" for="r-from" required><input class="k-input" id="r-from" name="from_amount" value="{{ old('from_amount', '0') }}" inputmode="decimal" dir="ltr" required></x-k.field>
                    <x-k.field :label="translate('Currency')" for="r-currency" :hint="translate('empty_means_the_companys')"><input class="k-input" id="r-currency" name="currency" value="{{ old('currency') }}" maxlength="3" dir="ltr"></x-k.field>
                    <x-k.field :label="translate('role')" for="r-role"><select class="k-select" id="r-role" name="role_id"><option value="">{{ translate('anyone_who_may_approve') }}</option>@foreach ($roles as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('how_many_people')" for="r-many" required><input class="k-input" type="number" min="1" max="5" id="r-many" name="approvers" value="1" dir="ltr" required></x-k.field>
                    <x-k.field :label="translate('company')" for="r-country"><select class="k-select" id="r-country" name="country"><option value="">{{ translate('every_company') }}</option>@foreach ($countries as $one)<option value="{{ $one }}">{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('expense_category')" for="r-category"><select class="k-select" id="r-category" name="category"><option value="">{{ translate('every_kind_of_expense') }}</option>@foreach (ExpenseCategory::cases() as $category)<option value="{{ $category->value }}">{{ $category->label() }}</option>@endforeach</select></x-k.field>
                </div>
                <button class="k-btn" type="submit"><x-k.icon name="plus" :size="16" />{{ translate('add_a_rule') }}</button>
            </form>
        </x-k.part>

        <x-k.part :title="translate('budgets')" :lead="translate('budgets_help')">
            @if ($budgets->isNotEmpty())
                <x-k.facts lines>@foreach ($budgets as $budget)<div><dt>{{ ExpenseCategory::tryFrom($budget->category)?->label() ?? $budget->category }} <small>{{ StorefrontChoice::nameOf(country: $budget->country) }} – {{ $budget->periodInWords() }}</small></dt><dd class="k-num">{{ CostFormat::amount($budget->amount, $budget->currency) }}</dd></div>@endforeach</x-k.facts>
            @endif
            <form method="POST" action="{{ route('admin.odoo.expenses.settings.budgets.save') }}">@csrf
                <div class="k-fields">
                    <x-k.field :label="translate('company')" for="b-country" required><select class="k-select" id="b-country" name="country" required>@foreach ($countries as $one)<option value="{{ $one }}">{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('expense_category')" for="b-category" required><select class="k-select" id="b-category" name="category" required>@foreach (ExpenseCategory::cases() as $category)<option value="{{ $category->value }}">{{ $category->label() }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('month_or_year')" for="b-period" :hint="now()->format('Y-m') . ' / ' . now()->format('Y')" required><input class="k-input" id="b-period" name="period" value="{{ old('period', now()->format('Y-m')) }}" maxlength="7" dir="ltr" required></x-k.field>
                    <x-k.field :label="translate('amount')" for="b-amount" :hint="translate('zero_takes_the_budget_away')" required><input class="k-input" id="b-amount" name="amount" inputmode="decimal" dir="ltr" required></x-k.field>
                </div>
                <button class="k-btn" type="submit">{{ translate('keep_the_budget') }}</button>
            </form>
        </x-k.part>
    </div>
@endsection
