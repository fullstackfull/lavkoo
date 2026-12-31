// The catalogue: the place of a category moves with its number, and the window that deletes says what leaves and where the products go.
(() => {
    'use strict';

    const { ask, create, isStill, onStart, rearrange, valueOf, whenChanged } = window.lavkooPanels;

    // ---- a form says at its own fields what is still missing, before it is sent; the server asks again. What lies in another language or in a folded part is brought to light first.
    const asksFirst = (form) => {
        const nameOf = (field) => field.closest('.k-field, .k-line')?.querySelector('label')?.childNodes[0].textContent.trim() ?? '';
        const calm = (field) => { const line = field.closest('.k-field, .k-line'); line?.classList.remove('k-field--invalid'); line?.querySelector('[data-k-asked]')?.remove(); field.removeAttribute('aria-invalid'); };
        const bringToLight = (field) => {
            const sheet = field.closest('.tab-pane:not(.active)');
            if (sheet) form.querySelector(`[data-bs-target="#${sheet.id}"]`)?.click();
            const folded = field.closest('details:not([open])');
            if (folded) folded.open = true;
        };
        form.noValidate = true;
        form.addEventListener('submit', (event) => {
            const missing = [...form.elements].filter((field) => field.willValidate && !field.validity.valid);
            if (!missing.length) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            missing.forEach((field) => {
                calm(field);
                const line = field.closest('.k-field, .k-line');
                line?.classList.add('k-field--invalid');
                field.setAttribute('aria-invalid', 'true');
                const words = create('span', 'k-field__error', field.dataset.requiredMsg || `${nameOf(field)}: ${field.validationMessage}`);
                words.dataset.kAsked = '';
                words.setAttribute('role', 'alert');
                line?.append(words);
            });
            const [first] = missing;
            bringToLight(first);
            requestAnimationFrame(() => {
                (first.closest('.k-field, .k-line') ?? first).scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
                (first.closest('.k-field, .k-line')?.querySelector('[role="radiogroup"] input, .k-choices input') ?? first).focus({ preventScroll: true });
            });
        }, true);
        ['input', 'change'].forEach((kind) => form.addEventListener(kind, ({ target }) => { if (target.getAttribute('aria-invalid') && target.validity.valid) calm(target); }));
        form.addEventListener('reset', () => [...form.elements].forEach((field) => field.getAttribute('aria-invalid') && calm(field)));
    };

    // ---- where the new or changed one stands among those beside it
    const itsPlace = (place) => {
        const list = place.querySelector('ol');
        const own = list.querySelector('.is-it');
        const others = [...list.children].filter((one) => one !== own);
        let stood = '';
        const show = () => {
            const above = place.dataset.kItsPlace;
            const under = place.dataset.kUnder ?? (above ? valueOf(above, place) : '');
            const order = valueOf('priority', place);
            if (stood === `${under}|${order}`) return;
            stood = `${under}|${order}`;
            const beside = others.filter((one) => { one.hidden = Boolean(above) && one.dataset.kOf !== String(under); return !one.hidden; });
            const next = order === '' ? null : beside.find((one) => Number(one.dataset.kOrder) > Number(order));
            rearrange(list, () => list.insertBefore(own, next ?? null));
            place.hidden = !beside.length;
            const [box, at] = [list.getBoundingClientRect(), own.getBoundingClientRect()];
            list.scrollBy({ left: at.left + at.width / 2 - box.left - box.width / 2, behavior: isStill() ? 'auto' : 'smooth' });
        };
        whenChanged(place.closest('[data-k-bench]'), show);
    };

    // ---- the sub categories of the main one that was chosen
    const branches = (select) => {
        const under = document.getElementById('parent_id');
        const [asks] = under.options;
        let turn = 0;
        select.addEventListener('change', async () => {
            const mine = ++turn;
            under.disabled = true;
            const body = new FormData();
            body.append('id', select.value);
            try {
                const { html } = await ask(select.dataset.kBranches, { body });
                // The answer for a category that is no longer the chosen one comes too late.
                if (mine !== turn) return;
                under.innerHTML = html;
            } catch (error) {
                if (mine !== turn) return;
                under.replaceChildren(asks);
                window.toastMagic?.error(error.message);
            }
            under.disabled = false;
            under.dispatchEvent(new Event('change', { bubbles: true }));
        });
    };

    // ---- the filter shows a few of the main categories, and more when it is asked
    const moreOfThem = (button) => {
        let page = 2;
        button.addEventListener('click', async () => {
            button.disabled = true;
            const body = new FormData();
            body.append('page', page);
            body.append('old_categories', document.querySelector('[name="old_categories"]').value);
            try {
                const said = await ask(button.dataset.route, { body });
                page += 1;
                document.getElementById('load-more-categories-view').insertAdjacentHTML('beforeend', said.html);
                button.hidden = said.hiddenCount <= 0;
            } catch (error) {
                window.toastMagic?.error(error.message);
            }
            button.disabled = false;
        });
    };

    // ---- deleting a category or a brand: from here, so many, to there
    const leaving = (form) => {
        const window_ = form.closest('.modal');
        const send = form.querySelector('[type="submit"]');
        const asksWhere = form.querySelector('.k-leaving__places') !== null;
        const goes = Object.fromEntries([...form.querySelectorAll('[data-k-goes]')].map((part) => [part.dataset.kGoes, part]));
        const show = (part, address) => { if (!part) return; part.hidden = !address; if (address) part.src = address; };
        const goTo = (name, picture) => {
            if (!goes.name) return;
            goes.name.textContent = name || goes.name.dataset.kNothing;
            show(goes.picture, picture);
        };
        const choose = () => {
            const place = form.querySelector('.k-leaving__place:has(:checked)');
            goTo(place?.lastElementChild.textContent, place?.querySelector('img').src);
            send.disabled = !place;
        };
        window_.addEventListener('show.bs.modal', ({ relatedTarget }) => {
            const left = relatedTarget.dataset;
            form.reset();
            form.elements.id.value = left.kLeave;
            form.querySelectorAll('[data-k-leaves]').forEach((part) => {
                const said = left[part.dataset.kLeaves];
                part.tagName === 'IMG' ? show(part, said) : part.textContent = /^\d+$/.test(said) && part.classList.contains('k-num') ? Number(said).toLocaleString('en-US') : said;
            });
            const has = (name) => Number(left[name] || 0) > 0;
            form.querySelectorAll('[data-k-if]').forEach((part) => { part.hidden = part.dataset.kIf.startsWith('!') ? has(part.dataset.kIf.slice(1)) : !has(part.dataset.kIf); });
            form.classList.toggle('has-nothing', !has('products'));
            form.querySelectorAll('[data-k-place]').forEach((place) => { place.hidden = place.dataset.kPlace === left.kLeave; });
            send.textContent = asksWhere && has('products') ? send.dataset.kReady : send.dataset.kPlain;
            send.disabled = false;
            if (!asksWhere) goTo(left.above, left.abovePicture);
            else if (has('products')) choose();
        });
        form.addEventListener('change', choose);
        // The two lower heights are deleted by an address that answers instead of leading back.
        form.addEventListener('submit', async (event) => {
            if (form.dataset.kLeaving === '0') { send.disabled = true; return; }
            event.preventDefault();
            send.disabled = true;
            try {
                window.toastMagic?.success((await ask(form.action, { body: new FormData(form) })).message);
                setTimeout(() => location.reload(), 700);
            } catch (error) {
                window.toastMagic?.error(error.message);
                send.disabled = false;
            }
        });
    };

    onStart('[data-k-its-place]', itsPlace);
    onStart('[data-k-branches]', branches);
    onStart('.load-more-parent-categories', moreOfThem);
    // ---- what is kept about a brand, read beside the wall
    const about = (side) => side.addEventListener('show.bs.offcanvas', ({ relatedTarget }) => {
        const kept = document.querySelector(`template[data-k-about="${relatedTarget.dataset.kReads}"]`);
        side.querySelector('.offcanvas-body').replaceChildren(kept.content.cloneNode(true));
    });

    // ---- the line that names a new attribute also changes the name of one that is there
    const trait = (form) => {
        const again = form.querySelector('#cancel-edit-btn');
        const say = (state) => form.querySelectorAll('[data-k-new]').forEach((part) => { part.textContent = part.dataset[state]; });
        const isChanging = (row) => {
            document.querySelectorAll('.k-trait').forEach((one) => one.classList.toggle('is-open', one === row));
            say(row ? 'kChanged' : 'kNew');
            again.hidden = !row;
            form.querySelector('#reset-btn').hidden = Boolean(row);
        };
        const leave = () => { form.reset(); form.elements.attribute_id.value = ''; isChanging(null); };
        again.addEventListener('click', leave);
        document.querySelectorAll('.attribute-edit-btn').forEach((button) => button.addEventListener('click', async () => {
            try {
                const { id, name, translations } = await ask(button.dataset.action, { method: 'GET' });
                form.elements.attribute_id.value = id;
                form.querySelectorAll('.attribute-name-input').forEach((field) => {
                    field.value = translations.find((one) => one.locale === field.dataset.lang && one.key === 'name')?.value ?? (field.required ? name : '');
                    field.dispatchEvent(new Event('input', { bubbles: true }));
                });
                isChanging(button.closest('.k-trait'));
                form.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
                form.querySelector('.attribute-name-input').focus({ preventScroll: true });
            } catch (error) {
                window.toastMagic?.error(error.message);
            }
        }));
    };

    // A field of the products: a list is only written for one that is picked from a list, and what is written stands on the picture beside it.
    const fact = (form) => {
        const kind = form.elements.kind, picks = form.querySelector('[data-k-picks]'), look = document.querySelector('[data-k-fact-look]');
        const follow = () => form.querySelectorAll('[data-k-fact-choices]').forEach((part) => { part.hidden = kind.value !== 'choices'; });
        kind?.addEventListener('change', follow);
        kind && follow();
        if (!picks) return;
        const draw = () => {
            const names = [...picks.querySelectorAll('[data-k-pick-read]')].map((field) => field.value.trim()).filter(Boolean).slice(0, 9);
            look?.replaceChildren(...(names.length ? names.map((name) => Object.assign(document.createElement('bdi'), { textContent: name })) : [0, 1, 2].map(() => document.createElement('i'))));
        };
        picks.addEventListener('input', draw);
        form.querySelector('[data-k-pick-more]').addEventListener('click', () => {
            const one = form.querySelector('template').content.firstElementChild.cloneNode(true), key = `new-${Date.now()}`;
            one.querySelectorAll('input').forEach((field) => { field.name = field.name.replace('__key__', key); });
            picks.append(one);
            one.querySelector('input').focus();
        });
    };

    onStart('.k-brand-about', about);
    onStart('[data-k-fact]', fact);
    onStart('[data-k-trait-form]', trait);
    onStart('[data-k-sends]', (box) => box.addEventListener('change', () => box.form.requestSubmit()));
    onStart('[data-k-asks-first]', asksFirst);
    onStart('[data-k-leaving]', leaving);
})();
