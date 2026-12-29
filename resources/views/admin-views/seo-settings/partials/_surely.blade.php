{{-- Asked before a row goes: the button that was pressed says which one and where its going away is asked for (areas/system.js). --}}
<x-k.dialog id="surely" size="narrow" :title="$title" :lead="$lead">
    <p class="k-surely"><bdi data-k-surely-what></bdi></p>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('keep_it') }}</button>
        <a role="button" class="k-btn k-btn--danger" data-by-post data-k-surely-go>{{ translate('Yes_Delete') }}</a>
    </div>
</x-k.dialog>
