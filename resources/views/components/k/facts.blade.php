@props([
    'items' => [],      // [[label, value], …]; what is empty is left out
    'lines' => false,   // one under the other with the answer at the end, instead of beside each other
])
{{-- What something is called and what it says. The slot takes <div><dt>…</dt><dd>…</dd></div> written by the page. --}}
<dl {{ $attributes->merge(['class' => 'k-facts' . ($lines ? ' k-facts--lines' : '')]) }}>
    @foreach ($items as [$label, $value])
        @if ($value !== null && $value !== '')<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endif
    @endforeach
    {{ $slot }}
</dl>
