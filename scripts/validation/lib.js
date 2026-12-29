/**
 * The same results from a Playwright script. See docs/final-validation/RESULTS.md.
 *
 *   const { Validation } = require('<repository>/scripts/validation/lib.js');
 *   const validation = new Validation('admin-orders', { market: 'SA', browser: 'chromium', device: 'desktop 1440' });
 *   validation.passed(validation.address('GET', page.url()), 'The list opens with orders', { role: 'employee', actual: '…', evidence: '…' });
 */
const fs = require('fs');
const path = require('path');

const root = path.resolve(__dirname, '../..');
const folder = path.join(root, 'docs/final-validation');
const STATUSES = ['PASSED', 'FAILED', 'BLOCKED — EXTERNAL DEPENDENCY', 'NOT AUTHORIZED', 'NOT APPLICABLE — WITH REASON', 'NOT TESTED'];

const inventory = () => fs.readdirSync(path.join(folder, 'inventory')).filter((name) => name.endsWith('.json'))
    .flatMap((name) => JSON.parse(fs.readFileSync(path.join(folder, 'inventory', name), 'utf8')).features);

const now = () => new Date().toISOString().replace(/\.\d+Z$/, 'Z');

const append = (file, line) => {
    fs.mkdirSync(path.dirname(path.join(folder, file)), { recursive: true });
    fs.appendFileSync(path.join(folder, file), JSON.stringify(line).replace(/(\+|%2B)(966|971|965|974|973|968|20|963|962)\d{7,10}(?!\d)/g, '$1$2…').replace(/eyJ[\w-]+\.[\w-]+\.[\w-]+/g, '(a token)') + '\n');
};

class Validation {
    /** `always` holds what every result of this run has in common: market, role, browser, device, sha. */
    constructor(area, always = {}) {
        if (!/^[a-z0-9][a-z0-9-]*$/.test(area)) {
            throw new Error('An area is written in small letters, digits and hyphens.');
        }
        this.area = area;
        this.always = always;
        this.features = inventory();
        this.byId = new Map(this.features.map((feature) => [feature.id, feature]));
        this.routes = this.features.filter((feature) => feature.kind === 'route').map((feature) => {
            const [methods, uri] = feature.key.split(' ');
            const pattern = uri === '/' ? '' : uri.replace(/[.*+?^$()|[\]\\]/g, '\\$&').replace(/\/\{\w+\?\}/g, '(?:/[^/]+)?').replace(/\{\w+\}/g, '[^/]+');
            return { id: feature.id, methods: methods.split('|'), matches: new RegExp(`^/?${pattern}/?$`), open: (uri.match(/\{/g) || []).length };
        }).sort((one, other) => one.open - other.open);
    }

    /** The id of a feature by its kind and key: feature('screen', 'resources/views/…'), feature('setting', 'currency_model'). */
    feature(kind, key) {
        const found = this.features.find((feature) => feature.kind === kind && feature.key === key);
        if (!found) {
            throw new Error(`The inventory has no ${kind} \`${key}\`.`);
        }
        return found.id;
    }

    /** The id of the route that answers this address, or null. A market's segment (`/eg/…`) is taken off. */
    address(method, url) {
        const asked = new URL(url, 'http://127.0.0.1').pathname;
        const answer = (at) => this.routes.find((route) => (route.methods.includes(method) || route.methods.includes('ANY')) && route.matches.test(at));
        const within = asked.match(/^\/[a-z]{2}(\/.*)?$/);
        return (answer(asked) || (within && answer(within[1] || '/')) || { id: null }).id;
    }

    add(features, scenario, status, facts = {}) {
        const ids = [].concat(features).filter(Boolean);
        const result = { features: ids, scenario, status, at: now(), ...this.always, ...facts };
        if (!STATUSES.includes(status)) {
            throw new Error(`\`${status}\` is not one of the six statuses.`);
        }
        const unknown = ids.filter((id) => !this.byId.has(id));
        if (ids.length === 0 || unknown.length > 0) {
            throw new Error(`The inventory does not hold ${unknown.join(', ') || 'a result without a feature'} (${scenario}).`);
        }
        if (!result.market || (['PASSED', 'FAILED'].includes(status) && !(result.actual && result.evidence))) {
            throw new Error(`A result says its market, and one that passed or failed says what was seen and where the evidence is (${scenario}).`);
        }
        append(`results/${this.area}.jsonl`, result);
    }

    passed(features, scenario, facts) {
        this.add(features, scenario, 'PASSED', facts);
    }

    /** Opened and nothing was wrong with it. Not the same as: it works. */
    opened(features, scenario, facts) {
        this.add(features, scenario, 'PASSED', { ...facts, depth: 'opens' });
    }

    failed(features, scenario, facts) {
        this.add(features, scenario, 'FAILED', facts);
    }

    /** { id: 'DEF-ADMIN-07', class: 'P2', title, reproduced, cause, markets, surfaces }; again with { id, fix, retest } when it is repaired. */
    defect(defect) {
        append('defects.jsonl', { ...defect, at: now() });
    }

    /** Writes every request of the page to a log that `php scripts/validation/reached.php <area> <log>` reads. */
    logRequests(page, file) {
        page.on('response', (response) => {
            const request = response.request();
            if (['document', 'xhr', 'fetch'].includes(request.resourceType())) {
                fs.appendFileSync(file, `${request.method()} ${new URL(request.url()).pathname} ${response.status()}\n`);
            }
        });
    }
}

module.exports = { Validation, inventory };
