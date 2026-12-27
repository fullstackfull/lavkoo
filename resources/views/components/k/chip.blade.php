@props(['key' => null, 'removable' => false])
{{-- An applied filter states the field as well as the value, so a reader does not
     have to decode what a bare "Pending" refers to. Ask for the remove button only where a script answers it. --}}
<span {{ $attributes->merge(['class' => 'k-chip']) }}>
    @if ($key)<span class="k-chip__key">{{ $key }}:</span>@endif
    <span>{{ $slot }}</span>
    @if ($removable)
        <button type="button" class="k-chip__remove" aria-label="{{ translate('remove_filter') }}">
            <x-k.icon name="close" :size="12" />
        </button>
    @endif
</span>
