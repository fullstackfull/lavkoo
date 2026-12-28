{{-- A version is reported by hand where the script that puts it in place does not do it: only a version with its hour can be compared with a peak. --}}
@if ($permissions->canEditSettings())
    <x-k.dialog id="k-version" :title="translate('report_a_version')">
        <form action="{{ route('admin.monitoring.actions.deployments.recorded') }}" method="post">
            @csrf
            <div class="modal-body k-fields">
                <x-k.field :label="translate('the_version')" for="deploy-release" :hint="translate('empty_means_the_version_that_runs_now')"><input class="k-input" id="deploy-release" name="release" maxlength="40" dir="ltr"></x-k.field>
                <x-k.field :label="translate('how_it_went')" for="deploy-status">
                    <select class="k-select" id="deploy-status" name="status">
                        <option value="success">{{ translate('it_went_well') }}</option>
                        <option value="failed">{{ translate('it_failed') }}</option>
                        <option value="unknown">{{ translate('nobody_knows') }}</option>
                    </select>
                </x-k.field>
                <x-k.field :label="translate('by_whom')" for="deploy-by"><input class="k-input" id="deploy-by" name="by" maxlength="96"></x-k.field>
                <x-k.field :label="translate('the_branch_of_the_code')" for="deploy-branch"><input class="k-input" id="deploy-branch" name="branch" maxlength="96" dir="ltr"></x-k.field>
                <x-k.field :label="translate('what_is_new_in_it')" for="deploy-notes"><textarea class="k-textarea" id="deploy-notes" name="notes" rows="2" maxlength="2000"></textarea></x-k.field>
            </div>
            <div class="modal-footer"><button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button><button class="k-btn k-btn--primary">{{ translate('report_it') }}</button></div>
        </form>
    </x-k.dialog>
@endif
