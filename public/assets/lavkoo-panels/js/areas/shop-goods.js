// The goods of one shop: the card a product is written on, and what becomes of it once it is saved.
(() => {
    'use strict';

    const { onStart, isStill, whenChanged, valueOf, pour } = window.lavkooPanels;
    const EASE = 'cubic-bezier(.2, .8, .2, 1)';

    // ---- the card of the shop, written on as it hangs there
    onStart('[data-k-own-card]', (card) => {
        const form = card.closest('form');
        const part = (name) => card.querySelector(`[data-k-own-${name}]`);
        const [off, gone, price, state] = ['off', 'gone', 'price', 'state'].map(part);
        const [now, before] = [price.querySelector('[data-k-price-now]'), price.querySelector('[data-k-price-before]')];
        const bottle = card.querySelector('[data-k-bottle]');
        const limit = Number(card.dataset.limit);

        // The price is written by the shop itself, in the money of the shop's market; here it is only asked for.
        const figures = () => new URLSearchParams({
            ...(card.dataset.product ? { product_id: card.dataset.product } : {}),
            ...Object.fromEntries(['unit_price', 'discount', 'discount_type', 'storefront_country'].map((name) => [name, valueOf(name, card)]).filter(([, value]) => value !== '')),
        }).toString();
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
                    const answer = await fetch(`${card.dataset.asks}?${wanted}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: running.signal });
                    if (!answer.ok) return;
                    const said = await answer.json();
                    if (now.textContent !== said.price && !isStill()) now.animate([{ transform: 'translateY(8px)', opacity: .2 }, { transform: 'none', opacity: 1 }], { duration: 260, easing: EASE });
                    now.textContent = said.price;
                    before.hidden = said.before === null;
                    before.firstElementChild.textContent = said.before ?? '';
                    off.hidden = said.off === null;
                    off.firstElementChild.textContent = said.off ?? '';
                } catch (stopped) {
                    if (stopped.name !== 'AbortError') throw stopped;
                } finally {
                    if (wanted === asked) price.removeAttribute('aria-busy');
                }
            }, 280);
        };

        let stood = '';
        const follow = () => {
            askThePrice();
            const isThing = valueOf('product_type', card) !== 'digital';
            const count = Math.max(0, parseInt(valueOf('current_stock', card), 10) || 0);
            const stands = count === 0 ? 'gone' : count <= limit ? 'low' : 'full';
            const level = stands === 'gone' ? 0 : Math.round((stands === 'low' ? .08 + (.22 * count) / limit : Math.min(1, .3 + (.7 * (count - limit)) / (limit * 4))) * 100) / 100;
            gone.hidden = !isThing || count > 0;
            state.textContent = card.dataset[stands];
            state.parentElement.dataset.state = stands;
            if (stood !== `${stands}${level}`) { stood = `${stands}${level}`; pour(bottle, { level, state: stands }); }
        };
        whenChanged(form, follow);
        // The stock of a product that comes in kinds is their sum, which the page writes into its field without a word.
        window.jQuery(document).on('ajaxComplete', () => setTimeout(follow, 30));
    });

    // ---- the road after saving: in some categories the platform looks at every product
    onStart('[data-k-then]', (then) => {
        const lookedAt = JSON.parse(then.dataset.kThen).map(String);
        const roads = [...then.querySelectorAll('[data-k-road-of]')];
        const follow = () => {
            const wanted = lookedAt.includes(String(valueOf('category_id', then))) ? 'looked_at' : 'kept_aside';
            roads.forEach((road) => {
                const isWanted = road.dataset.kRoadOf === wanted;
                if (isWanted && road.hidden && !isStill()) road.animate([{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: EASE });
                road.hidden = !isWanted;
            });
        };
        whenChanged(then.closest('form'), follow);
        window.jQuery(then.closest('form')).on('change', '#category_id', follow);
    });
})();
