/* A description the assistant wrote stands with a word under it until a person says it was read. Words that promise healing are named. */
(function () {
    'use strict';
    const watched = JSON.parse(document.currentScript.dataset.watched || '[]') || [];
    // Arabic is written with and without its small signs.
    const plain = text => text.toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[^\p{L}\p{M}\p{N}]+/gu, ' ');
    // A word of Latin letters is met at its beginning; Arabic joins what stands before a word to the word itself.
    const met = (text, word) => text.includes(/^[a-z]/i.test(word) ? ' ' + plain(word) : plain(word));

    window.sayWhoWroteIt = function (container) {
        if (!container) return;
        const field = container.querySelector('.quill-editor') || container;
        const note = $('<div class="k-word k-word--warning" role="status" data-written-by-the-assistant>');
        const about = $('<p>');
        const read = $('<button type="button" class="k-btn k-btn--ghost k-btn--small">').text(inTheirWords('I have read it'));

        $(container).nextAll('[data-written-by-the-assistant]').remove();
        note.append($('<div>').append($('<p>').text(inTheirWords('The assistant wrote this. Read it before it is saved: it may be wrong about the product.')), about, read));
        $(container).after(note);

        const look = function () {
            const text = plain(' ' + field.textContent + ' ');
            const found = watched.filter(word => met(text, word)).map(word => word.trim());
            about.prop('hidden', !found.length).text(found.length ? inTheirWords('These words promise that a product heals:') + ' ' + found.join(', ') : '');
        };
        const observer = new MutationObserver(look);
        observer.observe(field, {childList: true, characterData: true, subtree: true});
        look();
        read.on('click', function () {
            observer.disconnect();
            note.remove();
        });
    };
})();
