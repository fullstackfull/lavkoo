{{-- A transfer account in the order it is read: its name, what we tell the customer, what the customer writes back. A new one, or with $method the one that is changed. --}}
@php
    $method ??= null;
    $spoken = static fn (array $lines, string $name): array => array_map(static fn (array $line): array => [$name => trim(str_replace('_', ' ', (string) ($line[$name] ?? '')))] + $line, array_values($lines));
    $told = $method ? $spoken($method['method_fields'], 'input_name') : [];
    $asked = $method ? $spoken($method['method_informations'], 'customer_input') : [];
@endphp
<x-k.part :title="translate('what_is_this_transfer_called')">
    <div class="k-part__fields k-transfer__name">
        <x-k.field :label="translate('payment_method_name')" for="method_name" required>
            <input type="text" class="form-control" name="method_name" id="method_name" dir="auto" maxlength="255" value="{{ $method['method_name'] ?? '' }}"
                   placeholder="{{ translate('ex') . ': ' . translate('bank_transfer') }}" data-required-msg="{{ translate('method_name_is_required') }}" required>
        </x-k.field>
        @include('admin-views.partials._market-of-a-settings-row', ['table' => 'offline_payment_methods'] + ($method ? ['row' => $method] : []))
    </div>
</x-k.part>

<x-k.part :title="translate('we_tell_the_customer')" :lead="translate('what_the_customer_reads_before_the_transfer')">
    <div class="k-lines">
        <div class="k-lines__heads" aria-hidden="true"><span>{{ translate('what_the_line_is_called') }}</span><span>{{ translate('what_stands_in_the_line') }}</span></div>
        <ol class="k-lines__all input-fields-section" id="input-fields-section">
            @foreach ($told ?: [[]] as $place => $line)
                @include('admin-views.third-party.offline-payment-method._told-line', ['id' => 'told-line-' . $place, 'line' => $line])
            @endforeach
        </ol>
        <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="add-input-fields-group"><x-k.icon name="plus" :size="15" />{{ translate('add_a_line') }}</button>
    </div>
</x-k.part>

<x-k.part :title="translate('the_customer_tells_us')" :lead="translate('what_the_customer_writes_after_the_transfer')">
    <div class="k-lines">
        <div class="k-lines__heads k-lines__line--asked" aria-hidden="true"><span>{{ translate('what_you_ask_for') }}</span><span>{{ translate('the_hint_in_the_empty_place') }}</span></div>
        <ol class="k-lines__all customer-input-fields-section" id="customer-input-fields-section">
            @foreach ($asked ?: [[]] as $place => $line)
                @include('admin-views.third-party.offline-payment-method._asked-line', ['id' => 'asked-line-' . $place, 'place' => $place, 'line' => $line])
            @endforeach
        </ol>
        <button type="button" class="k-btn k-btn--secondary k-btn--sm" id="add-customer-input-fields-group"><x-k.icon name="plus" :size="15" />{{ translate('add_a_line') }}</button>
    </div>
</x-k.part>

<x-k.step-up :id="$method ? 'transfer-account' : 'transfer-account-new'" action="settlement_destination" class="k-lines__proof" />
<x-k.save :making="!$method">
    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
    <button type="submit" class="k-btn k-btn--primary">{{ $method ? translate('update_Information') : translate('Save_Information') }}</button>
</x-k.save>

{{-- The lines that "add a line" lays down. --}}
<template id="get-add-input-field-text">@include('admin-views.third-party.offline-payment-method._told-line', ['id' => '', 'line' => []])</template>
<template id="get-add-customer-input-field-text">@include('admin-views.third-party.offline-payment-method._asked-line', ['id' => '', 'place' => 0, 'line' => []])</template>
