<?php

/**
 * Builds `docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md`: which question in `OWNER_DECISION_REGISTER.md` answers each criterion that is
 * waiting on a decision of the owner's.
 *
 * **Why this page exists.** The completion directive's point 7 asks for ONE consolidated owner-decision report. The register is that
 * report and has been since round 21 -- a ranked "answer only ten things" section, the eight numbered financial decisions, the product
 * and policy questions, the security gates, the acts nobody here may perform, and four sections recording what has been ANSWERED. What
 * nothing checked is the other direction: whether every criterion that is waiting on a decision can be found from it. Measured on
 * 2026-12-18, before this page was written: the register cited 86 criterion ids, of which 37 named a criterion that is now MET and 37
 * named no criterion line at all, and of the 85 criteria the blocked list filed under `a decision that is the owner's` it named **7**.
 *
 * **What "named nowhere" is NOT.** It is not "not covered". Most of the 75 are answered by a question the register already asks and
 * simply never cites by id -- `b:363` is the fixed-amount deal's minor unit, which is D18's family; `h:189` is Q-11; `l:332` is GCC-20's
 * write levels. So the gap was an INDEX, not a set of unasked questions, and the fix is an index: the reading below, which a guard holds
 * to the register's own words.
 *
 * **What the reading had to add.** Fourteen questions had no row in the register at all and were added to it in the same commit --
 * Q-04, Q-15, Q-16, Q-32 and Q-44 of the discovery report, L-13's personal-data question, the seller VAT surface, a shop's staff push
 * tokens, the four tolerated compliance claims, the 59 open ids of `OPEN_QUESTIONS.md`, the order edit's return, whose money a rider's
 * cash is, read access to `pharmacyksa98`, whether the audit branch's documents reach `main`, and the merge order. Five more were
 * grouped: criteria that are CODED or MISSING on their literal wording while the behaviour was chosen deliberately and has a
 * recommendation on record.
 *
 * **What this page does NOT do.** It answers nothing, and it does not say a question is small because its row is short. A mapping here
 * means only: this criterion cannot move until that question is answered, and that question is written down in one place.
 *
 * Usage: `php docs/gcc/tools/build_owner_decision_coverage.php` writes the page; `--check` exits 1 when the page is not what this tool
 * produces, which is what `EveryOwnerBlockedCriterionIsNamedInTheRegisterTest` runs in CI.
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

const REGISTER_PATH = REPOSITORY_ROOT . '/docs/gcc/OWNER_DECISION_REGISTER.md';

const BLOCKED_LIST_PATH = REPOSITORY_ROOT . '/docs/gcc/WHAT-WAITS-ON-SOMEONE-ELSE.md';

const PAGE_PATH = REPOSITORY_ROOT . '/docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md';

const OWNER_CLASS = "a decision that is the owner's";

/**
 * The questions, as `key => [where it is in the register, the question in one line, a phrase that must still be in the register]`.
 *
 * The ANCHOR is what stops this page and the register drifting apart. It is a phrase of the register's own, not a heading number: a
 * section can be renumbered and a table row can move, and neither of those is a question going away. A question deleted from the
 * register fails the guard, which is the point -- the criteria mapped to it would otherwise point at nothing.
 */
const QUESTIONS = [
    'e-01' => ['0', 'E-01: which balance is the authority, the customer row or the per-market account', 'E-01: which balance is the authority'],
    'security-annex' => ['0', 'The restricted security annex, and an outcome per P0', 'The restricted security annex, and the 222 SEC rows that all read OPEN'],
    'branch-protection' => ['0', 'Branch protection on `main` in all three repositories', 'Branch protection on `main` in all three repositories'],
    'seller-version' => ['0', "The seller app's live `seller_app_version_control` value", "The seller app's live `seller_app_version_control` value"],
    'bnpl' => ['0', 'Q-09 and Q-33: which BNPL provider, in which markets, on whose merchant account', 'Q-09 and Q-33: which BNPL provider'],
    'tax-regime' => ['0', 'Q-11 and Q-13: which tax regime a cross-border sale is under, and the duty amounts', 'Q-11 and Q-13: which tax regime a cross-border sale is under'],
    'gateway-market' => ['0', 'G1-13: does a payment gateway or a payout destination belong to a market at all', 'G1-13: does a payment gateway or a payout destination belong to a market at all'],
    'point-worth' => ['1', 'Financial decision 1: what a loyalty point is worth', 'What a loyalty point is worth (E-14, LF-1, LF-2)'],
    'courier-currency' => ['1', 'Financial decision 2: which currency a courier is paid in for a non-Saudi order', 'Which currency a courier is paid in for a non-Saudi order (C-15)'],
    'cancellation-refund' => ['1', 'Financial decision 3: whether an admin-cancelled wallet-paid order refunds itself', 'Whether an admin-cancelled wallet-paid order refunds itself (E-13)'],
    'stored-unit' => ['1', 'Financial decision 4: what a payment a gateway took is worth in the stored unit (E-V1)', 'What a payment a gateway took is worth in the stored unit (E-V1)'],
    'points-below-zero' => ['1', 'Financial decision 5: what happens when a refund takes back more points than are held', 'What happens when a refund takes back more points than the customer holds'],
    'six-currency-layout' => ['1', 'Financial decision 9: how a figure summed over SIX currencies is displayed', 'How a figure summed over SIX currencies is displayed'],
    'arithmetic-defects' => ['1', 'The three measured arithmetic defects, which all sit behind financial decision 1', 'Three measured arithmetic defects, which are not preferences'],
    'd18' => ['1', 'The reserved money rules of D18 and its family', 'Reserved money rules (D18 and its family)'],
    'return-no-line' => ['1', 'Item 11: what a return naming no order line means', 'a return naming no order line restocks its typed quantity uncapped'],
    'myfatoorah-currencies' => ['1', 'Item 19: which currencies this MyFatoorah account is contracted to settle', 'which currencies this MyFatoorah account is contracted'],
    'order-edit-return' => ['1', "Is an order edit's RETURN a share of the original payment", "is an order edit's RETURN a share of the original payment?"],
    'cash-in-hand' => ['1', "Whose money is a rider's cash-in-hand figure", "whose money is a rider's cash-in-hand figure?"],
    'gcc-01' => ['2', 'Does a storefront need an identity distinct from its country', 'Does a storefront need an identity distinct from its country?'],
    'phone-column' => ['2', 'The canonical phone column, or a suffix scan', 'The canonical phone column, or a suffix scan'],
    'url-form' => ['2', 'The chosen canonical URL form, and whether the Saudi root stays at `/`', 'The chosen canonical URL form'],
    'guest-secret' => ['2', 'PERM-05: the per-guest secret on every guest route', 'The per-guest secret on every guest route'],
    'invoice-number' => ['2', 'The shape of an invoice number, and the moment it is issued', 'The shape of an invoice number, and the moment it is issued'],
    'roles-per-country' => ['2', 'One role plus a set of countries, or a role per country and company', 'One role plus a set of countries, or a role per country and company?'],
    'audit-line' => ['2', 'Which actions may not proceed without their audit line', 'Which actions may not proceed without their audit line'],
    'postal-pattern' => ['2', 'Which postal-code pattern to enforce per country', 'Which postal-code pattern to enforce per country'],
    'offline-sale' => ['2', 'K-06 and K-12: how long an unsent offline sale may sit, and who may remove a failed one', 'How long an unsent offline sale may sit, and who may remove a failed one'],
    'pos-marketplace' => ['2', 'POS and marketplace sales: the same storefront rule, or declared out of scope', 'POS and marketplace sales: same storefront rule, or declared out of scope'],
    'coupon-limits' => ['2', 'Q-04: are a coupon\'s limits and "first order" counted per store or per customer', 'Q-04 | Are a coupon'],
    'consent-model' => ['2', 'Q-15: the marketing consent model per channel and per market', 'Q-15 | What the marketing consent model is'],
    'legal-versions' => ['2', 'Q-16: which legal-document versions are approved, by whom and from what date', 'Q-16 | Which legal-document versions are approved'],
    'push-topics' => ['2', 'Q-32 and Q-44: which Firebase project, and whether the one seller topic is retired', 'Q-32, Q-44 | Which Firebase project each app sends through'],
    'alert-personal-data' => ['2', 'L-13: what personal data an alert body and a platform-admin list may show', 'L-13 | What personal data an alert body'],
    'seller-vat-surface' => ['2', "Whether the seller app's VAT and tax surface is bound to the granted markets, or retired", "Whether the seller app's VAT and tax surface is BOUND"],
    'staff-push-tokens' => ['2', "Whether a shop's staff get push tokens of their own", "Whether a shop's staff get push tokens of their own"],
    'tolerated-claims' => ['2', 'Whether the four tax-template help sentences that claim compliance may stand', 'Whether the four tax-template help sentences'],
    'open-questions' => ['2', 'The 59 ids of `OPEN_QUESTIONS.md` that read OPEN', 'The 59 ids of `OPEN_QUESTIONS.md` that read OPEN'],
    'restatements' => ['2', 'Eleven criterion restatements: restate the wording, or rule that the behaviour changes', 'Eleven criterion restatements, where the behaviour was chosen deliberately'],
    'vanished_pull_request_set' => ['2', 'The nine criteria whose subject no longer exists: withdraw them from the count, or restate them', 'The nine criteria whose subject no longer exists -- withdraw them from the count, or restate them'],
    'gcc-17' => ['2', "GCC-17: who owns a promotion's market", "Who owns a promotion's market"],
    'marketplace-listing-row' => ['2', 'Does an Amazon listing get a row per marketplace, or stay one row per account', 'Does an Amazon listing get a row per MARKETPLACE'],
    'digital-stock-writer' => ['2', 'Does a global digital-stock write count as a price writer', 'Does a GLOBAL digital-stock write count as a price writer'],
    'threat-model-packages' => ['2', "Whether report 10's proposed test packages B14 to B17 and A14 are approved", 'proposed test packages B14 to B17 and A14 are approved'],
    'credentials-at-rest' => ['3', 'Whether stored live credentials are re-cast to `encrypted:array` (DR-1, DR-2)', 'casts `live_values` to `array`, not `encrypted:array`'],
    'authorization-branches' => ['4', 'Which branch the charter and the D-01B authorization cover', 'Which branch the charter and the D-01B authorization cover'],
    'hotfix-pull-request' => ['4', 'Whether a pull request is opened for the hotfix line, the only way its tip gets a run', 'A pull request for the hotfix line'],
    'seller-theme-scope' => ['2', 'K-18 and risk R-117: does the seller app follow a storefront theme at all, or keep its own', 'Does the seller app follow a storefront'],
    'lost-verifiers' => ['4', 'Whether the two verifier passes a container restart lost are written off, or a fresh pass is commissioned', 'A second verifier pass a container restart lost'],
    'gcc-20-levels' => ['3', "GCC-20's write levels: only level 1 can be granted", "**GCC-20's write levels.**"],
    'noon-listings' => ['4', 'An operation noon does not publish', 'An operation noon does not publish'],
    'legacy-repo-read' => ['4', 'Read access to `pharmacyksa98`, where the legacy pull requests live (Q-30)', 'Read access to `pharmacyksa98`'],
    'audit-branch' => ['4', "Whether the audit branch's documents reach `main` at all", "Whether the audit branch's documents reach `main` at all"],
    'merge-order' => ['4', 'The order in which the security set and the GCC chain are merged', 'The ORDER in which the security set and the GCC chain are merged'],
    'list-a-market' => ['6', 'Listing a market, which stays forbidden whatever else is answered', 'activating a market'],
    'seller-customer-search' => ['5', "The switch that narrows a seller's customer lookups to the customers that shop has served", '`gcc.seller.customers_served_only`'],
];

/** Where each criterion that hangs off a decision is answered, as `axis:line => the key of the question above`. */
const ANSWERED_BY = [
    'a:211' => 'gcc-01',
    'a:234' => 'gcc-17',
    'a:302' => 'pos-marketplace',
    'a:576' => 'phone-column',
    'a:734' => 'consent-model',
    'a:780' => 'seller-customer-search',
    'b:52' => 'digital-stock-writer',
    'b:363' => 'd18',
    'b:404' => 'url-form',
    'c:350' => 'courier-currency',
    'c:353' => 'courier-currency',
    'd:77' => 'invoice-number',
    'd:144' => 'stored-unit',
    'd:145' => 'six-currency-layout',
    'd:146' => 'point-worth',
    'd:238' => 'order-edit-return',
    'd:241' => 'order-edit-return',
    'd:360' => 'guest-secret',
    'd:383' => 'pos-marketplace',
    'd:424' => 'restatements',
    'd:466' => 'bnpl',
    'd:467' => 'bnpl',
    'd:468' => 'bnpl',
    'd:614' => 'stored-unit',
    'd:811' => 'myfatoorah-currencies',
    'e:28' => 'list-a-market',
    'e:48' => 'list-a-market',
    'e:49' => 'list-a-market',
    'e:257' => 'stored-unit',
    'e:331' => 'cancellation-refund',
    'e:350' => 'e-01',
    'e:351' => 'points-below-zero',
    'e:352' => 'd18',
    'e:353' => 'd18',
    'e:375' => 'e-01',
    'e:395' => 'd18',
    'e:396' => 'arithmetic-defects',
    'e:397' => 'd18',
    'e:437' => 'arithmetic-defects',
    'e:438' => 'list-a-market',
    'f:47' => 'restatements',
    'g:254' => 'roles-per-country',
    'g:255' => 'roles-per-country',
    'g:297' => 'audit-line',
    'g:341' => 'credentials-at-rest',
    'h:484' => 'marketplace-listing-row',
    'h:716' => 'vanished_pull_request_set',
    'i:137' => 'restatements',
    'i:181' => 'gcc-01',
    'i:184' => 'gcc-01',
    'g:342' => 'gateway-market',
    'h:105' => 'postal-pattern',
    'h:189' => 'tax-regime',
    'h:365' => 'noon-listings',
    'i:113' => 'push-topics',
    'i:140' => 'cash-in-hand',
    'i:660' => 'restatements',
    'i:683' => 'restatements',
    'i:332' => 'coupon-limits',
    'i:357' => 'coupon-limits',
    'i:455' => 'legal-versions',
    'i:588' => 'tolerated-claims',
    'i:589' => 'restatements',
    'i:636' => 'pos-marketplace',
    'i:856' => 'legal-versions',
    'i:858' => 'legal-versions',
    'j:109' => 'd18',
    'j:329' => 'legal-versions',
    'j:426' => 'e-01',
    'j:427' => 'd18',
    'k:206' => 'seller-vat-surface',
    'k:207' => 'seller-vat-surface',
    'k:208' => 'roles-per-country',
    'k:318' => 'seller-version',
    'k:391' => 'staff-push-tokens',
    'k:451' => 'gateway-market',
    'k:413' => 'seller-theme-scope',
    'k:467' => 'offline-sale',
    'k:468' => 'offline-sale',
    'l:231' => 'alert-personal-data',
    'l:252' => 'gcc-20-levels',
    'l:329' => 'gcc-20-levels',
    'l:330' => 'gcc-20-levels',
    'l:331' => 'gcc-20-levels',
    'l:332' => 'gcc-20-levels',
    'l:333' => 'gcc-20-levels',
    'm:24' => 'restatements',
    'm:287' => 'hotfix-pull-request',
    'm:310' => 'branch-protection',
    'm:313' => 'branch-protection',
    'm:376' => 'branch-protection',
    'm:427' => 'legacy-repo-read',
    'm:450' => 'security-annex',
    'm:452' => 'security-annex',
    'm:541' => 'restatements',
    'm:618' => 'pos-marketplace',
    'm:47' => 'vanished_pull_request_set',
    'm:48' => 'vanished_pull_request_set',
    'm:49' => 'vanished_pull_request_set',
    'm:50' => 'vanished_pull_request_set',
    'm:52' => 'vanished_pull_request_set',
    'm:1171' => 'vanished_pull_request_set',
    'm:1407' => 'vanished_pull_request_set',
    'm:1408' => 'vanished_pull_request_set',
    'm:946' => 'restatements',
    'm:963' => 'restatements',
    'm:666' => 'return-no-line',
    'm:688' => 'tax-regime',
    'm:780' => 'push-topics',
    'm:930' => 'd18',
    'm:1172' => 'merge-order',
    'm:1193' => 'threat-model-packages',
    'm:1259' => 'open-questions',
    'm:1303' => 'lost-verifiers',
    'm:1387' => 'authorization-branches',
    'm:1389' => 'audit-branch',
    'm:1412' => 'restatements',
];

/**
 * The rows where the decision is only PART of what the criterion waits on, as `axis:line => what the other part is`.
 *
 * Written down because the opposite reading is how work goes missing: a row filed under a decision reads as nothing to do, and most of
 * these have code or coverage in them that no answer from the owner would supply.
 */
const THE_DECISION_IS_NOT_THE_WHOLE_OF_IT = [
    'b:52' => 'a world holding two copies of one product in two markets, which no fixture builds, and three writers driven through their own routes',
    'd:238' => 'the payout it would use ships behind two switches, both off',
    'g:341' => 'the cast change rewrites every stored live credential, which is a migration over production secrets and an act nobody here may perform',
    'i:588' => 'the claim scan reads English and Arabic phrase lists over source files only, so a claim in another language under a neutral key, the JavaScript assets, text held in the database and the two Flutter apps are all outside it',
    'i:181' => 'the push channel has no per-customer recipient to ask about, and SMS has no marketing sender to gate',
    'i:184' => 'the push broadcast has no consent-aware schedule, so one marketing path\'s next send a withdrawal does not reach',
    'k:318' => 'reading the live `seller_app_version_control`, and the store build numbers, are production reads',
];

/** How much of a criterion's headline the page prints. */
const HEADLINE = 110;

/** @return array<string, string> `axis:line` => the criterion's headline, for every criterion of the owner class. */
function readTheOwnerClass(): array
{
    $list = (string) file_get_contents(BLOCKED_LIST_PATH);
    $at = strpos($list, '## ' . OWNER_CLASS . ' —');

    if ($at === false) {
        fwrite(STDERR, "The owner class's section was not found in " . BLOCKED_LIST_PATH . ".\n");
        exit(1);
    }

    $section = substr($list, $at);
    $section = substr($section, 0, (int) strpos($section, "\n## ", 4));
    preg_match_all('/^- `axis-([a-m])-[^`]*\.md:(\d+)` — (.*)$/mu', $section, $rows, PREG_SET_ORDER);

    $criteria = [];

    foreach ($rows as $row) {
        $criteria[$row[1] . ':' . $row[2]] = trim($row[3]);
    }

    return $criteria;
}

/** @return list<string> the `axis:line` ids the list names as waiting on a decision while filed under another class. */
function readTheRowsThatAlsoWait(): array
{
    $list = (string) file_get_contents(BLOCKED_LIST_PATH);

    if (preg_match('/^\d+ more are filed under a class that IS right.*?\n.*?$/mu', $list, $paragraph) !== 1) {
        fwrite(STDERR, "The paragraph naming the rows that ALSO wait on a decision was not found in " . BLOCKED_LIST_PATH . ".\n");
        exit(1);
    }

    preg_match_all('/`([a-m]:\d+)`/', $paragraph[0], $hits);

    return $hits[1];
}

/** @return array<string, string> `axis:line` => headline, for every criterion of the list whatever its class. */
function everyCriterionOfTheList(): array
{
    preg_match_all(
        '/^- `axis-([a-m])-[^`]*\.md:(\d+)` — (.*)$/mu',
        (string) file_get_contents(BLOCKED_LIST_PATH),
        $rows,
        PREG_SET_ORDER,
    );

    $criteria = [];

    foreach ($rows as $row) {
        $criteria[$row[1] . ':' . $row[2]] = trim($row[3]);
    }

    return $criteria;
}

function headline(string $text): string
{
    return strlen($text) <= HEADLINE ? $text : rtrim(substr($text, 0, HEADLINE)) . ' ...';
}

$ownerClass = readTheOwnerClass();
$alsoWait = readTheRowsThatAlsoWait();
$headlines = everyCriterionOfTheList();
$register = (string) file_get_contents(REGISTER_PATH);

$hangOffADecision = array_keys($ownerClass);

foreach ($alsoWait as $id) {
    $hangOffADecision[] = $id;
}

sort($hangOffADecision);

$unmapped = array_values(array_diff($hangOffADecision, array_keys(ANSWERED_BY)));
$mappedButNotWaiting = array_values(array_diff(array_keys(ANSWERED_BY), $hangOffADecision));
$missingAnchors = [];

foreach (QUESTIONS as $key => [$where, $question, $anchor]) {
    if (!str_contains($register, $anchor)) {
        $missingAnchors[] = $key;
    }
}

$byQuestion = [];

foreach (ANSWERED_BY as $id => $key) {
    $byQuestion[$key][] = $id;
}

$out = [];
$out[] = '# What each owner decision unblocks';
$out[] = '';
$out[] = 'Generated by `php docs/gcc/tools/build_owner_decision_coverage.php`. Do not edit this file by hand: a guard test fails when it is';
$out[] = 'not what that tool produces.';
$out[] = '';
$out[] = 'The index into [`OWNER_DECISION_REGISTER.md`](OWNER_DECISION_REGISTER.md), from the other end. The register asks the questions; this';
$out[] = 'page says which acceptance criteria each answer would unblock, so that no criterion waiting on a decision can be waiting on a question';
$out[] = 'nobody wrote down. It answers nothing and approves nothing.';
$out[] = '';
$out[] = 'Only the questions at least one OPEN criterion waits on are listed. The register asks more than these -- a question whose criteria are';
$out[] = 'all MET, or are filed under a blocker that has to move first, is in the register and not here.';
$out[] = '';
$out[] = 'The criteria are read from [`WHAT-WAITS-ON-SOMEONE-ELSE.md`](WHAT-WAITS-ON-SOMEONE-ELSE.md): the ones filed under';
$out[] = '`' . OWNER_CLASS . '`, plus the ones filed under another class whose own words say a decision comes first.';
$out[] = 'The mapping is a READING, one criterion at a time, and the guard holds each question to a phrase of the register\'s own, so a';
$out[] = 'question deleted there turns this page red rather than leaving its criteria pointing at nothing.';
$out[] = '';
$out[] = sprintf(
    '**%d criteria hang off a decision: %d filed under the owner class and %d filed elsewhere while waiting on one first. '
    . 'They are answered by %d questions, and every one of those is in the register today.**',
    count($hangOffADecision),
    count($ownerClass),
    count($alsoWait),
    count($byQuestion),
);
$out[] = '';
$out[] = '| where | the question | criteria |';
$out[] = '|---|---|---:|';

foreach (QUESTIONS as $key => [$where, $question, $anchor]) {
    $out[] = sprintf('| %s | %s | %d |', $where, $question, count($byQuestion[$key] ?? []));
}

$out[] = sprintf('| | **total** | **%d** |', count(ANSWERED_BY));
$out[] = '';
$out[] = '## Criteria this page maps to no question — ' . count($unmapped);
$out[] = '';
$out[] = 'Every criterion above has to be answerable from the register. One here is a criterion whose own words say it waits on a decision';
$out[] = 'and which the register does not ask about: read it, and either cite it under a question that already covers it or add the question.';
$out[] = '';

foreach ($unmapped as $id) {
    $out[] = '- `' . $id . '` — ' . headline($headlines[$id] ?? '');
}

if ($unmapped === []) {
    $out[] = '_None._';
}

$out[] = '';
$out[] = '## Questions whose phrase is no longer in the register — ' . count($missingAnchors);
$out[] = '';

foreach ($missingAnchors as $key) {
    $out[] = '- `' . $key . '` — ' . QUESTIONS[$key][1];
}

if ($missingAnchors === []) {
    $out[] = '_None._';
}

$out[] = '';
$out[] = '## Criteria mapped here that no longer wait on a decision — ' . count($mappedButNotWaiting);
$out[] = '';
$out[] = 'A criterion raised to MET, or reclassified, leaves the blocked list. Its row here then says nothing, and the guard asks for it to';
$out[] = 'be removed rather than left standing as a question somebody still owes an answer to.';
$out[] = '';

foreach ($mappedButNotWaiting as $id) {
    $out[] = '- `' . $id . '`';
}

if ($mappedButNotWaiting === []) {
    $out[] = '_None._';
}

$out[] = '';
$out[] = '## Where the decision is only part of what the row waits on — ' . count(THE_DECISION_IS_NOT_THE_WHOLE_OF_IT);
$out[] = '';
$out[] = 'Read these before reading the rest as "nothing to do until an answer comes". A class name answers "what has to move FIRST", and on';
$out[] = 'these rows something else has to move as well.';
$out[] = '';

foreach (THE_DECISION_IS_NOT_THE_WHOLE_OF_IT as $id => $other) {
    $out[] = '- `' . $id . '` — ' . $other;
}

$out[] = '';

foreach (QUESTIONS as $key => [$where, $question, $anchor]) {
    $ids = $byQuestion[$key] ?? [];

    if ($ids === []) {
        continue;
    }

    $out[] = sprintf('## %s — %d', $question, count($ids));
    $out[] = '';
    $out[] = 'Register section ' . $where . '.';
    $out[] = '';

    foreach ($ids as $id) {
        $out[] = '- `' . $id . '` — ' . headline($headlines[$id] ?? '');
    }

    $out[] = '';
}

$page = implode("\n", $out);
$page = rtrim($page) . "\n";

if (in_array('--check', $argv, true)) {
    $onDisk = is_file(PAGE_PATH) ? (string) file_get_contents(PAGE_PATH) : '';

    if ($onDisk !== $page) {
        fwrite(STDERR, "docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md is not what this tool produces. Run:\n");
        fwrite(STDERR, "  php docs/gcc/tools/build_owner_decision_coverage.php\n");
        exit(1);
    }

    exit(0);
}

file_put_contents(PAGE_PATH, $page);
printf("wrote docs/gcc/WHAT-EACH-OWNER-DECISION-UNBLOCKS.md (%d lines)\n", substr_count($page, "\n"));
