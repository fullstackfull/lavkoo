// The magazine: its contents are counted anew when a switch was turned, and what is written is shown as the shop prints it.
(() => {
    'use strict';

    const { isStill, onStart, saidBy, whenChanged } = window.lavkooPanels;

    const contents = (list) => {
        window.jQuery(document).ajaxSuccess((event, answer, asked) => {
            if (!list.isConnected || !/\/blog\/.*status/.test(asked.url)) return;
            fetch(window.location.href).then((page) => (page.ok ? page.text() : '')).then((page) => {
                const counted = new DOMParser().parseFromString(page, 'text/html').querySelector('.k-mag__contents');
                if (counted) list.replaceChildren(...counted.children);
            }).catch(() => {});
        });
    };

    // ---- the sheet that is written on
    const LARGEST = 46;
    const SMALLEST = 21;
    const WORDS_IN_A_MINUTE = 200;
    const RARE_TOOLS = ['.ql-font', '.ql-size', '.ql-color', '.ql-script', '.ql-indent', '.ql-direction', '.ql-table', '.ql-header[value="1"]'];
    const say = (sentence) => window.inTheirWords(sentence);

    // A title is one paragraph as long as it likes. It takes the lines it needs and is set smaller when it needs more than two.
    const setTitle = (field) => {
        if (/[\r\n]/.test(field.value)) field.value = field.value.replace(/\s*[\r\n]+\s*/g, ' ');
        if (!field.offsetParent) return;
        const largest = Math.min(LARGEST, field.clientWidth / 13);
        const setIn = (size) => {
            field.style.setProperty('--k-letters', `${size}px`);
            field.style.height = 'auto';
            field.style.height = `${field.scrollHeight}px`;
            return field.scrollHeight / size;
        };
        if (setIn(largest) > 3.4) setIn(Math.max(SMALLEST, largest * .74));
    };

    // The tools of the text that are seldom used come when they are asked for.
    const layTools = (toolbar) => {
        RARE_TOOLS.forEach((tool) => toolbar.querySelector(tool)?.closest('.ql-formats')?.classList.add('is-rare'));
        toolbar.querySelector('.ql-formula')?.classList.add('is-rare');
        toolbar.querySelectorAll('.ql-header .ql-picker-item, .ql-header .ql-picker-label').forEach((kind) => {
            kind.dataset.label = kind.dataset.value ? `${say('Heading')} ${kind.dataset.value}` : say('Plain text');
        });
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'k-manu__more';
        const show = (isOpen) => { toolbar.classList.toggle('has-all', isOpen); more.setAttribute('aria-expanded', String(isOpen)); more.textContent = say(isOpen ? 'Fewer tools' : 'More tools'); };
        more.addEventListener('click', () => show(!toolbar.classList.contains('has-all')));
        show(false);
        toolbar.append(more);
    };

    const manuscript = (form) => {
        const part = (name) => form.querySelector(`[data-k-proof-part="${name}"]`);
        const sheet = () => form.querySelector('.form-system-language-form:not(.d-none)');
        const titleField = () => sheet()?.querySelector('[name^="title"]');
        const editor = () => form.querySelector('.form-system-description-language-form:not(.d-none) .ql-editor');
        const outline = form.querySelector('[data-k-outline]');
        let laid = '';

        const goTo = (heading) => {
            heading.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
            heading.classList.remove('is-found-here');
            requestAnimationFrame(() => heading.classList.add('is-found-here'));
            setTimeout(() => heading.classList.remove('is-found-here'), 1600);
        };
        const listHeadings = (headings) => outline.replaceChildren(...headings.map((heading) => {
            const line = document.createElement('li');
            const way = document.createElement('button');
            way.type = 'button';
            way.append(Object.assign(document.createElement('bdi'), { textContent: heading.textContent.trim() }));
            way.addEventListener('click', () => goTo(heading));
            line.append(way);
            return line;
        }));
        const count = (text) => {
            const words = text.split(/\s+/).filter(Boolean).length;
            form.querySelector('[data-k-tally="words"]').textContent = words.toLocaleString('en');
            form.querySelector('[data-k-tally="minutes"]').textContent = words ? Math.max(1, Math.round(words / WORDS_IN_A_MINUTE)) : 0;
        };
        const fill = (name, words) => { part(name).textContent = words; part(name).hidden = !words && name !== 'title'; };
        const printIt = (title, page, headings) => {
            fill('title', title);
            fill('topic', saidBy('blog_category', form));
            fill('writer', saidBy('writer', form));
            fill('day', saidBy('publish_date', form, 'day'));
            form.querySelector('[data-k-proof-by]').hidden = !saidBy('writer', form);
            const cover = form.querySelector('.k-manu__cover .upload-file-img');
            const isThere = Boolean(cover?.getAttribute('src'));
            part('cover').hidden = !isThere;
            if (isThere && part('cover').src !== cover.src) part('cover').src = cover.src;
            if (page && laid !== page.innerHTML) { laid = page.innerHTML; part('text').innerHTML = laid; }
            part('links').replaceChildren(...headings.map((heading) => Object.assign(document.createElement('li'), { textContent: heading.textContent, dir: 'auto' })));
            part('links').closest('nav').hidden = !headings.length;
        };
        const showFound = (title, text) => {
            const first = text.length > 160 ? `${text.slice(0, 157)}…` : text;
            form.querySelectorAll('[data-k-found="title"]').forEach((line) => { line.textContent = saidBy('meta_title', form) || title || '…'; });
            form.querySelectorAll('[data-k-found="text"]').forEach((line) => { line.textContent = saidBy('meta_description', form) || first || line.dataset.kNone; });
        };
        const show = () => {
            const field = titleField();
            const page = editor();
            const text = (page?.innerText ?? '').replace(/\u00a0/g, ' ').trim();
            const headings = [...(page?.querySelectorAll('h2') ?? [])].filter((heading) => heading.textContent.trim());
            if (field) setTitle(field);
            count(text);
            listHeadings(headings);
            printIt(field?.value.trim() ?? '', page, headings);
            showFound(field?.value.trim() ?? '', text.replace(/\s+/g, ' '));
        };

        const begin = () => {
            form.querySelectorAll('.ql-toolbar').forEach(layTools);
            form.querySelectorAll('.ql-editor').forEach((page) => {
                page.dataset.placeholder = page.closest('.quill-editor').dataset.kAsks;
                page.setAttribute('aria-label', page.dataset.placeholder);
                const kept = page.closest('.outline-wrapper').querySelector('textarea');
                new MutationObserver(() => setTimeout(() => kept.dispatchEvent(new Event('input', { bubbles: true })), 0)).observe(page, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['src', 'href'] });
            });
            show();
            const cover = form.querySelector('.k-manu__cover .upload-file-img');
            if (cover) new MutationObserver(show).observe(cover, { attributes: true, attributeFilter: ['src'] });
            window.addEventListener('resize', () => titleField() && setTitle(titleField()));
            document.fonts?.ready.then(show);
        };
        // The editor is laid into its place by its own script, before or after this one.
        const waiting = new MutationObserver(() => {
            if (form.querySelectorAll('.ql-editor').length < form.querySelectorAll('.quill-editor').length) return;
            waiting.disconnect();
            setTimeout(begin, 0);
        });
        form.querySelector('.ql-editor') ? begin() : waiting.observe(form, { childList: true, subtree: true });

        whenChanged(form, show);
        document.querySelectorAll('[data-k-proof]').forEach((way, place, ways) => way.addEventListener('click', () => {
            form.dataset.kManuscript = way.dataset.kProof;
            ways.forEach((other) => other.setAttribute('aria-pressed', String(other === way)));
            show();
        }));
    };

    // ---- the first page of the blog, laid anew for every order that is chosen
    const FIRST_PAGE = 7;
    const inOrder = (part) => {
        const said = part.querySelector('[data-k-order-as]');
        const chosen = (form) => (form.elements.custom_sorting_status.checked ? form.querySelector('[name="sort_by"]:checked').value : 'house');
        const forms = [...part.querySelectorAll('[data-k-order-form]')].map((form) => ({ form, list: part.querySelector(`[data-k-order-list="${form.dataset.kOrderForm}"]`), kept: chosen(form) }));
        const lay = (list, order) => {
            if (!list || list.dataset.kSays === order) return;
            const lines = [...list.children].map((line) => [JSON.parse(line.dataset.kPlaces)[order], line]).sort(([one], [other]) => one - other);
            window.lavkooPanels.rearrange(list, () => lines.forEach(([place, line]) => {
                line.hidden = place > FIRST_PAGE;
                const number = line.querySelector('[data-k-place]');
                if (number) number.textContent = place;
                list.append(line);
            }));
            list.dataset.kSays = order;
        };
        const follow = () => {
            forms.forEach(({ form, list }) => lay(list, chosen(form)));
            const isAsNow = forms.every(({ form, kept }) => chosen(form) === kept);
            said.textContent = isAsNow ? said.dataset.kNow : said.dataset.kThen;
            said.classList.toggle('is-then', !isAsNow);
        };
        part.addEventListener('change', () => setTimeout(follow));
        follow();
    };

    // ---- the card of the app speaks the language whose words are being written
    const speakAsWritten = (page) => page.addEventListener('click', (event) => {
        const tab = event.target.closest('.form-system-language-tab');
        if (tab) page.querySelectorAll('[data-k-in]').forEach((said) => { said.hidden = `${said.dataset.kIn}-link` !== tab.id; });
    });

    onStart('.k-invite', speakAsWritten);
    onStart('.k-mag__contents', contents);
    onStart('[data-k-order]', inOrder);
    onStart('.k-manu', manuscript);
})();
