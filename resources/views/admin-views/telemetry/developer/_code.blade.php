{{-- Something to read and to take along. It is written from left to right in every language of the panel; areas/system.js gives it its colours. --}}
<figure class="k-well">
    @isset($caption)<figcaption>{{ $caption }}</figcaption>@endisset
    <div class="k-well__in" dir="ltr">
        <pre tabindex="0"><code data-k-code="{{ $language ?? 'bash' }}">{{ $code }}</code></pre>
        <button type="button" class="k-round" data-k-copy="{{ $code }}" data-k-copied="{{ translate('Copied') }}" title="{{ translate('copy') }}" aria-label="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
    </div>
</figure>
