{{-- A routing rule, to create or to edit: a sentence in three parts, when, then, from which day to which. A field left empty means "any". Expects $values, $action (the form's URL),
     $bag (error bag), $submit (button text), $accounts, $locations, $channels, $modes, $policies, $actions, $providers, $managedDispatchEnabled, $labels, $errors. --}}
@use('App\Services\Storefront\HomeCountry')
@php
    $has = $errors->hasBag($bag);
    $value = static fn (string $field): mixed => $has ? old($field, $values[$field] ?? null) : ($values[$field] ?? null);
    $error = static fn (string $field): ?string => $errors->getBag($bag)->first($field) ?: null;
    $prefix = $bag . '-';
@endphp
<form method="POST" action="{{ $action }}" class="k-rule" autocomplete="off">@csrf
    <div class="k-rule__name">
        <x-k.field :label="translate('rule_name')" for="{{ $prefix }}name" required :error="$error('name')">
            <input class="form-control" id="{{ $prefix }}name" name="name" maxlength="160" required value="{{ $value('name') }}">
        </x-k.field>
        <x-k.field :label="translate('priority')" for="{{ $prefix }}priority" required :help="translate('lower_runs_first')" :error="$error('priority')">
            <input class="form-control" type="number" min="0" max="1000000" id="{{ $prefix }}priority" name="priority" required value="{{ $value('priority') }}">
        </x-k.field>
        <x-k.field :label="translate('seller_id_platform_is_zero')" for="{{ $prefix }}seller" :help="translate('rule_seller_help')" :error="$error('seller_id')">
            <input class="form-control" type="number" min="0" id="{{ $prefix }}seller" name="seller_id" value="{{ $value('seller_id') }}" placeholder="0">
        </x-k.field>
    </div>

    <fieldset>
        <legend>{{ translate('when_the_order_matches') }}</legend>
        <p>{{ translate('a_rule_matches_only_when_every_field_it_sets_holds') }}</p>
        <div class="k-askings">
            <x-k.field :label="translate('channel')" for="{{ $prefix }}channel" :error="$error('sales_channel')">
                <select class="form-select" id="{{ $prefix }}channel" name="sales_channel">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($channels as $channel)<option value="{{ $channel->value }}" @selected($value('sales_channel') === $channel->value)>{{ translate($channel->labelKey()) }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('channel_account')" for="{{ $prefix }}account" :error="$error('account_id')">
                <select class="form-select" id="{{ $prefix }}account" name="account_id">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($accounts as $id => $name)<option value="{{ $id }}" @selected((int) $value('account_id') === (int) $id)>{{ $name }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('fulfillment_mode')" for="{{ $prefix }}mode">
                <select class="form-select" id="{{ $prefix }}mode" name="fulfillment_mode">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($modes as $mode)<option value="{{ $mode }}" @selected($value('fulfillment_mode') === $mode)>{{ $labels->fulfillmentMode($mode) }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('execution_policy')" for="{{ $prefix }}policy">
                <select class="form-select" id="{{ $prefix }}policy" name="execution_policy">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($policies as $policy)<option value="{{ $policy->value }}" @selected($value('execution_policy') === $policy->value)>{{ translate($policy->labelKey()) }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('country_code')" for="{{ $prefix }}country" :error="$error('country')">
                <input class="form-control" id="{{ $prefix }}country" name="country" maxlength="2" placeholder="{{ HomeCountry::code() }}" dir="auto" value="{{ $value('country') }}">
            </x-k.field>
            <x-k.field :label="translate('city')" for="{{ $prefix }}city">
                <input class="form-control" id="{{ $prefix }}city" name="city" maxlength="120" value="{{ $value('city') }}">
            </x-k.field>
            <x-k.field :label="translate('min_order_total')" for="{{ $prefix }}min-total" :error="$error('min_order_total')">
                <input class="form-control" type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" id="{{ $prefix }}min-total" name="min_order_total" value="{{ $value('min_order_total') }}">
            </x-k.field>
            <x-k.field :label="translate('max_order_total')" for="{{ $prefix }}max-total" :error="$error('max_order_total')">
                <input class="form-control" type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="0" id="{{ $prefix }}max-total" name="max_order_total" value="{{ $value('max_order_total') }}">
            </x-k.field>
            <x-k.field :label="translate('cash_on_delivery')" for="{{ $prefix }}cod">
                <select class="form-select" id="{{ $prefix }}cod" name="cod">
                    <option value="any" @selected($value('cod') === 'any')>{{ translate('any') }}</option>
                    <option value="yes" @selected($value('cod') === 'yes')>{{ translate('only_cash_on_delivery') }}</option>
                    <option value="no" @selected($value('cod') === 'no')>{{ translate('never_cash_on_delivery') }}</option>
                </select>
            </x-k.field>
            <x-k.field :label="translate('SKU')" for="{{ $prefix }}sku">
                <input class="form-control" id="{{ $prefix }}sku" name="sku" maxlength="191" value="{{ $value('sku') }}">
            </x-k.field>
            <x-k.field :label="translate('stock_location')" for="{{ $prefix }}location">
                <select class="form-select" id="{{ $prefix }}location" name="inventory_location_id">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($locations as $id => $name)<option value="{{ $id }}" @selected((int) $value('inventory_location_id') === (int) $id)>{{ $name }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('product_provider')" for="{{ $prefix }}product-provider">
                <select class="form-select" id="{{ $prefix }}product-provider" name="product_provider">
                    <option value="">{{ translate('any') }}</option>
                    @foreach ($providers as $provider)<option value="{{ $provider->value }}" @selected($value('product_provider') === $provider->value)>{{ $provider->label() }}</option>@endforeach
                </select>
            </x-k.field>
            <div class="is-whole">@include('admin-views.sales-channels.partials._product-picker', ['id' => $prefix . 'product', 'name' => 'product_id', 'label' => translate('product_any_when_empty'), 'value' => $value('product_id'), 'error' => $error('product_id')])</div>
            <div class="is-whole">@include('admin-views.sales-channels.partials._switch', ['name' => 'requires_confirmed_stock', 'id' => $prefix . 'confirmed-stock', 'label' => translate('requires_confirmed_stock'), 'checked' => (bool) $value('requires_confirmed_stock'), 'help' => translate('requires_confirmed_stock_help')])</div>
        </div>
    </fieldset>

    <fieldset class="is-then">
        <legend>{{ translate('then_the_order_is') }}</legend>
        @unless ($managedDispatchEnabled)<p>{{ translate('route_to_provider_is_recorded_as_wanted_only') }}</p>@endunless
        <div class="k-askings">
            <x-k.field :label="translate('rule_action')" for="{{ $prefix }}action" required :error="$error('action')">
                <select class="form-select" id="{{ $prefix }}action" name="action" required>
                    @foreach ($actions as $routingAction)<option value="{{ $routingAction->value }}" @selected($value('action') === $routingAction->value)>{{ translate($routingAction->labelKey()) }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('target_provider')" for="{{ $prefix }}target-provider" :help="translate('target_is_used_by_route_to_provider_and_monitor_only')" :error="$error('target_provider')">
                <select class="form-select" id="{{ $prefix }}target-provider" name="target_provider">
                    <option value="">{{ translate('the_provider_of_the_line') }}</option>
                    @foreach ($providers as $provider)<option value="{{ $provider->value }}" @selected($value('target_provider') === $provider->value)>{{ $provider->label() }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('target_location')" for="{{ $prefix }}target-location" :error="$error('target_location_id')">
                <select class="form-select" id="{{ $prefix }}target-location" name="target_location_id">
                    <option value="">{{ translate('not_set') }}</option>
                    @foreach ($locations as $id => $name)<option value="{{ $id }}" @selected((int) $value('target_location_id') === (int) $id)>{{ $name }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field class="is-whole" :label="translate('note')" for="{{ $prefix }}note">
                <textarea class="form-control" id="{{ $prefix }}note" name="note" rows="2" maxlength="500">{{ $value('note') }}</textarea>
            </x-k.field>
        </div>
    </fieldset>

    <fieldset>
        <legend>{{ translate('validity_window') }}</legend>
        <p>{{ translate('validity_window_help') }}</p>
        <div class="k-askings">
            <x-k.field :label="translate('valid_from')" for="{{ $prefix }}valid-from" :error="$error('valid_from')">
                <label class="k-day k-day--field"><b class="k-day__said">{{ translate('any_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" id="{{ $prefix }}valid-from" name="valid_from" value="{{ $value('valid_from') }}" aria-label="{{ translate('valid_from') }}"></label>
            </x-k.field>
            <x-k.field :label="translate('valid_to')" for="{{ $prefix }}valid-to" :error="$error('valid_to')">
                <label class="k-day k-day--field"><b class="k-day__said">{{ translate('any_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" id="{{ $prefix }}valid-to" name="valid_to" value="{{ $value('valid_to') }}" aria-label="{{ translate('valid_to') }}"></label>
            </x-k.field>
        </div>
    </fieldset>

    <div class="k-rule__end">
        @include('admin-views.sales-channels.partials._switch', ['name' => 'is_active', 'id' => $prefix . 'active', 'label' => translate('active'), 'checked' => (bool) $value('is_active')])
        <x-k.button type="submit" variant="primary">{{ $submit }}</x-k.button>
    </div>
</form>
