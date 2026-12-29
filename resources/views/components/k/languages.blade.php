@props(['label' => null])
{{-- The languages a text is asked for in. The slot holds the raw tab of the page for each language, with the ids and classes its script looks up;
     the bead of a language fills with what is written in it. A tab names its sheet as before: data-bs-target, data-target-selector, or the id "ar-link" for "#ar-form" and ".ar-form". --}}
<div {{ $attributes->merge(['class' => 'k-langs']) }} data-k-langs role="tablist" aria-label="{{ $label ?? translate('languages') }}">{{ $slot }}</div>
