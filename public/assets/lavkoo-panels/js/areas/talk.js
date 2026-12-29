// The pages where people write to the shop: tickets, messages, letters.
(function () {
    'use strict';

    const panels = window.lavkooPanels, { isStill } = panels;
    const zipper = new URL('../../../back-end/js/js-zip/jszip.min.js', document.currentScript.src).href;
    const toast = (kind, words) => words && window.toastMagic?.[kind](words);

    // ---- the last word is what a conversation opens with, and a line of the list that is open is never out of sight
    const toTheLastWord = (said, behavior = 'auto') => said.scrollTo({ top: said.scrollHeight, behavior });
    panels.onStart('[data-k-said]', (said) => {
        toTheLastWord(said);
        said.querySelectorAll('img').forEach((picture) => picture.addEventListener('load', () => toTheLastWord(said), { once: true }));
    });
    panels.onStart('[data-k-list]', (list) => {
        const here = list.querySelector('.is-here');
        if (here) list.scrollTop = here.offsetTop - list.clientHeight / 3;
    });

    /** Puts what the server answered into the conversation. The last turn comes in as the answer that has just gone. */
    const say = (parley, html, hasJustGone) => {
        const said = parley.querySelector('[data-k-said]');
        said.innerHTML = html;
        panels.start(said);
        if (hasJustGone) said.querySelector('.k-said-day:last-of-type .k-spoke:last-child')?.classList.add('has-gone');
        toTheLastWord(said, hasJustGone && !isStill() ? 'smooth' : 'auto');
        said.querySelectorAll('img').forEach((picture) => picture.addEventListener('load', () => toTheLastWord(said), { once: true }));
    };

    /** The line of the list says the last word as well, and no longer waits for an answer. */
    const sayInTheList = (parley, words) => {
        const line = parley.querySelector('.k-parley__one.is-here'), first = line?.querySelector('.k-parley__first');
        if (!first) return;
        line.classList.remove('is-new');
        parley.querySelector('[data-k-answered]')?.prepend(line);     // a shop keeps those who still wait apart from those it answered
        first.querySelector('[data-k-ours]').hidden = false;
        first.lastElementChild.textContent = words;
        const at = [...parley.querySelectorAll('.k-spoke__at')].pop(), when = line.querySelector('time');
        if (at && when) { when.textContent = at.textContent; when.dateTime = at.dateTime; when.removeAttribute('title'); }
    };

    // ---- a ticket is open or closed everywhere at once: in the list, on its sheet and among what is known
    const setState = (ticket, state) => {
        document.querySelectorAll(`[data-k-ticket="${ticket}"]`).forEach((part) => { part.dataset.kState = state; });
        document.querySelectorAll(`[data-k-ticket-form="${ticket}"] [name="status"]`).forEach((box) => {
            box.checked = state === 'open';
            box.value = state === 'open' ? 'close' : 'open';
        });
    };
    window.jQuery?.(document).on('ajaxSuccess', (event, answer, asked) => {
        const ticket = asked.type === 'POST' && typeof asked.data === 'string' && new URLSearchParams(asked.data).get('id');
        const form = ticket && document.querySelector(`[data-k-ticket-form="${CSS.escape(ticket)}"]`);
        if (!form || new URL(asked.url, location.href).href !== form.action) return;
        setState(ticket, form.closest('[data-k-state]').dataset.kState === 'open' ? 'close' : 'open');
    });

    // ---- the answer
    panels.onStart('[data-k-answer]', (form) => {
        const parley = form.closest('[data-k-parley]'), words = form.querySelector('textarea'), send = form.querySelector('[type="submit"]');
        const along = form.querySelector('[data-k-along]'), one = form.querySelector('template'), left = form.querySelector('[data-k-left]');
        const pickers = [...form.querySelectorAll('input[type="file"]')], chosen = new Map(pickers.map((picker) => [picker, []]));
        const to = form.querySelector('#current-user-hidden-id'), begun = new Map();
        const isEmpty = () => !words.value.trim() && ![...chosen.values()].some((files) => files.length);

        const fit = () => {
            words.style.height = 'auto';
            words.style.height = `${words.scrollHeight}px`;
            if (left) {
                left.textContent = words.maxLength - words.value.length;
                left.classList.toggle('is-few', words.maxLength - words.value.length < 20);
            }
            send.disabled = isEmpty() || form.matches('.is-going');
        };

        // The field holds exactly the files that are shown, so the form also sends them by itself.
        const lay = () => {
            along.replaceChildren(...pickers.flatMap((picker) => chosen.get(picker).map((file) => {
                const line = one.content.firstElementChild.cloneNode(true), face = line.querySelector('span');
                if (/^(image|video)\//.test(file.type)) {
                    const seen = document.createElement(file.type.startsWith('video') ? 'video' : 'img');
                    seen.src = URL.createObjectURL(file);
                    face.append(seen);
                } else {
                    face.textContent = file.name.split('.').pop();
                }
                line.querySelector('bdi').textContent = file.name;
                line.querySelector('button').addEventListener('click', () => {
                    chosen.set(picker, chosen.get(picker).filter((other) => other !== file));
                    lay();
                });
                return line;
            })));
            along.hidden = !along.children.length;
            pickers.forEach((picker) => {
                const kept = new DataTransfer();
                chosen.get(picker).forEach((file) => kept.items.add(file));
                picker.files = kept.files;
            });
            fit();
        };

        pickers.forEach((picker) => picker.addEventListener('change', () => {
            const most = Number(picker.dataset.maxSize) * 1024 * 1024 || Infinity;
            const [small, large] = [[...picker.files].filter((file) => file.size <= most), [...picker.files].filter((file) => file.size > most)];
            large.forEach((file) => toast('error', `${file.name}: ${form.dataset.kTooLarge}`));
            chosen.set(picker, [...chosen.get(picker), ...small]);
            lay();
            const guide = form.parentElement.querySelector('details[data-k-guide]');
            if (guide) guide.open = true;
        }));
        words.addEventListener('input', fit);
        words.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter' || !(event.ctrlKey || event.metaKey)) return;
            event.preventDefault();
            if (!send.disabled) form.requestSubmit();
        });

        // What was begun for one person waits for them and never goes to another.
        form.addEventListener('k:to', ({ detail }) => {
            begun.set(to.value, { words: words.value, files: new Map(chosen) });
            to.value = detail;
            const draft = begun.get(detail);
            words.value = draft?.words ?? '';
            pickers.forEach((picker) => chosen.set(picker, draft?.files.get(picker) ?? []));
            lay();
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (isEmpty() || form.matches('.is-going')) return;
            const post = new XMLHttpRequest(), goesTo = to?.value;
            const inShort = words.value.trim() || (pickers.some((picker) => picker.accept.includes('.jpg') && chosen.get(picker).length) ? form.dataset.kPictureSent : form.dataset.kFileSent);
            const refuse = (answer) => toast('warning', answer?.message || (post.status === 413 ? form.dataset.kTooLarge : form.dataset.kNotSent));
            post.upload.addEventListener('progress', (sent) => { if (sent.lengthComputable) form.style.setProperty('--k-gone', sent.loaded / sent.total); });
            post.addEventListener('loadend', () => {
                form.classList.remove('is-going');
                let answer = null;
                try { answer = JSON.parse(post.responseText); } catch { /* a page instead of an answer is a refusal */ }
                if (post.status !== 200 || !answer?.chattingMessages) {
                    refuse(answer);
                    fit();
                    return;
                }
                if (to?.value !== goesTo) {
                    begun.delete(goesTo);
                    fit();
                    return;
                }
                say(parley, answer.chattingMessages, true);
                sayInTheList(parley, inShort);
                words.value = '';
                pickers.forEach((picker) => chosen.set(picker, []));
                lay();
                form.parentElement.querySelector('details[data-k-guide]')?.removeAttribute('open');
                const ticket = parley.querySelector('.k-parley__sheet').dataset.kTicket;
                if (ticket && answer.state) setState(ticket, answer.state);
                words.focus({ preventScroll: true });
            });
            post.open('POST', form.action);
            post.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            post.setRequestHeader('Accept', 'application/json');
            post.send(new FormData(form));
            form.style.setProperty('--k-gone', 0);
            form.classList.add('is-going');
            fit();
        });

        const emoji = form.querySelector('#trigger');
        if (emoji && window.picmoPopup) {
            // The library knows the names of the signs in English only, so nobody is offered a search that finds nothing in their language.
            const picker = window.picmoPopup.createPopup({ i18n: JSON.parse(emoji.dataset.kEmoji), showSearch: document.documentElement.lang.startsWith('en'), showPreview: false }, { referenceElement: emoji, triggerElement: emoji, position: 'top-start' });
            emoji.addEventListener('click', () => picker.toggle());
            picker.addEventListener('emoji:select', ({ emoji: sign }) => {
                words.setRangeText(sign, words.selectionStart, words.selectionEnd, 'end');
                words.focus();
                fit();
            });
        }
        fit();
    });

    // ---- another person is chosen and their conversation comes, without leaving the page
    panels.onStart('[data-k-people]', (list) => {
        const parley = list.closest('[data-k-parley]'), sheet = parley.querySelector('.k-parley__sheet');
        const people = [...list.querySelectorAll('[data-user-id]')];
        let asked = null;
        list.addEventListener('click', async (event) => {
            const person = event.target.closest('[data-user-id]');
            if (!person || person.getAttribute('aria-current') === 'true') return;
            people.forEach((other) => { other.removeAttribute('aria-current'); other.closest('li').classList.toggle('is-here', other === person); });
            person.setAttribute('aria-current', 'true');
            person.closest('li').classList.remove('is-new');
            person.scrollIntoView({ block: 'nearest', inline: 'center', behavior: isStill() ? 'auto' : 'smooth' });
            asked?.abort();
            asked = new AbortController();
            sheet.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(list.dataset.kPeople + person.dataset.userId, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: asked.signal });
                const answer = await response.json();
                if (!answer.userData) throw new Error('nobody');
                sheet.querySelector('#profile_name').innerHTML = answer.userData.name;       // written as text by the server
                sheet.querySelectorAll('.user-details-route').forEach((link) => { link.href = answer.userData.detailsRoute; });
                parley.querySelector('[data-k-known]').innerHTML = answer.known;
                sheet.querySelector('[data-k-answer]').dispatchEvent(new CustomEvent('k:to', { detail: person.dataset.userId }));
                say(parley, answer.chattingMessages, false);
                sheet.removeAttribute('aria-busy');
                if (sheet.getBoundingClientRect().bottom > window.innerHeight) sheet.scrollIntoView({ block: 'end', behavior: isStill() ? 'auto' : 'smooth' });
            } catch (fault) {
                if (fault.name === 'AbortError') return;
                sheet.removeAttribute('aria-busy');
                const reads = sheet.querySelector('#current-user-hidden-id')?.value;     // the sheet still belongs to the person before
                people.forEach((other) => {
                    const isHere = other.dataset.userId === reads;
                    isHere ? other.setAttribute('aria-current', 'true') : other.removeAttribute('aria-current');
                    other.closest('li').classList.toggle('is-here', isHere);
                });
                toast('error', list.dataset.kNotRead);
            }
        });

        const search = parley.querySelector('#myInput'), nobody = parley.querySelector('[data-k-nobody]');
        const find = () => {
            const sought = search.value.trim().toLowerCase();
            const shown = people.filter((person) => {
                const isSought = person.textContent.toLowerCase().includes(sought);
                person.closest('li').hidden = !isSought;
                return isSought;
            });
            nobody.hidden = shown.length > 0;
        };
        search?.addEventListener('input', find);
        search?.form.addEventListener('submit', (event) => { event.preventDefault(); find(); });
    });

    // ---- a letter goes out once, however often the button is pressed while the post is slow
    const letter = document.querySelector('[data-k-letter-answer]');
    const isGoingOut = (isOut) => {
        letter.classList.toggle('is-sending', isOut);
        letter.querySelector('[type="submit"]').disabled = isOut;
    };
    letter?.addEventListener('submit', () => isGoingOut(true));
    if (letter) window.addEventListener('pageshow', (event) => event.persisted && isGoingOut(false));

    // ---- everything somebody sent, in one file
    document.addEventListener('click', async (event) => {
        const keep = event.target.closest('[data-k-keep-all]');
        if (!keep) return;
        keep.disabled = true;
        try {
            if (!window.JSZip) {
                await new Promise((done) => {
                    const script = Object.assign(document.createElement('script'), { src: zipper, onload: done, onerror: done });
                    document.head.append(script);
                });
            }
            const pictures = [...keep.parentElement.querySelectorAll('[data-k-src]')].map((picture) => picture.dataset.kSrc);
            const zip = new window.JSZip();
            const kept = await Promise.all(pictures.map(async (address, at) => {
                const file = await fetch(address);
                if (file.ok) zip.file(`${at + 1}-${decodeURIComponent(address.split('/').pop().split('?')[0])}`, await file.blob());
                return file.ok;
            }));
            if (!kept.includes(true)) throw new Error('none of the files arrived');
            const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(await zip.generateAsync({ type: 'blob' })), download: 'files.zip' });
            link.click();
            URL.revokeObjectURL(link.href);
            // What arrived is handed over, and that something is missing from it is said.
            if (kept.includes(false)) toast('error', window.inTheirWords('An unexpected error occurred. Please try again.'));
        } catch {
            toast('error', window.inTheirWords('An unexpected error occurred. Please try again.'));
        } finally {
            keep.disabled = false;
        }
    });
})();
