{{-- One condition of a group or of a collection, as a line of a sentence. Pass $ruleFields (field => label, operators, type). areas/campaigns.js draws a line from it for each condition and gathers them into the one field the server reads. --}}
@php use App\Services\Commerce\CommerceWords; @endphp
<template>
    <div class="k-rule">
        <span class="k-rule__and" aria-hidden="true">{{ translate('and') }}</span>
        <div class="select-wrapper k-rule__field"><select class="form-select" data-k-rule="field" aria-label="{{ translate('what_the_condition_is_about') }}">
            @foreach ($ruleFields as $name => $field)
                <option value="{{ $name }}" data-k-type="{{ $field['type'] }}" data-k-operators="{{ implode(' ', $field['operators']) }}">{{ $field['label'] }}</option>
            @endforeach
        </select></div>
        <div class="select-wrapper k-rule__how"><select class="form-select" data-k-rule="operator" aria-label="{{ translate('how_it_is_compared') }}">
            @foreach (array_unique(array_merge(...array_values(array_column($ruleFields, 'operators')))) as $operator)
                <option value="{{ $operator }}">{{ CommerceWords::of(word: $operator) }}</option>
            @endforeach
        </select></div>
        <span class="k-rule__value">
            <input type="number" step="any" class="form-control" data-k-rule="value" aria-label="{{ translate('value') }}">
            <span data-k-rule="between" hidden>{{ translate('and') }}</span>
            <input type="number" step="any" class="form-control" data-k-rule="to" aria-label="{{ translate('up_to') }}" hidden>
            <span class="k-rule__unit" data-k-rule="unit" hidden>{{ countedWord(of: 'day', count: 30) }}</span>
            <span class="k-pickfield" data-k-rule="set" data-resource="" hidden></span>
        </span>
        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-rule__off" aria-label="{{ translate('take_this_condition_out') }}"><x-k.icon name="close" :size="15" /></button>
    </div>
</template>
