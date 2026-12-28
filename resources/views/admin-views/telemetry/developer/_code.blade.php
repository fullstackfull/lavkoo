{{-- Something to read and to take along. It is written from left to right in every language of the panel; areas/system.js gives it its colours. --}}
@php
    // Four spaces a step push an answer out of a narrow well; two say the same.
    $code = ($language ?? null) === 'json' ? preg_replace_callback('/^(?: {4})+/m', static fn (array $steps): string => str_repeat('  ', intdiv(strlen($steps[0]), 4)), $code) : $code;
@endphp
<figure class="k-well">
    @isset($caption)<figcaption>{{ $caption }}</figcaption>@endisset
    <div class="k-well__in" dir="ltr">
        <pre tabindex="0"><code data-k-code="{{ $language ?? 'bash' }}">{{ $code }}</code></pre>
        <button type="button" class="k-round" data-k-copy="{{ $code }}" data-k-copied="{{ translate('Copied') }}" title="{{ translate('copy') }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
    </div>
</figure>
