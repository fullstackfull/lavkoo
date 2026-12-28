@props([
    'id',
    'no',                 // the word that leaves everything as it is
    'noClass' => '',
])
{{-- The window in which a switch asks before it turns. The scripts write the title, the words and the lamp into it (toggleModal); the slot is the button that says yes. --}}
<div {{ $attributes->merge(['class' => 'modal fade k-dialog k-dialog--turn']) }} id="{{ $id }}" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <x-k.turn :id="$id . '-turn'" />
            <button type="button" class="k-dialog__close is-on-night" data-bs-dismiss="modal" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            <div class="modal-body k-turn__asks">
                <h2 class="modal-title" id="{{ $id }}-title"></h2>
                <div class="k-turn__says" id="{{ $id }}-message"></div>
                <div class="k-turn__answers">
                    <button type="button" class="btn btn-secondary {{ $noClass }}" data-bs-dismiss="modal" data-dismiss="modal">{{ $no }}</button>
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>
</div>
