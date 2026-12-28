{{-- A stop for the visitor: only addresses of the web are taken, and never the inside of a cloud machine; the check that walks has the same rule. --}}
@if ($permissions->canEditSettings())
    <x-k.dialog id="k-stop" :title="translate('a_new_stop_for_the_visitor')">
        <form action="{{ route('admin.monitoring.actions.synthetics.add') }}" method="post">
            @csrf
            <div class="modal-body k-fields">
                <x-k.field :label="translate('name_of_the_stop')" for="journey-name" required><input class="k-input" id="journey-name" name="name" maxlength="96" required placeholder="{{ translate('checkout_page') }}"></x-k.field>
                <x-k.field :label="translate('address_of_the_page')" for="journey-url" required><input class="k-input" id="journey-url" name="url" type="url" required placeholder="https://" dir="ltr"></x-k.field>
                <x-k.field :label="translate('words_that_must_stand_there')" for="journey-contains" :hint="translate('so_a_page_that_opens_empty_is_noticed')"><input class="k-input" id="journey-contains" name="expect_text" maxlength="191"></x-k.field>
                <x-k.field :label="translate('too_slow_after_how_many_milliseconds')" for="journey-max"><input class="k-input" id="journey-max" name="max_ms" type="number" min="1" max="600000" dir="ltr"></x-k.field>
                <x-k.field :label="translate('the_answer_it_must_give')" for="journey-status" :hint="translate('200_means_the_page_opened')"><input class="k-input" id="journey-status" name="expect_status" type="number" min="100" max="599" value="200" dir="ltr"></x-k.field>
            </div>
            <div class="modal-footer"><button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button><button class="k-btn k-btn--primary">{{ translate('add_the_stop') }}</button></div>
        </form>
    </x-k.dialog>
@endif
