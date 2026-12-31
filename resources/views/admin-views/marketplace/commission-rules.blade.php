@extends('layouts.admin.app')

@section('title', translate('commission_rules'))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="trade" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('commission_rules')" :subtitle="translate('the_first_rule_from_the_top_that_fits_is_taken')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-rule" aria-controls="new-rule"><x-k.icon name="plus" :size="16" />{{ translate('add_rule') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        @php($isProved = app(\App\Services\Staff\AdminStepUp::class)->isRequired()
            || app(\App\Services\Approvals\SecondApprover::class)->mayAskFor(action: \App\Services\Approvals\GuardedAction::CommissionRate))
        @php($toTheSwitch = \App\Utils\Helpers::module_permission_check('system_settings') ? route('admin.settings.policies.group', ['group' => 'money']) . '#' . \App\Services\Money\MoneyRules::A_CATEGORY_RULE_REACHES_BENEATH . '_label' : null)
        <div class="k-rulebook">
            <section>
                <ol class="k-ladder">
                    @foreach ($running as $rule)
                        @include('admin-views.marketplace.partials._rung', ['isTaken' => $preview && ($preview['result']['rule_id'] ?? null) === $rule->id])
                    @endforeach
                    <li class="k-rung is-last {{ $preview && ($preview['result']['rule_id'] ?? null) === null ? 'is-taken' : '' }}">
                        <span class="k-rung__place" aria-hidden="true"></span>
                        <p class="k-rung__said"><b>{{ translate('if_no_rule_fits') }}</b> {{ translate('the_rate_of_the_shop_itself_counts_or_the_rate_for_all') }}</p>
                    </li>
                </ol>
                @if ($beneath->isNotEmpty())
                    <h2 class="k-title">{{ translate('rules_that_do_not_count_yet') }} <span class="k-num">({{ $beneath->count() }})</span></h2>
                    <x-k.word tone="warning">
                        {{ translate('these_rules_are_for_subcategories_and_take_nothing_until_you_let_the_rule_of_a_category_hold_for_all_beneath_it') }}
                        @if ($toTheSwitch)<a href="{{ $toTheSwitch }}">{{ translate('go_to_the_switch') }}</a>@endif
                    </x-k.word>
                    <ol class="k-ladder is-resting">
                        @foreach ($beneath as $rule)
                            @include('admin-views.marketplace.partials._rung', ['isTaken' => false])
                        @endforeach
                    </ol>
                @endif
                @if ($resting->isNotEmpty())
                    <h2 class="k-title">{{ translate('rules_that_rest') }}</h2>
                    <ol class="k-ladder is-resting">
                        @foreach ($resting as $rule)
                            @include('admin-views.marketplace.partials._rung', ['isTaken' => false])
                        @endforeach
                    </ol>
                @endif
            </section>

            <aside class="k-tried">
                <h2 class="k-title">{{ translate('try_a_sale') }}</h2>
                <form method="get">
                    <x-k.field :label="translate('commissionable_amount')" for="preview-amount">
                        <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="preview_amount" id="preview-amount" value="{{ $preview['input']['preview_amount'] ?? '' }}" class="form-control" min="0" required>
                    </x-k.field>
                    @foreach (['product' => 'preview_product_id', 'vendor' => 'preview_seller_id', 'category' => 'preview_category_id'] as $scope => $field)
                        @include('admin-views.marketplace.partials._what-a-rule-is-for', ['id' => 'preview-' . $scope, 'name' => $field, 'label' => translate($scope), 'value' => $preview['input'][$field] ?? ''])
                    @endforeach
                    <button class="k-btn k-btn--secondary">{{ translate('work_it_out') }}</button>
                </form>
                @if ($preview)
                    <div class="k-tried__slip" aria-live="polite">
                        <p><span>{{ translate('the_sale') }}</span><b class="k-num">{{ amountWithoutCode(amount: $preview['result']['commissionable_amount'] ?? 0) }}</b></p>
                        <p><span>{{ translate('the_marketplace_takes') }}<small>{{ isset($preview['result']['rule_label']) ? translateIfKnown($preview['result']['rule_label']) : translate('none') }}</small></span><b class="k-num">{{ amountWithoutCode(amount: $preview['result']['commission_amount'] ?? 0) }}</b></p>
                        <p><span>{{ translate('the_shop_keeps') }}</span><b class="k-num">{{ amountWithoutCode(amount: $preview['result']['seller_net_amount'] ?? 0) }}</b></p>
                    </div>
                @endif
            </aside>
        </div>
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-rule" aria-labelledby="new-rule-title" @if (session()->hasOldInput('rate_type')) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-rule-title">{{ translate('add_rule') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newrule" action="{{ route('admin.marketplace.commission-rules.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('label')" for="rule-label">
                <input type="text" name="label" id="rule-label" class="form-control" maxlength="191" placeholder="{{ translate('e_g_default_rate') }}" value="{{ old('label') }}">
            </x-k.field>
            <fieldset class="k-newrule__part">
                <legend id="scope-name">{{ translate('what_it_is_for') }}</legend>
                <x-k.choose for="scope_type" look="words">
                    @foreach ($scopeTypes as $scope)
                        <x-k.choice :value="$scope">{{ translate($scope) }}</x-k.choice>
                    @endforeach
                </x-k.choose>
                <select name="scope_type" id="scope_type" class="form-control" aria-labelledby="scope-name">
                    @foreach ($scopeTypes as $scope)
                        <option value="{{ $scope }}" @selected(old('scope_type') === $scope)>{{ translate($scope) }}</option>
                    @endforeach
                </select>
                @foreach (['category', 'vendor', 'product'] as $scope)
                    <div class="k-newrule__which is-{{ $scope }}">
                        @if ($scope === 'category' && !$reachesBeneath)
                            <p class="k-field__hint mb-2">{{ translate('a_rule_of_a_subcategory_takes_nothing_yet') }} @if ($toTheSwitch)<a href="{{ $toTheSwitch }}">{{ translate('go_to_the_switch') }}</a>@endif</p>
                        @endif
                        @include('admin-views.marketplace.partials._what-a-rule-is-for', ['id' => 'rule-' . $scope, 'name' => 'scope[' . $scope . ']', 'label' => translate('which_one'), 'value' => old('scope.' . $scope)])
                    </div>
                @endforeach
                @error('scope_id')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
            </fieldset>
            <fieldset class="k-newrule__part">
                <legend id="rate-name">{{ translate('how_much_it_takes') }}</legend>
                <x-k.choose for="rate_type" look="words">
                    @foreach ($rateTypes as $rate)
                        <x-k.choice :value="$rate">{{ translate($rate) }}</x-k.choice>
                    @endforeach
                </x-k.choose>
                <select name="rate_type" id="rate_type" class="form-control" aria-labelledby="rate-name">
                    @foreach ($rateTypes as $rate)
                        <option value="{{ $rate }}" @selected(old('rate_type') === $rate)>{{ translate($rate) }}</option>
                    @endforeach
                </select>
                <div class="k-newrule__two">
                    <x-k.field class="k-newrule__percent" :label="translate('percentage') . ' (%)'" for="rule-percentage"><input type="number" step="0.01" name="percentage" id="rule-percentage" class="form-control" min="0" max="100" value="{{ old('percentage', '0') }}"></x-k.field>
                    <x-k.field class="k-newrule__fixed" :label="translate('fixed_amount')" for="rule-fixed"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="fixed_amount" id="rule-fixed" class="form-control" min="0" value="{{ old('fixed_amount', '0') }}"></x-k.field>
                    <x-k.field :label="translate('min_amount')" for="rule-min"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="min_amount" id="rule-min" class="form-control" min="0" value="{{ old('min_amount') }}"></x-k.field>
                    <x-k.field :label="translate('max_amount')" for="rule-max"><input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="max_amount" id="rule-max" class="form-control" min="0" value="{{ old('max_amount') }}"></x-k.field>
                </div>
            </fieldset>
            <div class="k-newrule__two">
                <x-k.field :label="translate('starts_at')" for="rule-starts"><input type="date" name="starts_at" id="rule-starts" class="form-control" data-k-day="{{ translate('at_once') }}" value="{{ old('starts_at') }}"></x-k.field>
                <x-k.field :label="translate('ends_at')" for="rule-ends"><input type="date" name="ends_at" id="rule-ends" class="form-control" data-k-day="{{ translate('without_an_end') }}" value="{{ old('ends_at') }}"></x-k.field>
            </div>
            <x-k.field :label="translate('priority')" for="rule-priority" :hint="translate('the_higher_number_is_read_first')"><input type="number" name="priority" id="rule-priority" class="form-control" min="0" value="{{ old('priority', '10') }}"></x-k.field>
            <label class="k-yesno" for="is_active"><b>{{ translate('active') }}</b><input type="checkbox" name="is_active" value="1" class="k-switch" id="is_active" @checked(! session()->hasOldInput() || old('is_active'))></label>
            <x-k.step-up id="rule-new" action="commission_rate" />
            <button class="k-btn k-btn--primary">{{ translate('save') }}</button>
        </form>
    </div>
@endsection
