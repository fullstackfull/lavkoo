<x-k.turn-question id="toggle-modal" :no="translate('cancel')">
    <button type="button" class="btn btn-primary" id="toggle-modal-ok-button" data-bs-dismiss="modal">{{ translate('yes') }}</button>
</x-k.turn-question>
<x-k.turn-question id="toggle-status-modal" :no="translate('cancel')" no-class="toggle-status-modal-no-button-text">
    <button type="button" class="btn btn-primary toggle-status-modal-button-text" id="toggle-status-modal-ok-button" data-bs-dismiss="modal">{{ translate('yes') }}</button>
</x-k.turn-question>
<x-k.turn-question id="toggle-status-custom-modal" :no="translate('Not_Now')" style="z-index: 999999">
    <button type="button" class="btn btn-primary toggle-status-custom-modal-button-text" id="toggle-status-custom-modal-ok-button" data-bs-dismiss="modal">{{ translate('Yes_on') }}</button>
</x-k.turn-question>
<x-k.turn-question id="toggle-new-modal" :no="translate('no')">
    <button type="button" class="btn btn-primary" id="toggle-new-modal-ok-button" data-bs-dismiss="modal">{{ translate('yes') }}</button>
</x-k.turn-question>
