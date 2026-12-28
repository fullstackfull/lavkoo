{{-- A way of being paid, asked in the order its paper is read: its name and who may use it, the lines of the form, whether it is shown first. A new one, or with $method the one that is changed. --}}
@php
    $method ??= null;
    $isFirst = (int) ($method['is_default'] ?? 0) === 1;
    $lines = is_array(old('field_name')) && is_array(old('field_type')) && is_array(old('placeholder_text'))
        ? collect(old('field_name'))->map(fn ($name, $place): array => [
            'input_name' => $name, 'input_type' => old('field_type')[$place] ?? 'string', 'placeholder' => old('placeholder_text')[$place] ?? '', 'is_required' => isset(old('is_required', [])[$place]),
        ])->values()->all()
        : ($method['method_fields'] ?? [[]]);
    $uses = static fn (string $who, bool $now): bool => old('method_name') === null ? $now : (bool) old($who);
@endphp
<x-k.part :title="translate('what_is_this_way_called')">
    <div class="k-part__fields k-asking__name">
        <x-k.field :label="translate('method_name')" for="method_name" required>
            <input type="text" class="form-control" name="method_name" id="method_name" dir="auto" maxlength="190" value="{{ old('method_name', $method['method_name'] ?? '') }}"
                   placeholder="{{ translate('Ex:_PayPal') }}" data-required-msg="{{ translate('method_name_field_is_required') }}" required>
        </x-k.field>
        @include('admin-views.partials._market-of-a-settings-row', ['table' => 'withdrawal_methods'] + ($method ? ['row' => $method] : []))
    </div>
    <fieldset class="k-asking__who">
        <legend>{{ translate('who_may_use_it') }}</legend>
        <label><input class="form-check-input" type="checkbox" value="1" name="vendor_status" id="method_for_vendor" data-k-who="{{ translate('Vendor') }}" @checked($uses('vendor_status', $method ? (bool) $method['vendor_status'] : true))><span>{{ translate('Vendor') }}</span></label>
        @if(getWebConfig(name: 'auction_feature_status'))
            <label><input class="form-check-input" type="checkbox" value="1" name="customer_status" id="method_for_customer" data-k-who="{{ translate('Customer') }}" @checked($uses('customer_status', (bool) ($method['customer_status'] ?? false)))><span>{{ translate('Customer') }}</span></label>
        @endif
    </fieldset>
</x-k.part>

<x-k.part :title="translate('what_the_shop_must_write')" :lead="translate('every_line_is_a_field_of_the_form_you_need_it_to_send_the_money')">
    <div class="k-asking" data-k-asking data-k-most="15">
        <div class="k-asking__heads" aria-hidden="true"><span>{{ translate('what_kind_of_answer') }}</span><span>{{ translate('what_you_ask_for') }}</span><span>{{ translate('the_hint_in_the_empty_place') }}</span></div>
        <ol class="k-asking__lines" id="custom-field-section">
            @foreach ($lines as $place => $line)
                @include('admin-views.vendor.partials._payout-line', ['place' => $loop->index, 'line' => $line])
            @endforeach
        </ol>
        <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="add-more-field"><x-k.icon name="plus" :size="15" />{{ translate('add_a_line') }}</button>
        <p class="k-quiet" data-k-full hidden>{{ translate('a_form_has_at_most_fifteen_lines') }}</p>
        <template>@include('admin-views.vendor.partials._payout-line', ['place' => 0, 'line' => []])</template>
    </div>
</x-k.part>

<x-k.part :title="translate('show_this_way_first')">
    <label class="k-asking__first">
        <input class="form-check-input" type="checkbox" value="1" name="is_default" id="flex-check-default-method" {{ $isFirst ? 'checked disabled' : (old('is_default') ? 'checked' : '') }}>
        <span>{{ translate($isFirst ? 'the_first_way_stays_until_another_takes_its_place' : 'shops_find_it_chosen_when_they_ask_for_money') }}</span>
    </label>
    @if ($isFirst)<input type="hidden" name="is_default" value="1">@endif
</x-k.part>

<x-k.save :making="!$method">
    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
    <button type="submit" class="k-btn k-btn--primary demo_check">{{ translate('save_information') }}</button>
</x-k.save>
