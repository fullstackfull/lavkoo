'use strict';

/**
 * What a dialog of the panel asks for before a critical change, and what the panel says when such a change was not made.
 *
 * A form that is sent from a dialog has no button of its own to put a field beside, so it carries the fields in a
 * <template data-confirm-fields> (`<x-k.step-up dialog>`) and the dialog draws them when it opens. The template is only there while
 * something is asked: a dialog without one is the dialog it always was.
 */
const PanelConfirmation = {
    /** The answers of `EnsureAdminStepUp` and `EnsureSecondApprover`. Both mean that nothing was changed. */
    nothingChanged: ['step_up_required', 'second_approver_required'],

    /** A change the screen already shows as made: the address it was sent to, and what draws the screen as it was. */
    shownAsMade: null,

    /** The fields a form or a button asks for, ready to be put in a dialog, or null when it asks for nothing. */
    fieldsOf(element) {
        const template = element ? element.querySelector('template[data-confirm-fields]') : null;

        if (!template) {
            return null;
        }

        const fields = document.createElement('div');
        fields.className = 'text-start w-100 mt-3';
        fields.append(template.content.cloneNode(true));

        return fields;
    },

    /** The same for a form that is sent as it stands: a field drawn outside it leaves with it only when it names it. */
    fieldsFor(form) {
        const fields = PanelConfirmation.fieldsOf(form);
        fields?.querySelectorAll('[name]:not([form])').forEach((field) => field.setAttribute('form', form.id));

        return fields;
    },

    /** A dialog's own text with the fields under it. */
    under(text, fields) {
        const body = document.createElement('div');
        body.append(text || '', fields);

        return body;
    },

    /** What was typed in them, for a change that is sent without a form. */
    valuesOf(fields) {
        return fields
            ? Object.fromEntries(Array.from(fields.querySelectorAll('[name]'), (field) => [field.name, field.value]))
            : {};
    },

    /** What a form sends, followed by what was typed in the dialog: of two answers to one question the last one counts. */
    sentWith($form, fields) {
        return [$form.serialize(), $.param(PanelConfirmation.valuesOf(fields))].filter(Boolean).join('&');
    },
};

/**
 * One place says it for every request of the panel, because most of the panel's senders have no `error` callback and showed a refusal as
 * nothing at all. A sender that has one says it itself and is not repeated here.
 */
$(document).on('ajaxError', function (event, xhr, sent) {
    const answer = xhr.responseJSON;

    if (!answer || !PanelConfirmation.nothingChanged.includes(answer.code)) {
        return;
    }
    if (PanelConfirmation.shownAsMade && PanelConfirmation.shownAsMade.address === sent.url) {
        PanelConfirmation.shownAsMade.putBack();
    }
    if (!sent.error) {
        toastMagic.warning(answer.message);
    }
}).on('ajaxComplete', function (event, xhr, sent) {
    if (PanelConfirmation.shownAsMade && PanelConfirmation.shownAsMade.address === sent.url) {
        PanelConfirmation.shownAsMade = null;
    }
});
