@props(['tag' => 'span'])
{{-- A small ivory plate, the same by day and by night, for marks that were drawn for paper. --}}
<{{ $tag }} {{ $attributes->class(['lk-plate']) }}>{{ $slot }}</{{ $tag }}>
