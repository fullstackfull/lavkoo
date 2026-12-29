@props([
    'id',
    'title',
    'of' => null,       // the name of the thing it is about, on a line of its own because it may be in the other script
    'lead' => null,
    'scene' => null,    // a picture of what it is about
    'size' => null,     // narrow | wide
])
{{-- A window over the page, opened as every window of the panels is: data-bs-toggle="modal" data-bs-target="#id" in the admin panel, data-toggle and data-target in the vendor's. --}}
<div {{ $attributes->merge(['class' => 'modal fade k-dialog' . ($size ? ' k-dialog--' . $size : '')]) }} id="{{ $id }}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-name" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="k-dialog__close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <header class="k-dialog__head">
                @if ($scene)<x-k.scene :name="$scene" :height="76" />@endif
                <h2 id="{{ $id }}-name">{{ $title }}@if ($of) <span class="k-dialog__of"><bdi>{{ $of }}</bdi></span>@endif</h2>
                @if ($lead)<p>{{ $lead }}</p>@endif
            </header>
            {{ $slot }}
        </div>
    </div>
</div>
