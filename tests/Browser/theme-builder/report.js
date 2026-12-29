/*
 * docs/theme-v2/BUILDER_ACCEPTANCE.md, written from what the runs left behind and from nothing else.
 *
 *   node tests/Browser/theme-builder/report.js
 */
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { isSeen, read, schema } = require('./lib');

const plan = schema();
const PASSES = { desktop: 'On a wide screen', tablet: 'Own value for a tablet', mobile: 'Own value for a phone', dark: 'Own value in the dark palette', app: 'Own value for the app', motion: 'Motion', arrangements: 'Again in each arrangement', footer: 'Standing in the footer' };
const STEPS = [
    ['Add it to a page', 'added'], ['Its own settings appear, and only those', 'its settings'], ['Change every setting it offers', 'every setting changed'], ['Change every setting of its cards', 'every card setting changed'],
    ['The change shows in the preview', 'seen in the preview'], ['Saved as a draft', 'saved as a draft'], ['Reopen the editor: every value is still there', 'kept after reopening'], ['Duplicate', 'duplicated'],
    ['Reorder, by keyboard', 'moved with the keyboard'], ['Hide and show', 'hidden and shown'], ['Delete from the draft, undo, redo', 'deleted, undone, redone'], ['Desk, tablet and phone', 'on every screen size'],
    ['Arabic and English', 'Arabic and English'], ['Light and dark', 'light and dark'], ['The website and the app', 'in the app'], ['No error of a script on the way', 'no error on the page'],
];
const FEW = 10;
const named = (types) => (types.length > FEW ? `${types.length} components` : types.map((type) => `\`${type}\``).join(', '));
const failed = (answer) => answer === undefined || /^no\b/.test(answer);
/* What a page is there for, its list or its form, is protected: the editor offers no copy, no move, no hiding and no deletion of it. */
const offeredNot = (type, name) => /^not offered/.test(journeys[type]?.steps[name] || '');
const lines = [];
const say = (...text) => lines.push(...text);

const journeys = Object.fromEntries(plan.sections.map(({ type }) => [type, read(`journey/${type}.json`, null)]));
const lived = Object.values(journeys).filter(Boolean);
/* A run may be older than the editor: what the editor no longer offers for a component is not counted. A setting of a card has a point in its name. */
const stillOffered = ({ offered }, key) => { const name = key.split(' @')[0]; return name.includes('.') || offered.includes(name) || offered.includes(name.replace(/_(tablet|mobile|dark|app)$/, '')); };
const effects = Object.fromEntries(Object.keys(PASSES).map((pass) => {
    const found = read(`effects-${pass}.json`, {});
    plan.sections.forEach((section) => { const one = found[section.type]; if (one) one.settings = one.settings.filter(({ key }) => stillOffered(section, key)); });
    return [pass, found];
}));

/* A setting works when a value of it changes what a shopper sees. A choice that changes nothing is named, since it can only be the one that is worn already. */
const judged = Object.fromEntries(Object.entries(effects).map(([pass, found]) => {
    const settings = {}; let broken = 0;
    Object.entries(found).forEach(([type, { settings: tried, broken: errors, ranForeignScript }]) => {
        if ((errors || []).length || ranForeignScript) broken++;
        tried.forEach(({ key, value, changes }) => { const one = (settings[`${type}.${key}`] ||= { with: 0, without: [] }); if (changes.length) one.with++; else one.without.push(value); });
    });
    const all = Object.entries(settings);
    const isForTheTeam = (name) => { const [, kind, key] = name.split(' @')[0].split('.'); return key && plan.cards[kind]?.[key]?.hint === 'only_you_see_it'; };
    return [pass, { components: Object.keys(found).length, settings: all.length, values: all.reduce((sum, [, one]) => sum + one.with + one.without.length, 0), idle: all.filter(([name, one]) => !one.with && !isForTheTeam(name)), ofTheTeam: all.filter(([name]) => isForTheTeam(name)).map(([name]) => name.split(' @')[0]), quiet: all.filter(([, one]) => one.with && one.without.length), broken }];
}));

const git = (...of) => execFileSync('git', of, { encoding: 'utf8' }).trim();
const offered = plan.sections.reduce((sum, section) => sum + section.offered.length, 0);
const ofCards = Object.values(plan.cards).reduce((sum, fields) => sum + Object.keys(fields).length, 0);
say('# Theme Studio: acceptance of the builder', '', '<!-- Written by tests/Browser/theme-builder/report.js from the results of the runs. Do not edit by hand. -->', '',
    `Written on ${new Date().toISOString().slice(0, 10)} at ${git('rev-parse', '--short', 'HEAD')} from the last result of every run, on an isolated test shop with test products. How to repeat it: [tests/Browser/theme-builder/README.md](../../tests/Browser/theme-builder/README.md).`, '',
    `${plan.sections.length} components, ${offered} settings offered over all of them, ${Object.keys(plan.cards).length} kinds of cards with ${ofCards} settings. ${lived.length} components went through the editor by hand of a browser, ${lived.filter(({ steps }) => !Object.values(steps).some(failed)).length} of them without a failed step.`, '',
    '## The steps', '', '| Step | Components that passed | Did not pass |', '| --- | --- | --- |');
STEPS.forEach(([words, name]) => {
    const asked = plan.sections.filter(({ type, cards }) => (name !== 'every card setting changed' || cards.length) && !offeredNot(type, name));
    const not = asked.filter(({ type }) => failed(journeys[type]?.steps[name]));
    say(`| ${words} | ${asked.length - not.length} of ${asked.length} | ${named(not.map(({ type }) => type))} |`);
});
const once = read('publish.json', {});
Object.entries(once).forEach(([name, answer]) => say(`| ${name[0].toUpperCase()}${name.slice(1)} (once, for a page with several components) | ${failed(answer) ? 'no' : 'yes'} | ${failed(answer) ? answer.replace(/\|/g, '/') : ''} |`));
if (!Object.keys(once).length) say('| Publish, compare, restore | not run | |');

say('', '## Does every setting do something?', '', 'Each value is drawn beside the same component without it, and what a shopper sees of the two is compared.', '', '| Pass | Components | Settings | Values | Settings without effect | Components with a script error |', '| --- | --- | --- | --- | --- | --- |');
Object.entries(judged).forEach(([pass, one]) => say(`| ${PASSES[pass]} | ${one.components} | ${one.settings} | ${one.values} | ${one.idle.length} | ${one.broken} |`));
/* A setting that is quiet in several arrangements is one line, not one for each of them. */
const list = (which, words) => {
    const found = new Map();
    Object.entries(judged).forEach(([pass, one]) => one[which].forEach(([key, { without }]) => {
        const [setting, arrangement] = key.split(' @');
        const line = `- \`${setting}\` = ${without.map((value) => `\`${String(value).slice(0, 40)}\``).join(', ')} (${PASSES[pass].toLowerCase()}`;
        found.set(line, [...(found.get(line) || []), ...(arrangement ? [arrangement.split('=')[1]] : [])]);
    }));
    if (found.size) say('', words, '', ...[...found].map(([line, where]) => `${line}${where.length ? `: ${where.join(', ')}` : ''})`));
};
/* What the test shop has nothing for, and what no shopper is meant to see: named with the place that proves it. */
const PROVEN = {
    'category_showcase.banner': 'the categories of the test shop have no banner of their own; `ACategoryWithNothingToSellLeavesNoEmptyHeadingTest`',
    'testimonials.min_rating': 'the best voices of the test shop all have five stars; `AMarketShowsItsOwnReviewsAndItsOwnDealOfTheDayTest`',
    'featured_product.show_rating': 'the first product has no stars yet; seen with a product that has some',
    'bundle.who_pays': 'a matter of the accounts, which no shopper sees',
    'bundle.shop_share': 'a matter of the accounts, which no shopper sees',
};
const proven = new Set();
Object.values(judged).forEach((one) => { one.idle = one.idle.filter(([key]) => { const setting = key.split(' @')[0]; if (PROVEN[setting]) proven.add(setting); return !PROVEN[setting]; }); });
list('idle', 'Settings no value of which changed anything:');
if (proven.size) say('', 'Settings the run cannot see on the test shop:', '', ...[...proven].map((setting) => `- \`${setting}\`: ${PROVEN[setting]}`));
const ofTheTeam = [...new Set(Object.values(judged).flatMap((one) => one.ofTheTeam))];
if (ofTheTeam.length) say('', `${ofTheTeam.map((name) => `\`${name}\``).join(', ')}: the name of a card in the list of the editor. No shopper is meant to see it, and it is not counted as without effect.`);
list('quiet', 'Settings that work, with single values that changed nothing on the test shop. Each is the value the component wears already there, or a bound its content does not reach:');

/* A name, a class or a number that is written differently and drawn the same. What a section does with it is watched by behaviours.js; what a reader is told of a picture is never seen. */
const watched = read('behaviours.json', {});
const spoken = (key) => key.split('.').pop() === 'image_alt';
const onlyWritten = new Map();
plan.sections.forEach(({ type }) => {
    const found = ['desktop', 'mobile', 'arrangements'].flatMap((pass) => effects[pass][type]?.settings || []);
    [...new Set(found.map(({ key }) => key.split(' @')[0]))].forEach((key) => {
        const tried = found.filter((one) => one.key.split(' @')[0] === key).map(({ changes }) => changes).filter((changes) => changes.length);
        if (tried.length && !tried.some(isSeen) && !spoken(key)) onlyWritten.set(key, [...(onlyWritten.get(key) || []), type]);
    });
});
const acts = Object.entries(watched).filter(([, one]) => one.acts);
if (acts.length) say('', 'Settings that change what a section does, each watched at work with two values:', '', '| Setting | With one value | With another |', '| --- | --- | --- |', ...acts.map(([name, one]) => `| \`${name}\` | ${one.says} | ${one.then} |`));
const left = [...onlyWritten].map(([key, types]) => [key, types.filter((type) => !watched[`${type}.${key}`]?.acts)]).filter(([, types]) => types.length);
if (left.length) say('', 'Settings that are written into the page of these components and drawn the same, because the component has nothing such a setting could act on:', '', ...left.map(([key, types]) => `- \`${key}\`: ${types.map((type) => `\`${type}\``).join(', ')}`));

const byHand = read('look-controls.json', null);
const worn = Object.entries(read('look-effects.json', {}));
const noneOf = (found) => Object.entries(found).filter(([, answer]) => answer !== 'yes');
say('', '## The look all pages wear', '');
if (byHand) {
    say('Every control of the panel "Look and motion" was changed in the browser, sent, and read again after the editor was opened anew.', '', '| Controls | Changed and kept | Not |', '| --- | --- | --- |',
        ...[['Ready-made looks, worn by the preview', byHand.presets], ['For the website and the app', byHand.web], ['For the app alone', byHand.app], ['Back to the ready-made look', { reset: byHand.reset }]].map(([words, found]) => `| ${words} | ${Object.keys(found).length - noneOf(found).length} of ${Object.keys(found).length} | ${noneOf(found).map(([name, answer]) => `\`${name}\` ${answer.replace(/\|/g, '/')}`).join('; ')} |`));
} else say('The controls of the panel were not run.');
if (worn.length) {
    const idle = worn.filter(([, tried]) => !tried.some(({ where }) => where));
    const quiet = worn.filter(([name, tried]) => !idle.some(([other]) => other === name) && tried.some(({ where }) => !where));
    say('', `Each value was then laid beside the same pages without it (home, a list, a product, signing in; a desk, a tablet, a phone): ${worn.length} settings, ${worn.reduce((sum, [, tried]) => sum + tried.length, 0)} values, ${idle.length} settings without effect.`);
    if (idle.length) say('', ...idle.map(([name]) => `- \`${name}\``));
    if (quiet.length) say('', 'Settings that work, with single values that changed nothing on these pages:', '', ...quiet.map(([name, tried]) => `- \`${name}\` = ${tried.filter(({ where }) => !where).map(({ value }) => `\`${value}\``).join(', ')}`));
} else say('', 'What each value changes was not run.');

say('', '## What a day at work does to an editor', '', '| Case | Result |', '| --- | --- |');
const edges = read('edges.json', {});
Object.entries(edges).forEach(([name, answer]) => say(`| ${name[0].toUpperCase()}${name.slice(1)} | ${String(answer).replace(/\|/g, '/')} |`));
if (!Object.keys(edges).length) say('| not run | |');

const attacks = read('attacks.json', {});
const attacked = Object.entries(attacks);
say('', '## Script, markup and style sent as a setting', '', attacked.length ? `Six attacks were put in every setting of ${attacked.length} components and of their cards (${attacked.reduce((sum, [, one]) => sum + one.settings, 0)} settings), and the document that was drawn was examined for what came to life of them. ${attacked.filter(([, one]) => !one.found.length).length} components were clean${attacked.some(([, one]) => one.found.length) ? ':' : '.'}` : 'Not run.');
attacked.filter(([, one]) => one.found.length).forEach(([type, one]) => say(`- \`${type}\`: ${one.found.join(', ')}`));

const walk = read('a11y.json', { screens: {}, keyboard: {} });
const screens = Object.entries(walk.screens);
say('', '## Read by axe, and walked without a mouse', '', screens.length ? `${screens.length} screens of the studio, in Arabic and English, against WCAG 2.2 A and AA: ${screens.filter(([, found]) => !found.length).length} without a finding.${walk.shell?.length ? ` The bar around the studio, which every page of the panel wears, has findings of its own: ${walk.shell.map((one) => `\`${one}\``).join(', ')}.` : ''}` : 'Not run.', '');
screens.filter(([, found]) => found.length).forEach(([name, found]) => say(`- ${name}: ${found.map(({ id, where }) => `${id} (${where[0]})`).join('; ')}`));
if (screens.length) say('', '| Without a mouse | Result |', '| --- | --- |', ...Object.entries(walk.keyboard).map(([name, answer]) => `| ${name[0].toUpperCase()}${name.slice(1)} | ${answer.replace(/\|/g, '/')} |`));

say('', '## What the server refuses by itself', '', 'Proven without a browser, by tests that run on every change:', '', '| Rule | Tests |', '| --- | --- |');
const sources = ['tests/Feature', 'tests/Unit'].flatMap((folder) => git('ls-files', folder).split('\n')).filter((file) => file.endsWith('Test.php'));
require('./proofs.json').forEach(([rule, tests]) => {
    tests.forEach((name) => { const [test, method] = name.split('::'); const file = sources.find((one) => path.basename(one) === `${test}.php`); if (!file || !fs.readFileSync(file, 'utf8').includes(`function ${method}(`)) throw new Error(`There is no ${name}`); });
    say(`| ${rule} | ${tests.map((name) => `\`${name}\``).join('<br>')} |`);
});

say('', '## Component by component', '', '`x` passed, `–` failed or not run, blank does not apply.', '', `| Component | ${STEPS.map((_, place) => place + 1).join(' | ')} | Settings changed | Settings that change what is seen |`, `| --- |${STEPS.map(() => ' --- |').join('')} --- | --- |`);
plan.sections.forEach((section) => {
    const one = journeys[section.type];
    const cells = STEPS.map(([, name]) => ((name === 'every card setting changed' && !section.cards.length) || offeredNot(section.type, name) ? '' : failed(one?.steps[name]) ? '–' : 'x'));
    const tried = ['desktop', 'motion'].flatMap((pass) => effects[pass][section.type]?.settings || []);
    const keys = [...new Set(tried.map(({ key }) => key))];
    say(`| \`${section.type}\` | ${cells.join(' | ')} | ${one ? one.settings.length : 0} of ${section.offered.length} | ${keys.filter((key) => tried.some((it) => it.key === key && it.changes.length)).length} of ${keys.length} |`);
});
say('', 'The numbers above are the steps of the first table in their order. "Settings changed" is what could be changed in one arrangement: a setting that belongs to another arrangement is hidden there, and the second table tries it where it belongs.');
const web = plan.sections.filter(({ app }) => !app?.engine);
say('', '## Only on the website', '', ...web.map(({ type, app }) => `- \`${type}\`: ${String(app).replace(/_/g, ' ')}`), '', 'The editor marks these in the list, in the library and in the inspector.');
const bad = Object.entries(journeys).flatMap(([type, one]) => (one ? Object.entries(one.steps).filter(([, answer]) => failed(answer)).map(([name, answer]) => `- \`${type}\`, ${name}: ${answer}`) : [`- \`${type}\`: not run`]));
say('', '## What did not pass', '', ...(bad.length ? bad : ['Nothing failed in the runs above.']));
say('', '## Not looked at', '', ...fs.readFileSync(path.join(__dirname, 'not-looked-at.md'), 'utf8').trim().split('\n'), '');
fs.writeFileSync('docs/theme-v2/BUILDER_ACCEPTANCE.md', lines.join('\n'));
console.log(`${lines.length} lines, ${bad.length} not passed, idle: ${Object.values(judged).reduce((sum, one) => sum + one.idle.length, 0)}`);
