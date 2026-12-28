'use strict'
// Addresses that were not found: the window that leads one of them somewhere, and the ones that are chosen to be deleted.
$(document).on('click', '.add-redirect-link, .edit-redirect-link', function () {
    const kept = this.dataset;
    const form = document.querySelector('#add-edit-modal form');
    form.elements.id.value = kept.id;
    form.elements.redirect_url.value = kept.redirectUrl || '';
    form.elements.redirect_status.value = kept.redirectStatus === '302' ? '302' : '301';
    form.querySelector('[data-k-lost-from]').textContent = kept.kFrom || '';
    form.dispatchEvent(new Event('change', { bubbles: true }));
    $('#add-edit-modal').modal('show');
});

(function () {
    const all = document.getElementById('master-check-box');
    if (!all) return;
    const boxes = [...document.querySelectorAll('.row-check-box')];
    const go = document.getElementById('clear-all-log');
    const show = () => {
        const chosen = boxes.filter((box) => box.checked);
        all.checked = chosen.length === boxes.length;
        all.indeterminate = chosen.length > 0 && !all.checked;
        go.classList.toggle('d-none', chosen.length === 0);
        go.querySelector('[data-k-chosen]').textContent = chosen.length;
        document.getElementById('selected-ids').replaceChildren(...chosen.map((box) => Object.assign(document.createElement('input'), { type: 'hidden', name: 'selected-ids[]', value: box.value })));
    };
    all.addEventListener('change', () => { boxes.forEach((box) => { box.checked = all.checked; }); show(); });
    boxes.forEach((box) => box.addEventListener('change', show));
    show();
})();
