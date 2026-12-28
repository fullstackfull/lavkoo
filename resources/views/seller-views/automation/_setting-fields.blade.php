{{-- The answers one trigger or one action needs. The list of them, their kinds and their bounds are the server's own; `said` is the sentence they
     stand in, and an answer that no word of it names stands behind it with its own name. --}}
@props(['fields' => [], 'name' => 'trigger_settings', 'values' => [], 'errors' => null, 'said' => null, 'offered' => []])

@php
    $byKey = collect($fields)->keyBy('key');
    $pieces = $said === null ? [] : preg_split('/(:[a-z_]+)/', $said, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $named = array_map(static fn (string $piece): string => ltrim($piece, ':'), array_filter($pieces, static fn (string $piece): bool => $piece[0] === ':'));
    $pieces = array_map(static fn (string $piece) => $piece[0] === ':' && $byKey->has(substr($piece, 1)) ? $byKey[substr($piece, 1)] : $piece, $pieces);
    $rest = $byKey->except($named)->values()->all();
@endphp

@foreach (array_merge($pieces, $rest) as $field)
    @if (is_string($field))
        <span>{{ $field }}</span>
        @continue
    @endif
    @php
        $key = $field['key'];
        $inputName = $name . '[' . $key . ']';
        $id = $name . '_' . $key;
        $value = $values[$key] ?? null;
        $message = $errors?->first($name . '.' . $key) ?: $errors?->first($name . '.' . $key . '.*');
        $isInTheSentence = in_array($key, $named, true);
        $says = translate($field['label']);
    @endphp

    @if ($field['type'] === 'choice')
        @if (!$isInTheSentence)<span>{{ $says }}</span>@endif
        <select id="{{ $id }}" name="{{ $inputName }}" @class(['k-blank', 'is-wrong' => $message]) aria-label="{{ $says }}" @required($field['required']) @if ($message) aria-invalid="true" title="{{ $message }}" @endif>
            @foreach ($field['options'] as $option)<option value="{{ $option }}" @selected($value === $option)>{{ translate('automation_option_' . $option) }}</option>@endforeach
        </select>
    @elseif ($field['type'] === 'id_list')
        @php
            $chosen = array_map('intval', is_array($value) ? $value : explode(',', (string) $value));
            $options = $offered[$key] ?? [];
        @endphp
        @if ($options !== [])
            <x-k.field :label="$says" :for="$id" :error="$message">
                @if (count($options) > 40)
                    <div class="k-picks" data-k-picks>
                        <input type="search" class="form-control" id="{{ $id }}" placeholder="{{ translate('search_by_name') }}" autocomplete="off" data-k-picks-asks>
                        <ul>
                            @foreach (collect($options)->sortByDesc(fn ($text, $option) => in_array($option, $chosen, true)) as $option => $text)
                                <li><label><input type="checkbox" class="form-check-input" name="{{ $inputName }}[]" value="{{ $option }}" @checked(in_array($option, $chosen, true))> <span dir="auto">{{ $text }}</span></label></li>
                            @endforeach
                        </ul>
                        <p hidden data-k-picks-none>{{ translate('no_product_has_this_name') }}</p>
                    </div>
                @else
                    <div class="k-markets" data-k-markets>
                        <select multiple id="{{ $id }}" name="{{ $inputName }}[]" class="form-control">
                            @foreach ($options as $option => $text)<option value="{{ $option }}" @selected(in_array($option, $chosen, true))>{{ $text }}</option>@endforeach
                        </select>
                    </div>
                @endif
            </x-k.field>
        @endif
    @else
        @if (!$isInTheSentence)<span class="k-writes__aside">({{ $says }}@endif
        <input id="{{ $id }}" name="{{ $inputName }}" type="number" inputmode="decimal" dir="ltr" @class(['k-blank k-blank--number', 'is-wrong' => $message]) aria-label="{{ $says }}" step="{{ $field['type'] === 'integer' ? '1' : '0.01' }}"
               @if ($field['min'] !== null) min="{{ $field['min'] }}" @endif @if ($field['max'] !== null) max="{{ $field['max'] }}" @endif value="{{ is_scalar($value) ? $value : '' }}" @required($field['required']) @if ($message) aria-invalid="true" title="{{ $message }}" @endif>
        @if (!$isInTheSentence){{ translate('if_you_wish') }})</span>@endif
    @endif
@endforeach
