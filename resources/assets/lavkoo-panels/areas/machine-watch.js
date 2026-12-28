// The rooms of the machine house that are watched and written into: the bells, the incidents, the copies, the visitor who walks through the shop.
(() => {
    'use strict';

    const { onStart, isStill } = window.lavkooPanels;

    // A chosen bell on the beam leads to its line and opens it.
    const openWhatIsNamed = () => {
        const line = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
        const more = line && line.matches('[data-k-line], .k-alarm') && line.querySelector('details');
        if (!more) return;
        more.open = true;
        line.scrollIntoView({ block: 'center', behavior: isStill() ? 'auto' : 'smooth' });
    };
    onStart('.k-belfry, [data-k-named]', (stage) => {
        stage.addEventListener('click', (event) => event.target.closest('a[href^="#"]') && setTimeout(openWhatIsNamed));
        openWhatIsNamed();
    });

    // One window makes a new bell and changes one that hangs; the sentence at its head says the measurement in words.
    onStart('#k-rule', (dialog) => {
        const form = dialog.querySelector('form');
        const name = dialog.querySelector('h2');
        const what = dialog.querySelector('[data-k-rule-what]');
        const say = () => {
            const metric = form.elements.metric.value.trim();
            what.textContent = [...document.querySelectorAll('#k-rule-metrics option')].find((option) => option.value === metric)?.textContent || metric || '…';
        };
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-k-rule]');
            if (!button) return;
            const rule = JSON.parse(button.dataset.kRule);
            form.reset();
            Object.entries(rule).forEach(([field, value]) => {
                const place = form.elements[field];
                place.type === 'checkbox' ? place.checked = Boolean(value) : place.value = value ?? '';
            });
            form.elements.key.readOnly = Boolean(rule.key);
            name.textContent = rule.key ? dialog.dataset.kChange : dialog.dataset.kNew;
            form.dispatchEvent(new Event('input', { bubbles: true }));
        });
        form.addEventListener('input', say);
        say();
    });

    onStart('[data-k-show-later]', (button) => button.addEventListener('click', () => {
        button.parentElement.querySelectorAll('[data-k-later]').forEach((line) => { line.hidden = false; });
        button.remove();
    }));
})();
