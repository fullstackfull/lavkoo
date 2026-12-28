{{-- Two reports, no action on any data: that a copy was taken elsewhere, and that one was tried back. The page itself never takes a copy, and says so. --}}
@if ($permissions->canEditSettings())
    <x-k.dialog id="k-copy" :title="translate('report_a_copy_that_was_taken')">
        <form action="{{ route('admin.monitoring.actions.backups.recorded') }}" method="post">
            @csrf
            <div class="modal-body k-fields">
                <p>{{ translate('this_only_writes_down_that_a_copy_was_taken_it_takes_none') }}</p>
                <x-k.field :label="translate('a_copy_of_what')" for="backup-kind">
                    <select class="k-select" id="backup-kind" name="kind"><option value="database">{{ translate('the_database') }}</option><option value="files">{{ translate('the_files') }}</option></select>
                </x-k.field>
                <x-k.field :label="translate('how_it_went')" for="backup-status">
                    <select class="k-select" id="backup-status" name="status"><option value="success">{{ translate('it_went_well') }}</option><option value="failed">{{ translate('it_failed') }}</option></select>
                </x-k.field>
                <x-k.field :label="translate('where_it_lies')" for="backup-destination"><input class="k-input" id="backup-destination" name="destination" maxlength="191" dir="ltr"></x-k.field>
                <x-k.field :label="translate('its_size_in_bytes')" for="backup-size" :hint="translate('with_the_size_a_copy_that_shrinks_is_noticed')"><input class="k-input" id="backup-size" name="size_bytes" type="number" min="0" dir="ltr"></x-k.field>
                <x-k.field :label="translate('when_it_began')" for="backup-started" :hint="translate('empty_means_now')"><input class="k-input" id="backup-started" name="started_at" type="datetime-local"></x-k.field>
            </div>
            <div class="modal-footer"><button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button><button class="k-btn k-btn--primary">{{ translate('report_it') }}</button></div>
        </form>
    </x-k.dialog>
    <x-k.dialog id="k-tried" :title="translate('report_that_a_copy_was_tried_back')">
        <form action="{{ route('admin.monitoring.actions.backups.restore-tested') }}" method="post">
            @csrf
            <div class="modal-body k-fields">
                <x-k.field :label="translate('what_the_trial_showed')" for="restore-result"><input class="k-input" id="restore-result" name="result" maxlength="191" placeholder="{{ translate('for_example_everything_came_back_in_four_minutes') }}"></x-k.field>
                <x-k.field :label="translate('the_number_of_the_copy')" for="restore-backup" :hint="translate('empty_means_the_newest_good_copy')"><input class="k-input" id="restore-backup" name="backup" type="number" min="1" dir="ltr"></x-k.field>
                <label class="k-answer"><input type="checkbox" id="restore-failed" name="failed" value="1"><span>{{ translate('it_did_not_come_back') }}</span></label>
            </div>
            <div class="modal-footer"><button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button><button class="k-btn k-btn--primary">{{ translate('report_it') }}</button></div>
        </form>
    </x-k.dialog>
@endif
