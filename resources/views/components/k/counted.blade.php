@props([
    'of',           // what is counted, a name of formsOfACountedWord(): day, hour, minute, piece, point …
    'field',        // the name of the field the number is typed into
    'count' => 0,   // the number that stands there now
])
{{-- The word behind a field for a number. It follows what is typed, because a language gives it more than one form: "5 أيام", "14 يومًا", "1 day". --}}
<span {{ $attributes }} data-k-counted="{{ $field }}" data-k-forms="{{ implode('|', formsOfACountedWord(of: $of)) }}">{{ countedWord(of: $of, count: (float) $count) }}</span>
