#!/usr/bin/env node
/**
 * Makes results of the facts `press.js` wrote down.
 *
 *   node scripts/validation/judge.js <folder of the facts> --sha=<commit> [--evidence=<path under docs/final-validation>] [--record]
 *
 * A control passed when what it is for was SEEN to happen: the part of a tab was shown and no other, the dialog a button names opened or shut, the
 * page a link names was reached, a list held only what was asked for and nothing for a word nobody has, a file opened with at least the rows of its
 * screen, a value was still there when the page was opened again and the same form was refused without what it requires. A button that was pressed and
 * answered without an error is written as opened: a message that says it worked is not a look at what changed. An error of the server or of a script
 * is printed for a person to read and is never written as a result here. Without --record nothing is written.
 *
 * On a release that says what each request wrote (`world/ShowsWhatItDid.php`) a form or a button passed too when its own request wrote the rows it is for:
 * the value typed is among them, or the row is changed or taken away. `--read=<file>` adds what was seen of the controls whose facts were read one
 * by one: { "<id>": "<what it did>" }.
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { Validation } = require('./lib.js');

const folder = process.argv[2];
const options = Object.fromEntries(process.argv.slice(3).map((argument) => argument.replace(/^--/, '').split(/=(.*)/s).slice(0, 2)));
const factFiles = fs.readdirSync(folder).filter((name) => /^(admin|vendor|website)-\d+\.jsonl$/.test(name));

const rowsOfTheFile = (file, fact) => {
    const start = fs.readFileSync(file).subarray(0, 4).toString('latin1');
    if (start.startsWith('PK')) {
        try {
            const sheets = execFileSync('unzip', ['-p', file, 'xl/worksheets/*.xml'], { maxBuffer: 1 << 30 }).toString();
            return (sheets.match(/<row [^>]*>(?=<c )/g) || []).length;
        } catch {
            return -1;
        }
    }
    return /csv|plain/.test(fact.type) ? fs.readFileSync(file, 'utf8').trim().split('\n').length : -1;
};

const read = options.read ? JSON.parse(fs.readFileSync(options.read, 'utf8')) : {};
/** Rows that are written whatever is pressed. */
const BESIDE_THE_POINT = /^(insert into|update|delete from) (guest_users|notification_seens|v2_sidebar_pins|sessions|personal_access_tokens|admin_audit\w*|platform_admin_audit\w*|audit_\w+|activity_\w+|telemetry_\w*|marketing_events?|storefront_events?)\b/;
const writtenBy = (fact) => (fact.wrote || []).filter((written) => !written.startsWith('GET ')).flatMap((written) => {
    const list = written.slice(written.indexOf(': ') + 2);
    try {
        return JSON.parse(list);
    } catch {
        return (list.match(/"((?:[^"\\]|\\.)*)"/g) || [list.slice(1)]).map((statement) => statement.replace(/^"|"$/g, ''));
    }
}).filter((statement) => !BESIDE_THE_POINT.test(statement));
const inShort = (statement) => statement.replace(/, \w+\.updated_at = [^,]*?(?= where|,)/, '').slice(0, 150);
const hasWrittenWhatWasTyped = (fact) => {
    const statements = writtenBy(fact);
    const { value } = fact.probe || {};
    const own = statements.find((statement) => value === undefined || statement.includes(String(value))) || statements.find((statement) => /^(delete|update)/.test(statement) && !value);

    return own && `its request wrote: ${inShort(own)}`;
};

const judged = {
    tab: (fact) => fact.works && `${fact.target} is shown and no other part beside it`,
    button(fact) {
        if (fact.works) {
            return `${fact.target} opened or shut`;
        }
        const ownWork = (fact.did || []).find((done) => /^(asked for a file|printed|copied|opened |the chosen picture|.+ was put back)/.test(done));
        if (ownWork) {
            return ownWork;
        }
        if (fact.target && (fact.opened || []).includes(fact.target)) {
            return `${fact.target} opened`;
        }
        const reached = fact.arrived && !fact.asked && fact.requests.find((request) => request.startsWith('200 GET ') && request.slice(8).split('?')[0] === fact.arrived.split(/[?#]/)[0]);
        const [own] = writtenBy(fact);
        if (own) {
            return `its request wrote: ${inShort(own)}`;
        }
        return reached && !fact.requests.some((request) => / (POST|PUT|PATCH|DELETE) /.test(request)) && `the page ${fact.arrived.split('?')[0]} was reached`;
    },
    filter(fact) {
        const { name, value } = fact.chosen || {};
        const terms = [].concat(fact.readFor || []).flatMap((read) => read.replace(/^[^:]*: /, '').replace(/ \(counted\)$/, '').split(', '));
        if (fact.kept && value && terms.some((term) => [String(value), `%${value}%`].includes(term))) {
            return `the rows were read for ${name} = ${value}, which stays chosen; ${fact.before} rows before, ${fact.after} after`;
        }
        if (fact.kept && value && fact.before !== fact.after) {
            return `${name} = ${value} stays chosen and the page shows ${fact.after} rows where it showed ${fact.before}`;
        }
        return fact.found > 0 && fact.found === fact.withTheWord && fact.ofNothing === 0 && `«${fact.word}» found ${fact.found} rows and each holds it; a word nobody has found none`;
    },
    export(fact) {
        const file = path.join(folder, 'files', fact.id);
        const known = (fact.address || '').match(/\d{4,}/)?.[0];
        if (fact.type?.includes('pdf') && known && fs.existsSync(file) && execFileSync('pdftotext', ['-layout', file, '-'], { encoding: 'utf8' }).includes(known)) {
            return `the file opens as a PDF and names ${known}, the one it was asked for`;
        }
        const rows = fact.status === 200 && fs.existsSync(file) ? rowsOfTheFile(file, fact) : -1;
        return rows > 1 && fact.rowsOnThePage > 0 && rows > Math.min(fact.rowsOnThePage, 10) && `the file opens with ${rows} written rows; the screen shows ${fact.rowsOnThePage}`;
    },
    form: (fact) => hasWrittenWhatWasTyped(fact) || fact.kept && (fact.required.length === 0 || fact.refused?.said || fact.refused?.requests.length === 0)
        && `${fact.probe.name} was changed and ${fact.kept} when the page was opened again${fact.required.length ? `; without ${fact.required.slice(0, 3).join(', ')} it was refused` : ''}`,
};

const counts = {};
const suspects = [];
const [accepted, unread] = [[], []];
for (const name of factFiles) {
    const role = name.split('-')[0];
    const validation = new Validation(`controls-${role}`, { market: 'all', role: { admin: 'owner', vendor: 'seller', website: 'customer' }[role], browser: 'chromium', device: 'desktop 1440', sha: options.sha });
    for (const line of fs.readFileSync(path.join(folder, name), 'utf8').split('\n').filter(Boolean)) {
        const fact = JSON.parse(line);
        const count = (verdict) => { counts[`${role} ${fact.kind}`] = { ...counts[`${role} ${fact.kind}`], [verdict]: (counts[`${role} ${fact.kind}`]?.[verdict] || 0) + 1 }; };
        const requests = [...(fact.requests || []), ...(fact.refused?.requests || [])];
        const failing = requests.filter((request) => /^5\d\d /.test(request)).concat(fact.status >= 500 ? [`${fact.status} ${fact.address}`] : []);
        const raised = (fact.errors || []).filter((error) => !(fact.onOpening || []).includes(error));
        if (failing.length || raised.length || fact.onOpening?.length) {
            suspects.push({ id: fact.id, kind: fact.kind, page: fact.page, failing, raised, onOpening: fact.onOpening });
            count('to read');
            continue;
        }
        const isTooSoon = requests.some((request) => request.startsWith('429 '));
        if (fact.stopped || isTooSoon || ['absent', 'disabled'].includes(fact.place)) {
            count(fact.stopped || isTooSoon ? 'not reached' : fact.place);
            continue;
        }
        const seen = read[fact.id] || judged[fact.kind](fact);
        count(seen ? 'passed' : 'pressed only');
        (seen ? accepted : unread).push({ fact, seen });
        if ('record' in options) {
            const facts = { evidence: options.evidence || `evidence/controls/${name}`, actual: seen || 'pressed; it answered without an error of the server or of a script' };
            seen ? validation.passed(fact.id, `${fact.kind} on ${fact.page}`, facts) : validation.opened(fact.id, `${fact.kind} on ${fact.page}`, facts);
        }
    }
}
fs.writeFileSync(path.join(folder, 'suspects.json'), JSON.stringify(suspects, null, 1));
fs.writeFileSync(path.join(folder, 'accepted.txt'), accepted.map(({ fact, seen }) => `${fact.id} ${fact.page} | ${seen}`).join('\n'));
fs.writeFileSync(path.join(folder, 'unread.jsonl'), unread.map(({ fact }) => JSON.stringify(fact)).join('\n'));
console.table(counts);
console.log(`${suspects.length} to read in ${path.join(folder, 'suspects.json')}`);
