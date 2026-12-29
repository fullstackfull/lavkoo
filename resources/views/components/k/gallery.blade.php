@props([
    'id',
    'name',             // what the pictures are of, for whoever cannot see them
    'pictures' => [],   // their addresses; one that is a film is given as ['src' => …, 'type' => 'video']
])
{{-- Pictures in the dark at their full size, turned by hand, key or button and kept with one press. A picture of the page opens it: data-bs-toggle="modal" data-bs-target="#id" data-index="0" (data-toggle and data-target in the panel of the vendors). --}}
<div {{ $attributes->merge(['class' => 'modal fade k-gallery']) }} id="{{ $id }}" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ $name }}" aria-hidden="true" data-k-gallery>
    <div class="modal-dialog modal-fullscreen" role="document">
        <div class="modal-content k-night">
            <header class="k-gallery__head">
                @if (count($pictures) > 1)<span class="k-gallery__place k-num" dir="ltr" aria-live="polite"><b data-k-gallery-at>1</b> / {{ count($pictures) }}</span>@endif
                <a class="k-btn k-btn--secondary" href="{{ data_get($pictures, '0.src', $pictures[0] ?? '#') }}" download data-k-gallery-keep><x-k.icon name="download" :size="17" /> {{ translate('download') }}</a>
                <button type="button" class="k-round" data-bs-dismiss="modal" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <ul class="k-gallery__strip" tabindex="0">
                @foreach ($pictures as $picture)
                    <li>
                        @if (data_get($picture, 'type') === 'video')
                            <video src="{{ $picture['src'] }}" controls preload="metadata" playsinline></video>
                        @else
                            <img src="{{ data_get($picture, 'src', $picture) }}" alt="" loading="lazy">
                        @endif
                    </li>
                @endforeach
            </ul>
            @if (count($pictures) > 1)
                <button type="button" class="k-round k-round--large k-gallery__turn is-back" data-k-gallery-turn="-1" aria-label="{{ translate('previous') }}"><x-k.icon name="chevron-start" :size="22" directional /></button>
                <button type="button" class="k-round k-round--large k-gallery__turn is-on" data-k-gallery-turn="1" aria-label="{{ translate('next') }}"><x-k.icon name="chevron-end" :size="22" directional /></button>
            @endif
        </div>
    </div>
</div>
