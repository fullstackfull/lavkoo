@php($mayKeep = \App\Services\Payments\Panel\PaymentPanelPermissionService::canWriteADraft())
<div class="k-pay-keep">
    <p>{{ translate($mayKeep ? 'it_goes_into_your_draft_and_counts_when_you_publish_it' : 'you_may_look_here_and_change_nothing') }}</p>
    @if ($mayKeep)<x-k.button type="submit" variant="primary">{{ translate('keep_in_the_draft') }}</x-k.button>@endif
</div>
