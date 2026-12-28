{{-- One photograph with a seam in it that the visitor takes hold of: with the finger, the pointer or the arrow keys. What was before lies where the page begins to be read. --}}
@php
    $__pairs = array_filter($rawBlocks, static fn (array $pair): bool => !empty($pair['settings']['image']) && !empty($pair['settings']['after']));
@endphp
@if (count($__pairs))
    @include('theme-sections.partials.heading')
    <div class="ml-grid">
        @foreach ($__pairs as $pairBlock)
            @php $pair = $pairBlock['settings']; @endphp
            <figure class="ml-ba ml-reveal" data-delay="{{ $loop->index % 6 }}">
                <div class="ml-ba__photo" style="height:var(--tb-h,360px)">
                    <img class="ml-ba__before" src="{{ $pair['image'] }}" alt="{{ translate('before') }}" width="1200" height="800" loading="lazy" decoding="async">
                    <img class="ml-ba__after" src="{{ $pair['after'] }}" alt="{{ translate('after') }}" width="1200" height="800" loading="lazy" decoding="async">
                    <span class="ml-ba__tag ml-ba__tag--before">{{ translate('before') }}</span>
                    <span class="ml-ba__tag ml-ba__tag--after">{{ translate('after') }}</span>
                    <input type="range" min="0" max="100" value="50" class="ml-ba__range" aria-label="{{ translate('before_and_after') }}">
                    <span class="ml-ba__seam" aria-hidden="true"><i><x-lk.icon name="chevron-start" /><x-lk.icon name="chevron-end" /></i></span>
                </div>
                @if (!empty($pair['title']) || !empty($pair['caption']))
                    <figcaption>
                        @if (!empty($pair['title']))<b>{{ $pair['title'] }}</b>@endif
                        @if (!empty($pair['caption']))<span>{{ $pair['caption'] }}</span>@endif
                    </figcaption>
                @endif
            </figure>
        @endforeach
    </div>
@endif
