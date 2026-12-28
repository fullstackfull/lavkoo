{{-- A note on the strip, written by whoever reads it: a peak without a word is looked into again by everybody who opens the page. --}}
@if ($permissions->canEditSettings())
    <x-k.dialog id="k-note" :title="translate('write_onto_the_strip')">
        <form action="{{ route('admin.monitoring.actions.annotate') }}" method="post">
            @csrf
            <div class="modal-body k-fields">
                <x-k.field :label="translate('what_happened')" for="annotate-title" required><input class="k-input" id="annotate-title" name="title" maxlength="191" required placeholder="{{ translate('for_example_a_supplier_sent_new_prices') }}"></x-k.field>
                <x-k.field :label="translate('more_about_it')" for="annotate-description"><textarea class="k-textarea" id="annotate-description" name="description" rows="2" maxlength="2000"></textarea></x-k.field>
                <x-k.field :label="translate('how_it_was')" for="annotate-severity">
                    <select class="k-select" id="annotate-severity" name="severity">@foreach (\App\Services\Monitoring\EventLog::SEVERITIES as $severity)<option value="{{ $severity }}">{{ \App\Services\Monitoring\EventsInWords::loudness(severity: $severity) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('at_what_time')" for="annotate-at" :hint="translate('empty_means_now')"><input class="k-input" id="annotate-at" name="at" type="datetime-local"></x-k.field>
            </div>
            <div class="modal-footer"><button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button><button class="k-btn k-btn--primary">{{ translate('write_it_down') }}</button></div>
        </form>
    </x-k.dialog>
@endif
