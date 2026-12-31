// A price of a group: the kinds of the product that was found stand in the list beside it.
(() => {
    document.addEventListener('k:found', (event) => {
        const list = event.target.form?.querySelector('[data-k-kinds]');
        if (!list) return;
        const kinds = event.detail?.kinds ?? [];
        list.replaceChildren(new Option(list.dataset.kKinds, ''), ...kinds.map((kind) => new Option(kind, kind)));
        list.dispatchEvent(new Event('change', { bubbles: true }));
    });
})();
