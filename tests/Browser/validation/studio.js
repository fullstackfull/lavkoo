// The hands of somebody who works in Theme Studio: opens a draft, puts a section on a page, fills in its fields by the controls that are there, changes the look, publishes.
// Every act waits until the studio itself says that it is saved.
const { BASE } = require('./lib');

class Studio {
    constructor(page) {
        this.page = page;
        this.errors = [];
        // A new order asks for attention wherever somebody of the head office is.
        page.addLocatorHandler(page.locator('#popup-modal.show'), (box) => box.locator('.ignore-check-order').click());
        page.on('pageerror', (error) => { if (!/Transition was (skipped|aborted)/.test(error.message)) this.errors.push(error.message.slice(0, 160)); });
    }

    async open({ version, zone = 'home', market, channel = 'web' }) {
        const asked = new URLSearchParams(Object.entries({ version, page: zone, storefront: market, channel }).filter(([, value]) => value));
        const answer = await this.page.goto(`${BASE}/admin/theme/builder?${asked}`, { waitUntil: 'load', timeout: 90000 });
        if (answer.status() !== 200) throw new Error(`the studio answers ${answer.status()}`);
        await this.ready();
        return this;
    }

    async ready() {
        await this.page.waitForFunction(() => window.themeBuilder && document.querySelector('.tb-app').dataset.busy === '0', null, { timeout: 60000 });
        this.version = await this.page.getAttribute('.tb-app', 'data-version');
        this.zone = await this.page.getAttribute('.tb-app', 'data-page');
    }

    async settled() {
        await this.page.waitForTimeout(200);
        await this.page.waitForFunction(() => { const root = document.querySelector('.tb-app'); return root.dataset.busy === '0' && !root.classList.contains('has-unsaved'); }, null, { timeout: 45000 });
    }

    async saved() { await this.page.waitForTimeout(1050); await this.settled(); }

    rows() { return this.page.$$eval('#tb-structure .tb-item', (list) => list.map((row) => ({ id: row.dataset.id, type: row.dataset.type, visible: row.dataset.visible === '1' }))); }

    async show(tab) { if (!(await this.page.evaluate((name) => document.getElementById(`ts-tab-${name}`).getAttribute('aria-selected') === 'true', tab))) await this.page.click(`#ts-tab-${tab}`); }

    async select(id) {
        await this.show('sections');
        await this.page.click(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`);
        await this.page.waitForFunction((one) => String(window.themeBuilder.section()) === String(one), id);
        await this.settled();
    }

    async add(type) {
        await this.show('sections');
        const before = await this.rows();
        await this.page.click('#tb-open-picker');
        await this.page.click(`#tb-picker .tb-card[data-type="${type}"]`);
        await this.page.waitForFunction((many) => document.querySelectorAll('#tb-structure .tb-item').length > many, before.length, { timeout: 30000 });
        await this.settled();
        const { id } = (await this.rows()).find((row) => !before.some((one) => one.id === row.id));
        await this.select(id);
        return id;
    }

    /** Up or down the page with the keyboard, as somebody without a mouse does it. */
    async moveTo(id, place) {
        for (let at = (await this.rows()).findIndex((row) => row.id === String(id)); at !== place;) {
            await this.page.focus(`#tb-structure .tb-item[data-id="${id}"] .tb-item__label`);
            await this.page.keyboard.press(at > place ? 'Alt+ArrowUp' : 'Alt+ArrowDown');
            await this.page.waitForTimeout(700); await this.settled();
            const now = (await this.rows()).findIndex((row) => row.id === String(id));
            if (now === at) throw new Error(`the section stays at ${at}`);
            at = now;
        }
    }

    async toggle(id) { await this.page.click(`#tb-structure .tb-item[data-id="${id}"] [data-action="toggle"]`); await this.settled(); }

    at(key) { return this.page.locator(`#tb-inspector [data-key="${key}"]`).first(); }

    holds(key) { return this.at(key).evaluate((node) => (node.type === 'checkbox' ? node.checked : node.value)); }

    async picture(key, name) {
        const { page } = this;
        const box = page.locator('#tb-inspector .tb-image', { has: page.locator(`[data-key="${key}"]`) }).last();
        await box.locator('button').nth(1).click();
        await Promise.all([page.waitForResponse((answer) => /[?&]shelf=ready/.test(answer.url())), page.click('#ts-media-shelves [data-shelf="ready"]')]);
        await page.waitForTimeout(250);
        const one = page.locator(`#tb-media-grid .tb-media-item:has(img[src*="/${name}"])`).first();
        await one.waitFor({ timeout: 30000 }); await one.scrollIntoViewIfNeeded(); await one.click();
        await page.click('#ts-media-use');
        await page.locator('#tb-media.is-open').waitFor({ state: 'detached' });
    }

    async set(key, value) {
        const { page } = this;
        const box = page.locator('#tb-inspector .tb-field', { has: page.locator(`[data-key="${key}"]`) }).first();
        const kind = await this.at(key).evaluate((node) => { const versions = node.closest('details'); if (versions) versions.open = true; return node.closest('.tb-image') ? 'picture' : node.closest('.tb-link') ? 'link' : node.closest('.tb-picker') ? 'row' : node.type === 'checkbox' ? 'tick' : node.type === 'color' ? 'colour' : node.tagName === 'SELECT' ? 'choice' : 'words'; });
        await box.evaluate((node) => node.scrollIntoView({ block: 'center' }));
        if (kind === 'picture') return this.picture(key, value);
        if (kind === 'tick') return await this.holds(key) === value ? undefined : this.at(key).click({ force: true });
        if (kind === 'choice') return this.at(key).selectOption(String(value));
        if (kind === 'colour') return this.at(key).evaluate((node, colour) => { node.value = colour; node.dispatchEvent(new Event('input', { bubbles: true })); node.dispatchEvent(new Event('change', { bubbles: true })); }, value);
        if (kind === 'link') {
            await box.locator('.tb-link > select').first().selectOption('url');
            await box.locator('.tb-link > input[type="text"]').first().fill(String(value));
            return page.waitForFunction((name) => document.querySelector(`#tb-inspector [data-key="${name}"]`).value !== '', key, { timeout: 15000 });
        }
        if (kind === 'row') {
            await box.locator('.tb-picker input[type="search"]').click();
            const found = box.locator('.tb-picker__results button');
            await found.first().waitFor({ timeout: 30000 });
            return found.nth(Number(value) || 0).click();
        }
        await this.at(key).fill(String(value));
        return this.at(key).press('Tab');
    }

    /** Fills in what is wanted, wherever in the four places of the inspector it stands. Answers what was not offered. */
    async fill(wanted) {
        const left = { ...wanted };
        const places = await this.page.$$eval('#tb-tabs [data-tab]', (list) => list.filter((tab) => tab.offsetParent && !tab.hidden).map((tab) => tab.dataset.tab));
        for (const place of places.length ? places : [null]) {
            if (!Object.keys(left).length) break;
            if (place) { await this.page.click(`#tb-tabs [data-tab="${place}"]`); await this.page.waitForTimeout(80); }
            for (let again = true; again;) {
                again = false;
                for (const [key, value] of Object.entries(left)) {
                    if (!(await this.at(key).count()) || await this.at(key).evaluate((node) => Boolean(node.closest('.tb-field[hidden]')))) continue;
                    await this.set(key, value);
                    delete left[key];
                    again = true;
                }
            }
            await this.saved();
        }
        if (Object.keys(left).length) throw new Error(`not offered: ${Object.keys(left).join(' ')}`);
    }

    /** The card at a place of the section that is open; one more is added when there is none. */
    async card(place, kind, wanted) {
        const { page } = this;
        await page.click('#tb-tabs [data-tab="content"]');
        const rows = page.locator('#tb-inspector .tb-block');
        if (place < await rows.count()) await rows.nth(place).locator('.tb-block__label').click();
        else await page.click(`#tb-inspector [data-adds="${kind}"]`);
        await page.locator('#tb-inspector .tb-back').waitFor(); await page.waitForTimeout(250);
        await this.fill(wanted);
        await page.click('#tb-inspector .tb-back');
        await page.locator('#tb-tabs').waitFor(); await page.waitForTimeout(250);
    }

    async addPage(title, slug) {
        await this.show('pages');
        await this.page.fill('#ts-page-title', title); await this.page.fill('#ts-page-slug', slug);
        await Promise.all([this.page.waitForNavigation({ timeout: 60000 }), this.page.click('.ts-new-page button[type=submit]')]);
    }

    async look(preset) {
        await this.show('look');
        await this.page.click('#ts-groups [data-group="preset"]');
        await Promise.all([this.page.waitForResponse((answer) => answer.url().includes('/studio/look') && answer.request().method() === 'POST'), this.page.click(`.ts-preset[data-preset="${preset}"]`)]);
        await this.page.waitForTimeout(500);
        await this.show('sections');
    }

    /** A colour of the look, by its place in the list of the light colours. */
    async colour(places) {
        await this.show('look');
        await this.page.click('#ts-groups [data-group="colors"]');
        for (const [place, value] of Object.entries(places)) {
            const line = this.page.locator('#ts-inspector .ts-row').nth(Number(place));
            const sent = this.page.waitForResponse((answer) => answer.url().includes('/studio/look') && answer.request().method() === 'POST');
            await line.locator('input[type=text]').fill(value); await line.locator('input[type=text]').press('Tab');
            await sent;
        }
        await this.show('sections');
    }

    async publish(note, { activate = true, channel, at } = {}) {
        const { page } = this;
        await page.click('#tb-publish');
        const form = page.locator(`#tb-publish-panel form[action$="${at ? 'version/schedule' : 'version/publish'}"]`);
        if (!await form.count()) throw new Error(`it cannot be published: ${(await page.textContent('#ts-notices')).replace(/\s+/g, ' ').trim().slice(0, 300)}`);
        if (at) await form.locator('[name=publish_at]').fill(at); else await form.locator('[name=change_note]').fill(note);
        if (activate && await form.locator('[name=activate]').count()) await form.locator('[name=activate]').check({ force: true });
        if (channel) await form.locator('[name=publish_channel]').selectOption(channel);
        await Promise.all([page.waitForNavigation({ timeout: 90000 }), form.locator('button[type=submit]').click()]);
        await page.waitForTimeout(500);
    }
}

module.exports = { Studio };
