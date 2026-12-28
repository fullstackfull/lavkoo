// The pages of the orders. What is chosen on the road, in the corner or among the riders answers the field of the page, whose own script asks and sends.
(() => {
    'use strict';

    const { onStart } = window.lavkooPanels;
    const answer = (field, value) => {
        field.value = value;
        field.dispatchEvent(new Event('change', { bubbles: true }));
    };

    onStart('[data-k-order]', (page) => {
        const status = page.querySelector('#order_status');
        const stands = status.value;
        page.addEventListener('click', (event) => {
            const way = event.target.closest('[data-k-status]');
            if (way) answer(status, way.dataset.kStatus);
        });
        // An answer that was not confirmed leaves the order where it stands.
        document.addEventListener('click', (event) => {
            if (event.target.matches('.swal2-container') || event.target.closest('.swal2-cancel')) status.value = stands;
        });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') status.value = stands; });

        // Nor does one the server did not take.
        const address = document.getElementById('order-status-url')?.dataset.url;
        window.jQuery?.(document).on('ajaxError', (event, request, asked) => { if (address && asked.url === address) status.value = stands; });

        const more = page.querySelector('#paymentInfoCollapse');
        const others = page.querySelector('.payment-logs-info-section');
        if (!more || !others) return;
        const show = (isOpen) => {
            others.classList.toggle('expanded', isOpen);
            others.inert = !isOpen;
            more.setAttribute('aria-expanded', String(isOpen));
            more.textContent = isOpen ? more.dataset.kLess : more.dataset.kMore;
        };
        more.addEventListener('click', () => show(!others.classList.contains('expanded')));
        show(false);
    });

    onStart('[data-k-riders]', (riders) => {
        const field = document.getElementById(riders.dataset.kRiders);
        const names = () => riders.querySelectorAll('[data-k-rider]');
        const address = document.getElementById('add-delivery-man-url')?.dataset.url;
        // Somebody who was not taken can be chosen again, and so can everybody else.
        window.jQuery?.(document).on('ajaxComplete', (event, request, asked) => {
            if (!address || !asked.url.startsWith(address) || request.responseJSON?.status === true) return;
            names().forEach((name) => { name.disabled = false; });
        });
        const [search, none] = ['search', 'none'].map((part) => riders.querySelector(`[data-k-riders-${part}]`));
        riders.addEventListener('click', (event) => {
            const rider = event.target.closest('[data-k-rider]');
            if (!rider || rider.hasAttribute('aria-current')) return;
            names().forEach((other) => { other.disabled = true; });
            answer(field, rider.dataset.kRider);
        });
        search?.addEventListener('input', () => {
            const wanted = search.value.trim().toLowerCase();
            const rows = [...riders.querySelectorAll('li')];
            rows.forEach((row) => { row.hidden = !row.textContent.toLowerCase().includes(wanted); });
            none.hidden = rows.some((row) => !row.hidden);
        });
    });

    // A product that was found is taken with the keyboard as it is with the hand.
    onStart('.select-order-edit-product-search', (search) => {
        search.addEventListener('keydown', (event) => {
            if (!['Enter', ' '].includes(event.key) || !event.target.matches('.select-order-edit-product-item')) return;
            event.preventDefault();
            event.target.click();
        });
    });
})();
