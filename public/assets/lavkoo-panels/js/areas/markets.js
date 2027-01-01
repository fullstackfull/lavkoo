// The pages of the markets. Without this script every door stands open one under the other, and every link goes where it says.
(() => {
    'use strict';

    const { onStart, isStill } = window.lavkooPanels;

    // One door of the street, or one paper of the desk, is open at a time; the address remembers which.
    onStart('[data-k-street]', (street) => {
        const doors = [...street.querySelectorAll('[data-k-gate]')];
        const insideOf = (door) => document.querySelector(door.hash);
        const page = street.closest('.content');
        const open = (door) => {
            doors.forEach((one) => {
                const isIt = one === door;
                one.classList.toggle('is-chosen', isIt);
                isIt ? one.setAttribute('aria-current', 'true') : one.removeAttribute('aria-current');
                insideOf(one)?.classList.toggle('is-shown', isIt);
            });
            // A draft begins with the paper that lies open.
            document.querySelectorAll('[data-k-of-the-paper]').forEach((field) => { field.value = door.dataset.kGate.split('.')[field.dataset.kOfThePaper] ?? field.value; });
        };
        const asked = () => doors.find((door) => door.hash === location.hash);

        page.classList.add('has-one-door');
        if (asked()) open(asked());
        street.addEventListener('click', (event) => {
            const door = event.target.closest('[data-k-gate]');
            if (!door) return;
            event.preventDefault();
            open(door);
            history.replaceState(history.state, '', door.hash);
            const inside = insideOf(door);
            if (inside && inside.getBoundingClientRect().top > innerHeight * .72) inside.scrollIntoView({ behavior: isStill() ? 'auto' : 'smooth' });
        });
        addEventListener('hashchange', () => asked() && open(asked()));
    });

    // The city as it stands on an address: its region is read out of the list, its place moves on the compass.
    onStart('[data-k-tells]', (list) => {
        list.addEventListener('change', () => { document.querySelector(list.dataset.kTells).textContent = list.value ? list.selectedOptions[0].textContent : ''; });
    });
    onStart('[data-k-needle]', (needle) => {
        const { latitude, longitude } = needle.closest('[data-k-bench]').querySelector('form').elements;
        const within = (part) => Math.max(-1, Math.min(1, part));
        const point = () => {
            const isKnown = [latitude, longitude].every((field) => field.value.trim() !== '' && !Number.isNaN(Number(field.value)));
            needle.toggleAttribute('hidden', !isKnown);
            if (!isKnown) return;
            needle.style.setProperty('--k-east', within((longitude.value - 45) / 13));
            needle.style.setProperty('--k-north', within((latitude.value - 24) / 9));
        };
        [latitude, longitude].forEach((field) => field.addEventListener('input', point));
    });

    // An old address asks for its city: what is typed is looked up in the shop's own list, and one of the answers is chosen.
    onStart('[data-city-picker]', (form) => {
        const regions = JSON.parse(form.closest('[data-k-regions]').dataset.kRegions);
        const part = (name) => form.querySelector(`[data-picker-${name}]`);
        const [input, results, chosen, city, submit] = ['input', 'results', 'chosen', 'city', 'submit'].map(part);
        const nameOf = (found) => `${found.name_ar} / ${found.name_en}`;
        const say = (text) => { const line = document.createElement('p'); line.textContent = text; results.replaceChildren(line); };
        const offer = (found) => {
            const option = document.createElement('button');
            const region = document.createElement('small');
            option.type = 'button';
            option.textContent = nameOf(found);
            region.textContent = `${regions[found.region_id] ?? ''} #${found.id}`;
            option.append(region);
            option.addEventListener('click', () => {
                city.value = found.id;
                chosen.textContent = `${nameOf(found)}, ${regions[found.region_id] ?? ''} #${found.id}`;
                results.replaceChildren();
                submit.disabled = false;
            });
            return option;
        };
        let timer = null;
        let asked = 0;

        input.addEventListener('input', () => {
            city.value = '';
            chosen.textContent = '';
            submit.disabled = true;
            results.replaceChildren();
            clearTimeout(timer);
            const query = input.value.trim();
            const mine = ++asked;
            if (query === '') return;
            timer = setTimeout(async () => {
                try {
                    const answer = await fetch(`${form.dataset.url}?limit=8&q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
                    if (!answer.ok) throw new Error(`status ${answer.status}`);
                    const { cities = [] } = await answer.json();
                    if (mine !== asked) return;
                    cities.length ? results.replaceChildren(...cities.map(offer)) : say(form.dataset.empty);
                } catch {
                    if (mine === asked) say(form.dataset.error);
                }
            }, 250);
        });
    });

    // A country is chosen and its places are there; without this script the button beside it does it.
    onStart('select[data-k-goes]', (choice) => choice.addEventListener('change', () => {
        choice.form.querySelectorAll('input[name="under"], input[name="q"]').forEach((field) => { field.disabled = true; });
        choice.form.submit();
    }));

    // Keeps the lines of a table whose words hold what was typed.
    onStart('[data-k-sift]', (field) => {
        const lines = [...document.querySelectorAll(`${field.dataset.kSift} [data-k-words]`)];
        field.addEventListener('input', () => {
            const typed = field.value.trim().toLowerCase();
            lines.forEach((line) => { line.hidden = !line.dataset.kWords.includes(typed); });
        });
    });

    // While a work goes on the page looks again, unless somebody is writing on it.
    onStart('[data-k-again]', (part) => setInterval(() => {
        const isWriting = [...document.querySelectorAll('input[type="file"], input[type="search"]')].some((field) => field.value !== '') || document.querySelector('details[open]');
        if (!document.hidden && !isWriting) location.reload();
    }, Number(part.dataset.kAgain) * 1000));

    // Another place of the same country, found by any name; the field that is sent keeps its number.
    onStart('[data-k-place]', (pick) => {
        const field = pick.querySelector('input');
        const words = field.cloneNode();
        let asked = 0;
        let waits;
        field.type = 'hidden';
        field.removeAttribute('id');
        words.removeAttribute('name');
        pick.append(words);
        const close = () => pick.querySelector('ul')?.remove();
        const offer = (places) => {
            close();
            const list = document.createElement('ul');
            places.forEach((place) => {
                const line = document.createElement('li');
                const button = document.createElement('button');
                const where = document.createElement('small');
                button.type = 'button';
                button.dir = 'auto';
                button.textContent = place.name;
                where.textContent = place.where;
                button.append(where);
                button.addEventListener('click', () => { field.value = place.id; words.value = place.name; words.setCustomValidity(''); close(); });
                line.append(button);
                list.append(line);
            });
            if (!places.length) {
                const none = document.createElement('p');
                none.textContent = pick.dataset.kNone;
                list.append(none);
            }
            pick.append(list);
        };
        words.addEventListener('input', () => {
            const typed = words.value.trim();
            const mine = ++asked;
            field.value = /^\d+$/.test(typed) ? typed : '';
            words.setCustomValidity(field.value || !typed ? '' : pick.dataset.kNone);
            clearTimeout(waits);
            if (typed.length < 2 || field.value) { close(); return; }
            waits = setTimeout(async () => {
                const answer = await fetch(`${pick.dataset.kPlace}&q=${encodeURIComponent(typed)}`, { headers: { Accept: 'application/json' } });
                if (answer.ok && mine === asked) offer(await answer.json());
            }, 250);
        });
        document.addEventListener('click', (event) => { if (!pick.contains(event.target)) close(); });
        pick.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(); });
    });
})();
