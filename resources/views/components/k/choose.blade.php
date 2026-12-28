@props([
    'for',              // the id of the select that keeps the answer
    'label' => null,
    'look' => 'pictures', // pictures | words
])
{{-- A choice of few answers, seen instead of unfolded. The select of the page keeps the name, the answer and everything the scripts of the page ask of it; without this script it is seen as it is. --}}
<div {{ $attributes->merge(['class' => $look === 'words' ? 'k-segments k-segments--fields' : 'k-choices']) }} role="radiogroup" data-k-choose="{{ $for }}" @if ($look === 'words') data-k-segments @endif
     @if ($label) aria-label="{{ $label }}" @else aria-labelledby="{{ $for }}-name" @endif>{{ $slot }}</div>
