{{-- What stands on the paper beside the file, and what the source calls its columns. $told, $template, $names --}}
@php use App\Services\Odoo\Channels\InWords; @endphp
<x-k.field :label="translate('number_of_the_statement')" for="k-paper-number" :error="$errors->first('number')" :hint="translate('only_when_the_file_does_not_name_it')">
    <input class="form-control" type="text" id="k-paper-number" name="number" maxlength="120" value="{{ old('number', $told['number'] ?? '') }}">
</x-k.field>
<x-k.field :label="translate('total_on_the_paper')" for="k-paper-payable" :error="$errors->first('payable')" :hint="translate('the_lines_are_compared_with_it')">
    <input class="form-control" type="number" step="0.001" id="k-paper-payable" name="payable" value="{{ old('payable', $told['payable'] ?? '') }}" dir="ltr">
</x-k.field>
<x-k.field :label="translate('from_day')" for="k-paper-from" :error="$errors->first('from')">
    <input class="form-control" type="date" id="k-paper-from" name="from" value="{{ old('from', $told['from'] ?? '') }}">
</x-k.field>
<x-k.field :label="translate('until_day')" for="k-paper-until" :error="$errors->first('until')">
    <input class="form-control" type="date" id="k-paper-until" name="until" value="{{ old('until', $told['until'] ?? '') }}">
</x-k.field>
<x-k.field :label="translate('reference_of_the_payout')" for="k-paper-payout" :error="$errors->first('payout')">
    <input class="form-control" type="text" id="k-paper-payout" name="payout" maxlength="191" value="{{ old('payout', $told['payout'] ?? '') }}" dir="ltr">
</x-k.field>
<x-k.field :label="translate('the_day_it_was_paid')" for="k-paper-paid" :error="$errors->first('paid_on')">
    <input class="form-control" type="date" id="k-paper-paid" name="paid_on" value="{{ old('paid_on', $told['paid_on'] ?? '') }}">
</x-k.field>
<details class="is-whole k-settle__names" @if ($names !== []) open @endif>
    <summary>{{ translate('what_this_source_calls_its_columns') }} <x-k.icon name="chevron-down" :size="16" /></summary>
    <p class="k-note">{{ translate('leave_them_empty_when_the_names_are_the_usual_english_ones') }}</p>
    <div class="k-fields">
        @foreach ($template->columns as $field => $usual)
            <x-k.field :label="InWords::column($field)" for="k-paper-name-{{ $field }}" :error="$errors->first('names.' . $field)" :hint="$usual[0] ?? ''">
                <input class="form-control" type="text" id="k-paper-name-{{ $field }}" name="names[{{ $field }}]" maxlength="100" value="{{ old('names.' . $field, $names[$field] ?? '') }}">
            </x-k.field>
        @endforeach
    </div>
</details>
