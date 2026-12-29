@props(['text'])
{{-- What the server wrote, as it wrote it: long paths break inside the box, and one press takes the whole of it along. --}}
<div class="k-mr-taken">
    <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-take data-k-copied="{{ translate('copied') }}"><x-k.icon name="copy" :size="16" />{{ translate('copy') }}</button>
    <pre class="k-mr-raw" dir="ltr">{{ $text }}</pre>
</div>
