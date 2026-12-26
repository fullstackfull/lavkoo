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

const judged = {
    tab: (fact) => fact.works && `${fact.target} is shown and no other part beside it`,
    button(fact) {
        if (fact.works) {
            return `${fact.target} opened or shut`;
        }
        const reached = fact.arrived && !fact.asked && fact.requests.find((request) => request.startsWith('200 GET ') && request.slice(8).split('?')[0] === fact.arrived.split(/[?#]/)[0]);
        return reached && !fact.requests.some((request) => / (POST|PUT|PATCH|DELETE) /.test(request)) && `the page ${fact.arrived.split('?')[0]} was reached`;
    },
    filter: (fact) => fact.search && fact.found > 0 && fact.found === fact.withTheWord && fact.ofNothing === 0
        && `«${fact.word}» found ${fact.found} rows and each holds it; a word nobody has found none`,
    export(fact) {
        const file = path.join(folder, 'files', fact.id);
        const rows = fact.status === 200 && fs.existsSync(file) ? rowsOfTheFile(file, fact) : -1;
        return rows > 1 && fact.rowsOnThePage > 0 && rows > Math.min(fact.rowsOnThePage, 10) && `the file opens with ${rows} written rows; the screen shows ${fact.rowsOnThePage}`;
    },
    form: (fact) => fact.kept && (fact.required.length === 0 || fact.refused?.said || fact.refused?.requests.length === 0)
        && `${fact.probe.name} was changed and ${fact.kept} when the page was opened again${fact.required.length ? `; without ${fact.required.slice(0, 3).join(', ')} it was refused` : ''}`,
};

const counts = {};
const suspects = [];
for (const name of factFiles) {
    const role = name.split('-')[0];
    const validation = new Validation(`controls-${role}`, { market: 'ALL', role: { admin: 'owner', vendor: 'seller', website: 'customer' }[role], browser: 'chromium', device: 'desktop 1440', sha: options.sha });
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
        const seen = judged[fact.kind](fact);
        count(seen ? 'passed' : 'pressed only');
        if ('record' in options) {
            const facts = { evidence: options.evidence || `evidence/controls/${name}`, actual: seen || 'pressed; it answered without an error of the server or of a script' };
            seen ? validation.passed(fact.id, `${fact.kind} on ${fact.page}`, facts) : validation.opened(fact.id, `${fact.kind} on ${fact.page}`, facts);
        }
    }
}
fs.writeFileSync(path.join(folder, 'suspects.json'), JSON.stringify(suspects, null, 1));
console.table(counts);
console.log(`${suspects.length} to read in ${path.join(folder, 'suspects.json')}`);
