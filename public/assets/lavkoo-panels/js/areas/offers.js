// What one use of a shop's coupon costs, on the smallest basket it works for: counted with the figures of the form, as the basket counts it.
(() => {
    'use strict';

    window.lavkooPanels.onStart('[data-k-example]', (example) => {
        const bench = example.closest('[data-k-bench]');
        const form = bench.querySelector('form');
        const part = (name) => example.querySelector(`[data-k-${name}]`);
        const figure = (name) => Number(form.elements[name]?.value) || 0;
        const nothing = example.dataset.kNothing, zero = nothing.match(/\d[\d.,]*/)[0], places = (zero.split('.')[1] || '').length;
        const written = (amount) => nothing.replace(zero, amount.toLocaleString('en-US', { minimumFractionDigits: places, maximumFractionDigits: places }));
        const show = () => {
            const isDelivery = form.elements.coupon_type.value === 'free_delivery', isShare = form.elements.discount_type.value === 'percentage';
            const [basket, discount, most, times] = ['min_purchase', 'discount', 'max_discount', 'limit'].map(figure);
            const isAbove = !isDelivery && !isShare && basket > 0 && discount > basket, isAll = !isDelivery && isShare && discount >= 100;
            const isWaiting = !isDelivery && (basket <= 0 || discount <= 0 || isAbove || isAll);
            const share = basket * discount / 100, given = isShare ? (most > 0 ? Math.min(share, most) : share) : discount;
            const highest = isShare ? most : discount;
            example.classList.toggle('is-delivery', isDelivery);
            example.classList.toggle('is-waiting', isWaiting);
            example.style.setProperty('--k-paid', isWaiting ? 1 : basket - given);
            example.style.setProperty('--k-given', isWaiting ? 0 : given);
            [['basket', basket], ['paid', basket - given], ['given', given]].forEach(([name, amount]) => { part(name).textContent = written(isWaiting ? 0 : amount); });
            part('delivery').hidden = !isDelivery;
            part('waits').hidden = !isWaiting || isAbove || isAll;
            part('above-the-basket').hidden = !isAbove;
            part('all-of-it').hidden = !isAll;
            [['most', isShare ? highest : 0], ['each', times > 1 ? highest * times : 0]].forEach(([name, amount]) => {
                part(name).hidden = isWaiting || isDelivery || amount <= 0;
                part(name).querySelector('b').textContent = written(amount);
            });
        };
        bench.addEventListener('k-bench:shown', show);
        show();
    });
})();
