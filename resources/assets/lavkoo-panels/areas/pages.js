// What the shop says about itself.
(() => {
    'use strict';

    const { onStart, whenChanged } = window.lavkooPanels;

    // A page that takes its address from its title says so while the title is another one than the one that is kept.
    onStart('[data-k-title-moves]', (note) => whenChanged(note.closest('form'), (form) => {
        const title = note.closest('form').querySelector('[data-k-page-title]').value.trim();
        note.hidden = title === '' || title === note.dataset.kTitleMoves;
    }));

    // The editor writes into a field nobody sees and says nothing; the bar at the foot of the form has to hear of it.
    onStart('.k-folio-sheet .quill-editor', (editor) => {
        const field = editor.parentElement.querySelector('textarea');
        new MutationObserver(() => field.dispatchEvent(new Event('input', { bubbles: true }))).observe(editor, { childList: true, characterData: true, subtree: true });
    });

    // How many letters are still free under a promise.
    onStart('[data-k-letters]', (words) => {
        const left = words.parentElement.querySelector('[data-k-letters-left]');
        const tell = () => { left.textContent = `${words.value.length}/${words.maxLength}`; };
        words.addEventListener('input', tell);
        words.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        words.form.addEventListener('reset', () => setTimeout(tell));
        tell();
    });

    // A new card is written where it will stand; nothing has to be saved until there is one.
    onStart('[data-k-features]', (cards) => {
        const page = cards.closest('.content');
        const sheet = document.getElementById('k-feature-new');
        const save = page.querySelector('[data-k-features-save]');
        const none = page.querySelector('[data-k-features-none]');
        const count = () => {
            const isWritten = cards.querySelector('.k-feature--new') !== null;
            save.hidden = !isWritten;
            if (none) none.hidden = isWritten;
            cards.closest('form').dispatchEvent(new Event('input'));
        };
        let hears = document.querySelector('.upload-file') !== null;
        page.addEventListener('click', (event) => {
            if (event.target.closest('[data-k-not-this]')) {
                event.target.closest('.k-feature--new').remove();
                count();
            }
            if (!event.target.closest('[data-k-another]')) return;
            cards.append(sheet.content.cloneNode(true));
            if (!hears) window.initFileUpload?.();
            hears = true;
            count();
            cards.lastElementChild.querySelector('input[type="text"]').focus();
        });
    });

    // A mark that is pressed opens what belongs to it, one at a time; the page opens again where it was after it has been saved.
    onStart('[data-k-hearth]', (hearth) => {
        const marks = [...hearth.querySelectorAll('[data-k-opens]')];
        const open = (mark) => {
            marks.forEach((other) => other.setAttribute('aria-expanded', String(other === mark)));
            hearth.querySelectorAll('[data-k-found]').forEach((one) => { one.hidden = one.id !== mark.dataset.kOpens; });
            if (mark.dataset.kNetwork) hearth.querySelector('#social-media-name').value = mark.dataset.kNetwork;
            sessionStorage.setItem('k-hearth', mark.dataset.kNetwork || mark.querySelector('span:not(:first-child)').textContent);
        };
        marks.forEach((mark) => mark.addEventListener('click', () => open(mark)));
        // A link that is typed afresh still belongs to the mark that is open.
        hearth.addEventListener('reset', () => setTimeout(() => open(marks.find((mark) => mark.getAttribute('aria-expanded') === 'true'))));
        const last = sessionStorage.getItem('k-hearth');
        const first = marks.find((mark) => last && [mark.dataset.kNetwork, mark.querySelector('span:not(:first-child)').textContent].includes(last)) || marks[0];
        if (first) open(first);
    });

    // On a phone the page in small lies on its side; the part that is open has to be in sight.
    onStart('.k-invite__page', (page) => {
        if (page.scrollWidth > page.clientWidth) page.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
    });
})();
