{{-- Asks for a reason before two products are kept apart or taken apart. Expects $id, $action, $title, $of, $lead, $do. --}}
<x-k.dialog :id="$id" size="narrow" :title="$title" :of="$of" :lead="$lead">
    <form method="post" action="{{ $action }}">
        @csrf
        <div class="modal-body">
            <x-k.field :label="translate('reason')" :for="$id . '-reason'" required><textarea class="k-textarea" id="{{ $id }}-reason" name="reason" rows="3" maxlength="250" dir="auto" required></textarea></x-k.field>
        </div>
        <div class="modal-footer"><x-k.button type="submit" variant="primary">{{ $do }}</x-k.button></div>
    </form>
</x-k.dialog>
