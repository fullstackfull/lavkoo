@props(['title' => null, 'text' => null, 'many' => false, 'plain' => false])
{{-- One of several (or `many`). The raw radio or checkbox of the page stands in the slot `input`; `end` holds a price or a mark; the default slot is more of what is said. `plain` is a line without a card. --}}
<label {{ $attributes->class(['lk-choice', 'is-many' => $many, 'is-plain' => $plain]) }}>
    {{ $input }}<span class="lk-choice__mark" aria-hidden="true"></span>
    <span class="lk-choice__said">@if ($title)<span class="lk-choice__title"><bdi>{{ $title }}</bdi></span>@endif @if ($text)<span class="lk-choice__text"><bdi>{{ $text }}</bdi></span>@endif{{ $slot }}</span>
    @isset($end)<span class="lk-choice__end">{{ $end }}</span>@endisset
</label>
