{{-- What is known of a road, for the window that writes it down. Expects $id, $road (null for a new one) and, for a new one, $countries. --}}
@php
    use App\Services\Fulfillment\Centre\NameOfACountry;

    $row = $road['row'] ?? null;
    $said = static fn (?bool $fact): string => match ($fact) { true => 'yes', false => 'no', null => 'unknown' };
@endphp
@if ($road)
    <input type="hidden" name="from" value="{{ $road['answer']->from }}"><input type="hidden" name="to" value="{{ $road['answer']->to }}">
@else
    <div class="k-fields">
        @foreach (['from' => 'the_goods_leave_from', 'to' => 'the_parcel_goes_to'] as $end => $word)
            <x-k.field :label="translate($word)" :for="$id . '-' . $end" required><select class="form-select" id="{{ $id }}-{{ $end }}" name="{{ $end }}" required><option value="">{{ translate('choose_one') }}</option>@foreach ($countries as $code)<option value="{{ $code }}">{{ NameOfACountry::of($code) }}</option>@endforeach</select></x-k.field>
        @endforeach
    </div>
@endif
@foreach ([
    ['what_the_terms_say', 'terms_say', $road['answer']->termsSay ?? null, [['terms_source', 'document_read', 'text', $row?->terms_source ?? $road['documented']?->evidence->source ?? null], ['terms_version', 'version_of_the_document', 'text', $row?->terms_version ?? $road['documented']?->evidence->version ?? null], ['terms_read_on', 'seen_on', 'date', $row?->terms_read_on?->toDateString() ?? $road['documented']?->evidence->readOn ?? null]]],
    ['what_was_proved_on_the_account', 'is_proved', $row?->is_proved, [['proof', 'where_the_proof_is', 'text', $row?->proof], ['proved_on', 'seen_on', 'date', $row?->proved_on?->toDateString()], ['valid_from', 'from_day', 'date', $row?->valid_from?->toDateString()], ['valid_until', 'until_day', 'date', $row?->valid_until?->toDateString()]]],
    ['cash_in_the_terms', 'cash_terms_say', $row?->cash_terms_say ?? $road['documented']?->cash ?? null, []],
    ['cash_proved_on_the_account', 'cash_is_proved', $row?->cash_is_proved, [['cash_proof', 'where_the_proof_is', 'text', $row?->cash_proof], ['cash_currency', 'cash_currency', 'text', $row?->cash_currency], ['most_cash', 'most_cash_for_a_parcel', 'number', $row?->most_cash]]],
] as [$title, $fact, $value, $fields])
    <fieldset class="k-known">
        <legend>{{ translate($title) }}</legend>
        <div class="k-segments" data-k-segments>@foreach (['yes' => 'yes', 'no' => 'no', 'unknown' => 'nobody_said_yet'] as $one => $word)<label><input type="radio" name="{{ $fact }}" value="{{ $one }}" @checked($said($value) === $one)>{{ translate($word) }}</label>@endforeach</div>
        @if ($fields !== [])
            <div class="k-fields">@foreach ($fields as [$name, $word, $type, $kept])<x-k.field :label="translate($word)" :for="$id . '-' . $name"><input class="form-control" type="{{ $type }}" id="{{ $id }}-{{ $name }}" name="{{ $name }}" value="{{ $kept }}" @if ($type === 'number') step="any" min="0" @endif @if ($name === 'cash_currency') maxlength="3" dir="ltr" @endif></x-k.field>@endforeach</div>
        @endif
    </fieldset>
@endforeach
<div class="k-dialog__foot"><x-k.button variant="primary" type="submit">{{ translate('save') }}</x-k.button></div>
