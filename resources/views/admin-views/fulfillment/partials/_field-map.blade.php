{{-- One verifiable field map: where each of our words stands in their answer. Expects $capability and $map (required, fields, stored); $saveAt and $sampleAt where the account is not one of $page. --}}
@php($stored = $map['stored'])
<details class="k-pane k-dock__proof" data-field-map>
    <summary>
        <x-k.icon :name="$stored->verified ? 'check-circle' : 'search'" :size="20" />
        <span><b>{{ translate('field_map_' . $capability) }}</b><small>{{ $stored->verified ? translate('verified') . ': ' . $stored->verifiedAt : translate('not_verified') }}</small></span>
        <x-k.icon name="chevron-down" :size="18" />
    </summary>

    @isset($saveAt)<form method="POST" action="{{ $saveAt }}">@else<form method="POST" action="{{ $page->url('admin.fulfillment-providers.field-map.save', [$card['slug'], $capability]) }}">@endisset
        @csrf
        <x-k.field :label="translate('items_path')" :for="'items-path-' . $capability"><input class="form-control" type="text" dir="ltr" id="items-path-{{ $capability }}" name="items_path" value="{{ $stored->itemsPath }}" placeholder="data"></x-k.field>
        <ul class="k-dock__map">
            @foreach ($map['fields'] as $field)
                <li>
                    <label for="path-{{ $capability }}-{{ $field }}">{{ translate('map_field_' . $field) }}@if (in_array($field, $map['required'], true)) <span class="k-line__must" aria-hidden="true">*</span>@endif @if (in_array($field, $map['nullable'] ?? [], true))<small>({{ translate('may_be_empty') }})</small>@endif</label>
                    <i aria-hidden="true"></i>
                    <span><input class="form-control" type="text" dir="ltr" id="path-{{ $capability }}-{{ $field }}" name="paths[{{ $field }}]" value="{{ $stored->paths[$field] ?? '' }}" autocomplete="off"><small data-proposal="{{ $field }}"></small></span>
                </li>
            @endforeach
        </ul>
        <div class="k-dock__row">
            <button class="k-btn k-btn--secondary" type="button" data-field-map-sample
                    data-url="{{ $sampleAt ?? $page->url('admin.fulfillment-providers.field-map.sample', [$card['slug'], $capability]) }}"
                    data-token="{{ csrf_token() }}" data-target="sample-{{ $capability }}" data-loading="{{ translate('Loading') }}…" data-failed="{{ translate('no_answer_came') }}">{{ translate('fetch_real_sample') }}</button>
            <button class="k-btn k-btn--quiet" type="button" data-apply-proposal>{{ translate('use_proposed_paths') }}</button>
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('save_map') }}</button>
            <button class="k-btn k-btn--primary" type="submit" name="verify" value="1">{{ translate('save_and_verify') }}</button>
        </div>
    </form>
    @if ($stored->verified)
        @foreach ($map['nullable'] ?? [] as $logical)
            @if (($stored->filledIn($logical) ?? 0) < ($stored->coverage['sampled'] ?? 0))
                <div class="k-dock__promise">
                    <b>{{ translate('map_field_' . $logical) }}:</b> {{ $stored->filledIn($logical) ?? 0 }} / {{ $stored->coverage['sampled'] ?? 0 }} {{ translate('sampled_records_have_a_value') }}
                    <p>{{ translate('field_map_shape_only_help') }}</p>
                </div>
            @endif
        @endforeach
    @endif
    <pre dir="ltr" id="sample-{{ $capability }}" role="status">{{ translate('sample_not_loaded') }}</pre>
</details>
