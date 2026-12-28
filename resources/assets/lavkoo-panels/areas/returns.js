// What comes back: the windows of the three answers say at the field what is still missing, before anybody is asked whether they are sure.
(function () {
    'use strict';

    const mark = (field, words) => {
        const place = field.closest('.k-field');
        place.querySelector('.k-field__error')?.remove();
        field.toggleAttribute('aria-invalid', Boolean(words));
        if (!words) return;
        field.setAttribute('aria-invalid', 'true');
        place.append(Object.assign(document.createElement('span'), { className: 'k-field__error', role: 'alert', textContent: words }));
    };

    // Heard on the way down, for the handler that sends the form listens at the button itself.
    document.addEventListener('click', (event) => {
        const form = event.target.closest?.('.form-submit')?.closest('form[data-k-answers]');
        if (!form) return;
        const asked = [...form.querySelectorAll('[required]')], missing = asked.filter((field) => !field.value.trim());
        asked.forEach((field) => mark(field, missing.includes(field) ? form.dataset.kAnswers : ''));
        if (!missing.length) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        missing[0].focus();
    }, true);
    document.addEventListener('input', (event) => {
        if (event.target.matches?.('form[data-k-answers] [aria-invalid]') && event.target.value.trim()) mark(event.target, '');
    });
})();
