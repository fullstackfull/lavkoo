{{--
    What a form says when its change may wait for a second person, and the reason that person reads (G-14).

    It says so BEFORE the button is pressed, because the first press changes nothing: it opens a request. `App\Services\Approvals\SecondApprover`
    reads the reason out of the request the action itself carries, like the password above it, and asks for it only when a request is opened --
    so the field is not marked required, and the second press, after the approval, needs no words.

    `$action` is the word its route names in `second_approver:{action}`, and the shop's policy for it decides whether anything is drawn. `$asks`
    is for a form that knows better: a refund by the currency it is in, a settings form by whether it holds a setting that is on. `$words` is
    off where the form has always had a reason of its own, which is then the one that is read.
--}}
@props(['id' => 'second-approver', 'action' => null, 'form' => null, 'asks' => null, 'words' => true])
@php($asks ??= $action !== null && app(\App\Services\Approvals\SecondApprover::class)->mayAskFor(action: \App\Services\Approvals\GuardedAction::from($action)))
@if ($asks)
    @if ($words)
        <label class="form-label fs-12" for="{{ $id }}-reason">{{ translate('why_you_ask_for_this_change') }}</label>
        <textarea class="form-control form-control-sm mb-1"
                  id="{{ $id }}-reason"
                  name="{{ \App\Services\Approvals\SecondApprover::REASON_FIELD }}"
                  @if ($form) form="{{ $form }}" @endif
                  rows="2"
                  maxlength="{{ \App\Services\Approvals\SecondApprover::LONGEST_REASON }}"></textarea>
    @endif
    <p class="fs-12 text-muted mb-2">
        {{ translate('if_another_administrator_has_to_approve_this_nothing_changes_until_they_do_then_make_the_same_change_again') }}
        <a href="{{ route('admin.marketplace.approvals.index') }}">{{ translate('approvals') }}</a>
    </p>
@endif
