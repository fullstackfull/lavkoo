{{--
    The fields a sensitive action carries its proof of identity in, and its reason where a second person has to approve it (G-14, I2-03).

    `App\Services\Staff\AdminStepUp` reads the password out of the request the action itself carries -- there is no separate confirmation
    address, because a second address would be a second place to get the authorization of it wrong. So the field belongs INSIDE the form
    whose button it protects, and a form on a step-up route without it is an action that is always refused.

    It renders nothing at all while step-up is not required, which is every installation today: the screen is exactly the screen it is now
    until an operator turns `gcc.staff.step_up.enabled` on. The same holds for the reason, which `<x-k.second-approver>` draws only while the
    shop's policy asks a second person for `$action`: the word its route names in `second_approver:{action}`.

    `$id` keeps two forms on one page from sharing a label, and autocomplete is off because this is not a sign-in field and a browser
    offering to remember it would store an employee's panel password against a legal-text form.

    `$form` names the form the fields belong to when they cannot stand inside it. `$dialog` is for a form that is sent from a dialog and has
    no button of its own to put a field beside: the fields wait in a template that the dialog draws (`common/panel-confirmation.js`), and
    there is no template at all while nothing is asked. The same goes for the box that a `class` asks for. `$asks` and `$words` are
    `<x-k.second-approver>`'s.
--}}
@props(['id' => 'step-up', 'action' => null, 'form' => null, 'dialog' => false, 'asks' => null, 'words' => true])
@php
    $asksForThePassword = app(\App\Services\Staff\AdminStepUp::class)->isRequired();
    $asks ??= $action !== null
        && app(\App\Services\Approvals\SecondApprover::class)->mayAskFor(action: \App\Services\Approvals\GuardedAction::from($action));
@endphp
@if ($asksForThePassword || $asks)
    @if ($dialog)<template data-confirm-fields>@endif
    @if ($attributes->has('class'))<div {{ $attributes->only('class') }}>@endif
    @if ($asksForThePassword)
        <label class="form-label fs-12" for="{{ $id }}-password">{{ translate('confirm_your_password_to_continue') }}</label>
        <input class="form-control form-control-sm mb-1"
               id="{{ $id }}-password"
               type="password"
               name="{{ \App\Services\Staff\AdminStepUp::PASSWORD_FIELD }}"
               @if ($form) form="{{ $form }}" @endif
               autocomplete="off"
               maxlength="100">
    @endif
    <x-k.second-approver :id="$id" :form="$form" :asks="$asks" :words="$words" />
    @if ($attributes->has('class'))</div>@endif
    @if ($dialog)</template>@endif
@endif
