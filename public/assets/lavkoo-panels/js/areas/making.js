// The making of a product: the thing itself on the stage beside the form, its colours and kinds, and the way to what is still missing.
(() => {
    'use strict';

    const { onStart, start, create, isStill, isRtl, whenChanged, valueOf, pour } = window.lavkooPanels;
    const $ = window.jQuery;
    const EASE = 'cubic-bezier(.2, .8, .2, 1)';
    const lead = (element, block = 'center') => element.scrollIntoView({ block, behavior: isStill() ? 'auto' : 'smooth' });
    const isShown = (element) => element.offsetParent !== null;

    // ---- the page: what the two halves of the form do to each other
    onStart('[data-k-making]', (page) => {
        const form = page.querySelector('#product_form');
        const title = form.querySelector('#meta_title');
        const name = form.querySelector('.product-title-default-language');
        const isNew = !form.querySelector('#product_id');

        // A kind of product that does not come in kinds keeps its lines folded away.
        const fold = (toggle, isMoving) => {
            const content = $(toggle).closest('.variation_wrapper').find('.product_variation_content');
            if (toggle.checked) content.removeClass('d--none').stop(true, true).slideDown(isMoving ? 220 : 0);
            else content.stop(true, true).slideUp(isMoving ? 220 : 0, () => content.addClass('d--none'));
        };
        form.querySelectorAll('.product_variation_toggle').forEach((toggle) => fold(toggle, false));
        $(form).on('change', '.product_variation_toggle', (event) => fold(event.target, !isStill()));

        // The name serves as the title for the search engines until somebody has written one, and a title that was written once stays.
        if (title.value.trim() !== '' && title.value.trim() !== name?.value.trim()) $(title).data('manual', true);
        title.addEventListener('input', () => $(title).data('manual', title.value.trim() !== ''));

        // The lists below the category come from the server. What they bring at first was chosen long ago, and an empty one asks in its own words.
        let isChosenByHand = false;
        $(form).on('select2:select', '#category_id, #sub-category-select', () => { isChosenByHand = true; });
        form.querySelectorAll('#sub-category-select, #sub-sub-category-select').forEach((list) => new MutationObserver(() => {
            const ask = list.options[0];
            if (ask?.disabled && ask.textContent !== list.dataset.placeholder) ask.textContent = list.dataset.placeholder;
            $(list).trigger('change.select2');
            if (!isChosenByHand) list.dispatchEvent(new CustomEvent('k-form:filled', { bubbles: true }));
        }).observe(list, { childList: true }));

        // The first picture serves for a shared link until another is chosen.
        if (isNew) $(form).on('change', 'input[name="image"]', (event) => {
            const [file] = event.target.files;
            const meta = form.querySelector('input[name="meta_image"]');
            if (!file || !meta || meta.files.length) return;
            const carried = new DataTransfer();
            carried.items.add(file);
            meta.files = carried.files;
            meta.dispatchEvent(new Event('change', { bubbles: true }));
        });
        $(form).on('click', '.remove-addition-image-for-product-gallery', (event) => $(event.currentTarget).closest('.upload-file').remove());

        // Pictures, editors, tags and kinds are drawn by many hands: to begin again is to open the empty page again.
        if (isNew) form.addEventListener('reset', () => location.replace(location.pathname + location.search));

        // What comes from the server later is started like the rest of the page.
        new MutationObserver(() => start(form)).observe(form.querySelector('#sku_combination'), { childList: true });

        // ---- the way to what is missing
        const clear = (line) => { line?.classList.remove('is-missing'); line?.querySelector(':scope > .k-field__error[data-k-told]')?.remove(); };
        const lineOf = (field) => field.closest('.k-field, .k-line, .k-print, .k-matrix td') || field.parentElement;
        const show = (field) => {
            const pane = field.closest('.tab-pane:not(.active)');
            if (pane) page.querySelector(`[href="#${pane.id}"]`)?.click();
            const folded = field.closest('.form-system-language-form.d-none'); // the tabs of a shop's own bench
            if (folded) document.getElementById([...folded.classList].find((name) => /^(?!form-).+-form$/.test(name)).replace(/form$/, 'link'))?.click();
            const fold = field.closest('details:not([open])');
            if (fold) fold.open = true;
        };
        const tell = (field, words) => {
            show(field);
            const line = lineOf(field);
            clear(line);
            line.classList.add('is-missing');
            if (words) {
                const told = create('span', 'k-field__error', words);
                told.dataset.kTold = '';
                told.setAttribute('role', 'alert');
                line.append(told);
            }
            return line;
        };
        ['input', 'change'].forEach((event) => form.addEventListener(event, ({ target }) => clear(target.closest('.is-missing'))));
        const goTo = (line, field) => {
            lead(line);
            const place = [field, line.querySelector('.ql-editor'), line.querySelector('input:not([type="hidden"]), select, textarea')].find((one) => one && isShown(one) && !one.classList.contains('select2-hidden-accessible'));
            setTimeout(() => place?.focus({ preventScroll: true }), isStill() ? 0 : 380);
        };
        const isEmpty = (field) => (field.type === 'file' ? !field.files.length : field.tagName === 'SELECT' ? !field.value || (field.selectedOptions[0]?.disabled ?? true) : field.value.replace(/<[^>]*>|&nbsp;/g, '').trim() === '');
        const wanted = () => {
            const always = '.product-title-default-language, .product-description-default-language, [name="image"]';
            const empty = [...form.elements].filter((field) => {
                if (field.disabled || ['hidden', 'checkbox', 'fieldset', 'submit', 'button', 'reset'].includes(field.type) || !isEmpty(field)) return false;
                if (field.matches('[name="image"]')) return isNew;
                return field.matches(always) || (field.required && isShown(lineOf(field)));
            });
            const groups = [...form.querySelectorAll('[data-k-needs]')].filter((group) => isShown(group) && !hasColourPictures() && ![...group.querySelectorAll('input')].some((field) => field.value !== ''));
            return [...empty, ...groups].sort((one, other) => (one.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
        };
        const hasColourPictures = () => form.querySelectorAll('#color-wise-image-section .k-print').length > 0;
        document.addEventListener('click', (event) => {
            if (!event.target.closest?.('.product-add-requirements-check')) return;
            const missing = wanted();
            if (!missing.length) return;
            event.stopPropagation();
            event.preventDefault();
            missing.forEach((field) => tell(field, field.dataset.requiredMsg ?? field.querySelector?.('[data-required-msg]')?.dataset.requiredMsg ?? page.dataset.kNeeded));
            const first = missing.find((field) => isShown(lineOf(field))) ?? missing[0];
            goTo(first.matches('[data-k-needs]') ? first : lineOf(first), first);
        }, true);
        // What the server refused is said beside the field it speaks of, and the first of them is shown.
        document.addEventListener('k-form:refused', ({ detail }) => {
            const told = [...detail].map(({ code, message }) => {
                const field = [...form.elements].find((one) => one.type !== 'hidden' && [code, `${code}[]`].includes(one.name));
                return field && [tell(field, message), field];
            }).filter(Boolean);
            if (told.length) goTo(...told[0]);
        });
    });

    // ---- the stage
    onStart('[data-k-stage]', (room) => {
        const form = document.getElementById('product_form');
        const part = (name) => room.querySelector(`[data-k-stage-${name}]`);
        const [off, gone, colours, sizes, stock, left, state, handed, papers] = ['off', 'gone', 'colours', 'sizes', 'stock', 'left', 'state', 'handed', 'papers'].map(part);
        const buttons = [...room.closest('.k-look').querySelectorAll('[data-k-stage-view]')];
        const bottle = stock.querySelector('[data-k-bottle]');
        const limit = Number(stock.dataset.limit);
        const brand = room.querySelector('.k-stage__brand');
        let stood = '';

        // The same thing in another frame: the photograph travels from where it hung to where it hangs now.
        buttons.forEach((button) => button.addEventListener('click', () => {
            if (room.dataset.view === button.dataset.kStageView) return;
            const photo = room.querySelector('.k-stage__photo'), from = photo.getBoundingClientRect();
            room.dataset.view = button.dataset.kStageView;
            buttons.forEach((one) => one.setAttribute('aria-pressed', String(one === button)));
            if (isStill()) return;
            const to = photo.getBoundingClientRect();
            photo.animate([{ transformOrigin: '0 0', transform: `translate(${from.left - to.left}px, ${from.top - to.top}px) scale(${from.width / to.width}, ${from.height / to.height})` }, { transformOrigin: '0 0', transform: 'none' }], { duration: 460, easing: EASE });
            room.querySelectorAll('.k-stage__says > *, .k-window__bar').forEach((line, place) => line.animate([{ opacity: 0, transform: 'translateY(10px)' }, { opacity: 1, transform: 'none' }], { duration: 300, delay: 90 + place * 28, easing: EASE, fill: 'backwards' }));
        }));

        // The price is written by the shop itself, in the money of the chosen market; here it is only asked for.
        const price = part('price');
        const [now, before] = [price.querySelector('[data-k-price-now]'), price.querySelector('[data-k-price-before]')];
        const figures = () => new URLSearchParams({ ...(price.dataset.product ? { product_id: price.dataset.product } : {}), ...Object.fromEntries(['unit_price', 'discount', 'discount_type', 'storefront_country'].map((name) => [name, valueOf(name, room)]).filter(([, value]) => value !== '')) }).toString();
        let asked = figures(), waits, running;
        const askThePrice = () => {
            const wanted = figures();
            if (wanted === asked) return;
            asked = wanted;
            clearTimeout(waits);
            running?.abort();
            price.setAttribute('aria-busy', 'true');
            waits = setTimeout(async () => {
                running = new AbortController();
                try {
                    const answer = await fetch(`${price.dataset.asks}?${wanted}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: running.signal });
                    if (!answer.ok) return;
                    const said = await answer.json();
                    now.textContent = said.price;
                    before.hidden = said.before === null;
                    before.firstElementChild.textContent = said.before ?? '';
                    off.hidden = said.off === null;
                    off.firstElementChild.textContent = said.off ?? '';
                    form.querySelectorAll('[data-k-sign]').forEach((sign) => { sign.textContent = said.sign; });
                    const unit = form.querySelector('.discount-amount-symbol');
                    unit.dataset.currency = said.sign;
                    if (valueOf('discount_type', room) === 'flat') unit.textContent = said.sign;
                } catch (stopped) {
                    if (stopped.name !== 'AbortError') throw stopped;
                } finally {
                    if (wanted === asked) price.removeAttribute('aria-busy');
                }
            }, 280);
        };

        const follow = () => {
            askThePrice();
            const isThing = valueOf('product_type', room) !== 'digital';

            const chosen = isThing && document.getElementById('product-color-switcher').checked ? [...document.querySelector('[name="colors[]"]').selectedOptions] : [];
            colours.replaceChildren(...chosen.slice(0, 7).map((option) => { const dot = create('i'); dot.style.setProperty('--k-colour', option.value); return dot; }), ...(chosen.length > 7 ? [create('b', '', `+${chosen.length - 7}`)] : []));
            const kinds = [...form.querySelectorAll(isThing ? '[name^="choice_options_"]' : '[name^="extensions_options_"]')].flatMap((field) => field.value.split(',')).map((value) => value.trim()).filter(Boolean);
            sizes.replaceChildren(...kinds.slice(0, 6).map((value) => create('i', '', value)));

            stock.hidden = !isThing;
            handed.hidden = isThing;
            brand.hidden = !isThing; // a file is kept without a brand
            if (!isThing) {
                const file = form.querySelector('[name="digital_file_ready"]')?.files[0]?.name ?? form.querySelector('.document-existing-file')?.dataset.fileName ?? '';
                const endings = (kinds.length ? kinds : [file.split('.').slice(1).pop() ?? '']).slice(0, 3);
                if (papers.dataset.shows !== endings.join()) {
                    papers.dataset.shows = endings.join();
                    papers.replaceChildren(...endings.map((ending) => { const paper = create('span', 'k-file__paper'); paper.append(create('b', '', ending.slice(0, 5).toUpperCase())); return paper; }));
                }
            }
            const count = Math.max(0, parseInt(valueOf('current_stock', room), 10) || 0);
            gone.hidden = !isThing || count > 0;
            const now = count === 0 ? 'gone' : count <= limit ? 'low' : 'full';
            const level = now === 'low' ? .08 + (.22 * count) / limit : Math.min(1, .3 + (.7 * (count - limit)) / (limit * 4));
            left.textContent = String(count);
            state.textContent = stock.dataset[now];
            stock.dataset.state = now;
            if (stood !== `${now}${level}`) { stood = `${now}${level}`; pour(bottle, { level: now === 'gone' ? 0 : Math.round(level * 100) / 100, state: now }); }
        };
        const called = room.querySelector('.k-stage__name');
        const measure = () => { called.classList.remove('is-cut'); called.classList.toggle('is-cut', called.scrollHeight > called.clientHeight + 2); };
        new MutationObserver(measure).observe(called, { childList: true });
        new ResizeObserver(measure).observe(called.parentElement);
        whenChanged(form, follow);
        // The stock of a product that comes in kinds is their sum, which the page writes into its field without a word.
        $(document).on('ajaxComplete', () => setTimeout(follow, 30));
    });

    // ---- the colours: each chosen one with its name, the rest in a box that opens. The list of the form keeps the answer.
    onStart('[data-k-swatches]', (host) => {
        const select = host.querySelector('select');
        select.classList.add('k-is-spoken-for');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;
        const box = create('div', 'k-swatches__box');
        const find = create('input', 'form-control');
        Object.assign(find, { type: 'search', placeholder: host.dataset.kFind, autocomplete: 'off' });
        find.setAttribute('aria-label', host.dataset.kFind);
        find.setAttribute('form', 'k-of-no-form');
        const all = create('div', 'k-swatches__all');
        const none = create('p', 'k-field__hint', host.dataset.kNone);
        const drawn = () => {
            all.replaceChildren(...[...select.options].map((option) => {
                const swatch = create('button', 'k-swatch');
                swatch.type = 'button';
                swatch.style.setProperty('--k-colour', option.value);
                swatch.append(create('i'), create('bdi', '', option.textContent.trim()));
                swatch.addEventListener('click', () => {
                    option.selected = !option.selected;
                    ['input', 'change'].forEach((name) => select.dispatchEvent(new Event(name, { bubbles: true })));
                });
                return swatch;
            }));
        };
        const narrow = () => {
            const asked = find.value.trim().toLowerCase();
            [...all.children].forEach((swatch) => { swatch.hidden = !swatch.textContent.toLowerCase().includes(asked); });
            none.hidden = [...all.children].some((swatch) => !swatch.hidden);
        };
        find.addEventListener('input', (event) => { event.stopPropagation(); narrow(); });
        find.addEventListener('keydown', (event) => event.key === 'Enter' && event.preventDefault());
        drawn();
        if (select.options.length > 24) box.append(find);
        box.append(all, none);
        select.before(box);
        whenChanged(select, () => {
            if (all.children.length !== select.options.length) drawn();
            [...select.options].forEach((option, place) => all.children[place].setAttribute('aria-pressed', String(option.selected)));
            narrow();
        });
    });

    // ---- the kinds of a product, a line to each
    onStart('[data-k-matrix]', (matrix) => {
        const colours = new Map([...(document.querySelector('[name="colors[]"]')?.options ?? [])].map((option) => [option.textContent.trim().replace(/\s+/g, ''), option.value]));
        const said = new Map([...document.querySelectorAll('[name^="choice_options_"]')].flatMap((field) => field.value.split(',')).map((value) => [value.trim().replace(/\s+/g, ''), value.trim()]));
        matrix.querySelectorAll('[data-k-kind]').forEach((name) => {
            // The code of a kind is written without its spaces; it is said as the form says it.
            const parts = name.dataset.kKind.split('-').map((one) => said.get(one) ?? one);
            const colour = colours.get(parts[0].replace(/\s+/g, ''));
            const row = name.closest('tr');
            if (colour) {
                const dot = create('i');
                dot.style.setProperty('--k-colour', colour);
                parts[0] = [...document.querySelector('[name="colors[]"]').options].find((option) => option.value === colour).textContent.trim();
                name.replaceChildren(dot);
            } else name.replaceChildren();
            const words = create('bdi', '', parts.join(isRtl() ? '، ' : ', '));
            const total = create('small');
            name.append(words, total);
            const sum = () => {
                const [price, stock] = ['price_', 'qty_'].map((field) => row.querySelector(`[name^="${field}"]`).value || '…');
                const money = create('span', 'k-num'), sign = create('i', '', row.querySelector('.k-unit__of').textContent);
                sign.dataset.kSign = '';
                money.append(sign, `\u00a0${price}`);
                const amount = create('span', '', `${matrix.dataset.kStock}\u00a0`);
                amount.append(create('b', 'k-num', stock));
                total.replaceChildren(money, amount);
            };
            row.addEventListener('input', sum);
            sum();
            name.addEventListener('click', () => { const isOpen = row.classList.toggle('is-open'); name.setAttribute('aria-expanded', String(isOpen)); });
        });
        const asked = [...matrix.querySelectorAll('[data-k-all]')];
        const write = matrix.querySelector('[data-k-write-all]');
        const isReady = () => { write.disabled = !asked.some((field) => field.value !== '' && field.checkValidity()); };
        asked.forEach((field) => {
            field.addEventListener('input', isReady);
            field.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); write.click(); } });
        });
        write.addEventListener('click', () => {
            asked.filter((field) => field.value !== '' && field.checkValidity()).forEach((field) => matrix.querySelectorAll(`tbody [name^="${field.dataset.kAll}"]`).forEach((cell, place) => {
                cell.value = field.value;
                cell.dispatchEvent(new Event('input', { bubbles: true }));
                if (!isStill()) cell.animate([{ transform: 'translateY(-7px)', opacity: .2 }, { transform: 'none', opacity: 1 }], { duration: 260, delay: Math.min(place, 12) * 34, easing: EASE, fill: 'backwards' });
            }));
            window.updateProductQuantity?.();
            asked.forEach((field) => { field.value = ''; });
            isReady();
        });
    });
    document.addEventListener('input', (event) => { if (event.target.matches?.('.k-matrix [name^="qty_"]')) window.updateProductQuantity?.(); });

    // ---- a file has a shape, and once it is there it says its name
    onStart('[data-k-file]', (file) => {
        const field = file.querySelector('input[type="file"]');
        const show = () => file.classList.toggle('is-there', field.files.length > 0);
        field.addEventListener('change', show);
        file.querySelector('.zip-remove-btn')?.addEventListener('click', () => file.classList.remove('is-there'));
        ['dragenter', 'dragleave', 'drop'].forEach((name) => file.addEventListener(name, () => file.classList.toggle('is-over', name === 'dragenter')));
    });

    // ---- what is offered beside it, in the order it was picked
    onStart('[data-k-together]', (host) => {
        const kept = host.querySelector('input[type="hidden"]');
        const list = host.querySelector('.k-together__chosen');
        const ask = host.querySelector('input[type="search"]');
        const found = host.querySelector('.k-together__found');
        const names = new Map();
        const stored = kept.value;
        const ids = () => kept.value.split(',').map((id) => id.trim()).filter(Boolean);
        const fetched = async (address, asked) => {
            const url = new URL(address, location.origin);
            Object.entries(asked).forEach(([name, value]) => url.searchParams.set(name, value));
            const answer = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            return answer.ok ? answer.json() : {};
        };
        const keep = (all) => {
            kept.value = all.join(',');
            kept.dispatchEvent(new Event('change', { bubbles: true }));
            draw();
        };
        const draw = () => {
            list.hidden = !ids().length;
            list.replaceChildren(...ids().map((id) => {
                const line = create('li');
                const away = create('button', 'k-round k-round--small', '×');
                away.type = 'button';
                away.setAttribute('aria-label', `${host.dataset.kRemove}: ${names.get(id) ?? id}`);
                away.addEventListener('click', () => keep(ids().filter((one) => one !== id)));
                line.append(create('bdi', '', names.get(id) ?? `#${id}`), away);
                return line;
            }));
        };
        const close = () => { found.hidden = true; ask.setAttribute('aria-expanded', 'false'); };
        let waiting = 0, last = '';
        const look = async () => {
            last = ask.value.trim();
            const mine = last;
            const { options = [] } = await fetched(host.dataset.urlOptions, { searchValue: mine });
            if (mine !== last || document.activeElement !== ask) return;
            const free = options.filter(({ value }) => !ids().includes(String(value)));
            found.replaceChildren(...(free.length ? free.map(({ value, label }) => {
                const choice = create('button', '', label);
                choice.type = 'button';
                choice.dir = 'auto';
                choice.setAttribute('role', 'option');
                choice.addEventListener('click', () => { names.set(String(value), label); keep([...ids(), String(value)]); ask.value = ''; close(); ask.focus(); });
                return choice;
            }) : [create('p', 'k-field__hint', host.dataset.kNone)]));
            found.hidden = false;
            ask.setAttribute('aria-expanded', 'true');
        };
        kept.form?.addEventListener('reset', () => keep(stored.split(',').filter(Boolean)));
        ask.addEventListener('focus', look);
        ask.addEventListener('input', () => { clearTimeout(waiting); waiting = setTimeout(look, 250); });
        ask.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') { event.preventDefault(); found.querySelector('button')?.click(); }
            if (event.key === 'Escape') close();
            if (event.key === 'ArrowDown') { event.preventDefault(); found.querySelector('button')?.focus(); }
        });
        found.addEventListener('keydown', (event) => {
            const way = { ArrowDown: 'nextElementSibling', ArrowUp: 'previousElementSibling' }[event.key];
            if (way) { event.preventDefault(); (document.activeElement[way] ?? ask).focus(); }
            if (event.key === 'Escape') { close(); ask.focus(); }
        });
        document.addEventListener('click', (event) => !host.contains(event.target) && close());
        draw();
        if (ids().length) fetched(host.dataset.urlLabels, { ids: ids().join(',') }).then(({ options = [] }) => { options.forEach(({ value, label }) => names.set(String(value), label)); draw(); });
    });
})();
