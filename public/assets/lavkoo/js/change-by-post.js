/**
 * A link that changes something asks by POST with the token of the page, so no other site can ask it in the visitor's name.
 *
 * <a href="..." data-by-post> is enough; `changeByPost(address)` is the same for a script that has already asked the person.
 */
(function () {
    'use strict';

    window.changeByPost = function (address) {
        const token = document.querySelector('meta[name="csrf-token"], meta[name="_token"]');
        const form = document.createElement('form');
        const field = document.createElement('input');
        form.method = 'POST';
        form.action = address;
        form.hidden = true;
        field.type = 'hidden';
        field.name = '_token';
        field.value = token ? token.content : '';
        form.appendChild(field);
        document.body.appendChild(form);
        HTMLFormElement.prototype.submit.call(form);
    };

    document.addEventListener('click', function (event) {
        const link = event.target.closest && event.target.closest('[data-by-post]');
        const address = link && link.getAttribute('href');
        if (!address || event.defaultPrevented || /^(javascript:|#)/.test(address)) {
            return;
        }
        event.preventDefault();
        window.changeByPost(address);
    });
})();
