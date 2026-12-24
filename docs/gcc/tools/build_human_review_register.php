<?php

declare(strict_types=1);

/**
 * The register of what waits on a human reviewer: one entry per criterion, with the proposal written out in full.
 *
 * The owner delegated list C on 2026-12-20 and point 5 of that delegation is this document's whole reason:
 *
 *   "الأربعة عشر التي تحتاج مراجعًا بشريًا في القانون أو المحاسبة أو الترجمة: لست أنت المراجع. اكتب المقترح كاملًا
 *    وعلّمه «بانتظار مراجعة بشرية»، واذكر ما الذي يبقى معطَّلًا حتى تأتي."
 *
 *   -- the fourteen that need a human reviewer in law, accounting or translation: you are not the reviewer. Write the
 *      proposal in full, mark it «بانتظار مراجعة بشرية», and say what stays disabled until the review arrives.
 *
 * WHICH ROWS: not a list typed here. `build_blocked_list.php --of-class=...` is asked, every run, which criteria its own
 * classifier puts in that class, so this file holds no second copy of the patterns -- a copy would be free to disagree with
 * the list the project reads, and the row this then wrote about would be a row that list does not hold.
 *
 * WHAT IS TYPED HERE: the proposal for each. That part cannot be derived, because a criterion says what is missing and not
 * what to ask a reviewer for. So the row set is mechanical and the proposals are authored, and the tool REFUSES (exit 1,
 * writing nothing) in either direction:
 *   - a criterion in the class with no proposal -- so a new reviewer row cannot land unwritten;
 *   - a proposal naming a criterion the class no longer holds -- so a closed row's proposal cannot sit here reading as open.
 * That is the whole guard: `tests/Unit/Ci/EveryHumanReviewRowCarriesItsProposalTest` runs it in `--check` mode.
 *
 * WHAT THIS DOCUMENT IS NOT. It is not a reviewer's answer and it is not a review. Nothing here may be read as approval of
 * any wording, any legal position or any set of books. Where a packet already exists for a review (`docs/gcc/reviews/R1..R6`,
 * registered in `docs/gcc/REVIEW_GATES.md`), the entry points at it rather than restating it: REVIEW_GATES was written on
 * 2026-11-18 and names the reviews, but -- measured 2026-12-22 -- not one of its six packets names the CRITERION it would
 * close, which is the gap this register fills.
 *
 * Usage: php docs/gcc/tools/build_human_review_register.php [--check]
 *   --check  write nothing, exit 1 when the committed register is not what this would write
 */

const REPOSITORY_ROOT = __DIR__ . '/../../..';

const REGISTER_PATH = REPOSITORY_ROOT . '/docs/gcc/WHAT-WAITS-ON-A-HUMAN-REVIEWER.md';

const BLOCKED_LIST_TOOL = __DIR__ . '/build_blocked_list.php';

const THE_CLASS = 'a human reviewer (legal, accounting, translation)';

const AWAITING = 'بانتظار مراجعة بشرية';

/**
 * One entry per criterion of THE_CLASS, keyed by the FIRST 60 CHARACTERS OF THE CRITERION'S OWN TEXT.
 *
 * Not by `<axis letter>:<line>`, and that was MEASURED rather than assumed, twice. A first draft keyed these by line, as the blocked list's
 * own hand-held tables do. Inserting one criterion above line 949 of the axis-m card broke the register entirely: this tool refused to
 * write -- "proposal for m:949, which this class no longer holds" -- so the document could not be regenerated until someone re-keyed
 * fourteen entries by hand. A refusal is the right answer to a row with no proposal; it is the wrong answer to a row that merely moved. So
 * the key is the text, which is what the pinner's own docblock says in one line: a line number is not an identity. The line is DERIVED for
 * printing, from the live tracker, on every run.
 *
 * The same insertion measured against the text key: **eleven of the fourteen survive it and three do not**, and the three are not this
 * tool's doing. `m:949`, `m:1015` and `m:1090` are in `build_blocked_list.php`'s own `READ_RATHER_THAN_MATCHED`, which is keyed BY LINE, so
 * after a shift those readings land on whatever criterion now sits at those lines -- one of which then enters this class carrying no
 * proposal while the three real rows fall out of it. That is the upstream table going stale, and `TheBlockedListIsWhatItsToolProducesTest`
 * already fails loudly on it with the one command that fixes it. This tool's refusal in that window is correct: the class really does hold
 * a row with no proposal until the upstream table is corrected. What the text key buys is that the other eleven are untouched, and that
 * the message names the criterion's own first words rather than a line number, so a reader can see which criterion is meant.
 *
 * `reviewer`  who has to read it, in the words of what they must be qualified in -- NOT a name.
 * `packet`    the reviewer packet that already carries this subject, or null where none does.
 * `proposal`  what the reviewer is being asked, in full, and what is already built so they are not asked to design it.
 * `disabled`  what stays off, refused or unproven until the reading lands. "nothing" where the answer is that nothing is
 *             gated -- which is itself the finding, because an unread Arabic line is live in sa and ae today.
 */
const PROPOSALS = [
    'Registration and the account page show and store the choices' => [
        'reviewer' => 'a lawyer of each market, AND a native Arabic reader (two readings, one row)',
        'packet' => 'R5 for the Arabic half; NONE for the legal half',
        'proposal' => <<<'TEXT'
            The mechanism is built and driven, so neither reviewer is being asked to design anything: `MarketingConsentRecorder`
            writes once and records a withdrawal as its own row, the unsubscribe route is signed, `MarketingConsentAnswer.recordAll`
            is the customer app's one writer for both the registration boxes and the account page, and `StorefrontTopicSubscriber`
            takes a device OFF the topics it does not belong on rather than only adding. What is unread is the PURPOSE TEXT shown
            beside the boxes: the five language files carry a first English-authored string, written by this track.
            Ask the lawyer, per market: is that text a valid and informed basis for marketing consent under that market's law --
            does it name the purposes, the controller and the way to withdraw, in the terms that market requires?
            Ask the native Arabic reader: the sa and ae wording of the same text.
            Both read, since 2026-12-22, three boxes and not one (e-mail, WhatsApp, notifications); that a box stands for every marketing
            message of its channel at that shop and an empty one is a refusal; the link that stops offers, the page after it, and the
            reason in the newsletter's footer.
            The row names a third reason and it is NOT a reviewer's: the clause says "the app" and this is the customer app, the
            seller app having no marketing screen. That reading is this track's and not the plan's, so it is the owner's to settle,
            and it is in the owner register rather than here.
            TEXT,
        'disabled' => <<<'TEXT'
            `GCC_MARKETING_CONSENT` ships OFF. While it is off the device subscribes the one global topic, which is what the app did
            before the feature existed -- the dormant state, not a defect. No consent is collected under the new text in any market
            until both readings land.
            TEXT,
    ],
    'Each row carries storefront, legal entity and currency (PR 1' => [
        'reviewer' => 'accounting or finance, for the books these columns are the books of',
        'packet' => 'R6 (legal and finance: the GCC money and the selling companies)',
        'proposal' => <<<'TEXT'
            The columns are built and the writers fill them; the row's own words are that "the finance review of the ledger columns
            still gates the merge". So the question is not whether it works but whether the column set is what the books need:
            storefront_code, legal_entity, currency_code, reference_type, reference_id, actor_type, actor_id and a unique
            idempotency_key, on both ledgers, filled from the order's own record, from the storefront the payment was started in for
            a gateway top-up, or from the request.
            Two specific questions, because they are the two places this track made a choice a reviewer may not make the same way:
            (1) a LOYALTY row carries storefront and selling company and NO currency, on the reading that points are not money --
            is that right for the books, or must a loyalty row carry the currency it was earned against?
            (2) with every switch off, a Saudi row keeps the market columns EMPTY (the golden row) rather than being backfilled with
            Saudi -- is an empty column the right record of "the only market there was", or does it read as a gap in an audit?
            TEXT,
        'disabled' => <<<'TEXT'
            `GCC_LEDGER_ATTRIBUTION` ships OFF, so no row carries any of it in a live install. The criterion stays CODED and the
            merge of the attribution work waits on this reading, by the row's own statement.
            TEXT,
    ],
    'The markets each channel serves are data verified against ve' => [
        'reviewer' => 'NOT law, accounting or translation -- whoever holds the channel accounts, reading each vendor\'s own published marketplace list',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            The data half is built: each channel's served markets are data on `sales_channels`, `ChannelSettings::marketsOf()` is the
            one answer every reader takes, and `verified: false` is WRITTEN DOWN for all three channels, so the absence of a vendor
            document is readable rather than implied. The criterion stays MISSING on one word of its own text: VERIFIED.
            What is being asked for is a document, not a judgement: per channel, the vendor's own page or contract naming the
            marketplaces it serves, and the date it was read. Then `verified: true` carrying that citation.
            The specific gap the row names: the Amazon list knows no KW, QA, BH or OM marketplace, while QA, BH and OM are accepted
            "where the vendor serves them" -- which is the clause nobody has checked against a vendor document.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing ships disabled, and that is the risk: the three channels answer `verified: false` and the platform still reads
            `marketsOf()` as true. A market a vendor does not in fact serve would be dispatched to until a document says otherwise.
            TEXT,
    ],
    'The Arabic wording of the GCC strings is approved by a nativ' => [
        'reviewer' => 'a native Arabic reader',
        'packet' => 'R5 (native Arabic reader)',
        'proposal' => <<<'TEXT'
            Read `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` -- 739 lines, in the parts the file itself declares -- and for each line either
            approve it or give the replacement. The list is generated by `docs/gcc/tools/list_arabic_strings.py` and held complete by
            `scripts/ci/arabic-review-guard.php`, which fails a pull request that adds an Arabic line the file does not hold. So the
            reviewer is not being asked to find the strings; they are collected, deduplicated and attributed to the change that added
            each.
            TEXT,
        'disabled' => <<<'TEXT'
            NOTHING is disabled by this, which is the row's point: every Arabic line this programme added is LIVE in the sa and ae
            locales today, unread. The guard keeps the list complete; it cannot make anyone read it.
            TEXT,
    ],
    'Each non-default country has a recorded independent legal re' => [
        'reviewer' => 'a lawyer or a firm OF THAT COUNTRY, one per non-default market',
        'packet' => 'NONE (the mechanism is documented at docs/gcc/I2-07-LEGAL-REVIEW.md)',
        'proposal' => <<<'TEXT'
            The mechanism is built and fails closed, which is the unusual thing about this row: it is not a document about a gate, it
            IS the gate. `StorefrontLegalReview` keeps who reviewed a storefront's legal texts, where the opinion is written and the
            day, with an audit line in the same transaction; `php artisan gcc:storefront:legal-review <CC> --by=… --reference=… --on=…`
            records it, `--status` exits 1 while a storefront has none, `--revoke` withdraws it. `record()` refuses a tool or an
            assistant as the reviewer (best effort on free text), refuses no source, refuses a day that is not YYYY-MM-DD and refuses
            a day in the future. A stored row that does not say all of it counts for nothing.
            What is needed is the opinion itself, per non-default market: who reviewed the texts, where the opinion is written, and
            the date. Nothing in the platform can stand in for it, and this track must not be named as the reviewer -- `record()`
            refuses that by design.
            TEXT,
        'disabled' => <<<'TEXT'
            A storefront other than the grandfathered Saudi one CANNOT SELL until its record exists: `StorefrontLegalReadiness`
            refuses. So every non-default market is closed until its own lawyer has read its texts. Country activation is the owner's
            and is forbidden to this track in any case.
            TEXT,
    ],
    'It is where the people who need it can find it (**THE FIGURE' => [
        'reviewer' => 'the same lawyers as i:590 -- this row asks only that they can find what they are to read',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            The location half is ANSWERED and the row says so: `docs/gcc/audits` holds 66 files on origin/main (re-measured
            2026-11-29 at ce536e2a; 68 on this tree), and the three files this requirement's sibling criteria cite are among them by
            exact path. So the audit the legal review will be read against is on the default branch, not on one branch of one account.
            Nothing is left to build. The row is CODED for exactly the reason i:590 is: the review has not happened. It closes when
            i:590's reviews land and the reviewer confirms they read the audit where it is.
            TEXT,
        'disabled' => <<<'TEXT'
            As i:590: every non-default market is refused by `StorefrontLegalReadiness` until that market's record exists.
            TEXT,
    ],
    'A native Arabic reader has approved the 11 scan strings, inc' => [
        'reviewer' => 'a native Arabic reader',
        'packet' => 'R5 (native Arabic reader)',
        'proposal' => <<<'TEXT'
            The strings are in the seller app at `assets/language/ar.json`, the `scan_*` keys -- read 2026-12-22 and now TWELVE keys
            where this criterion says eleven, so the reviewer reads the file rather than a count: `scan_item_or_add_from_item`,
            `scan_shared_code_title`, `scan_shared_code_choose_country`, `scan_shared_code_open_list`, `scan_open_product_list`,
            `scan_market_unavailable`, and the six country names `scan_country_{sa,ae,kw,qa,bh,om}`.
            The named question is real and is a choice between two words this track could not make: `scan_item_or_add_from_item`
            reads «مسح العناصر ضوئيًا» (المسح الضوئي, optical scanning) while `scan_shared_code_open_list` reads «لا يمكن للمسح أن
            يختار بينها» (المسح alone). One of the two is the word this product should use in both places, and which is a reader's
            judgement, not a machine's.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing: the scan ships with this wording in the seller app's Arabic locale today. The row records that it was never read,
            not that it is withheld.
            TEXT,
    ],
    'A native Arabic reader has approved the two server messages ' => [
        'reviewer' => 'a native Arabic reader',
        'packet' => 'R5 (native Arabic reader)',
        'proposal' => <<<'TEXT'
            The two sentences the scan can show that come from the SERVER, not the app: they live in the backend's `sa` and `ae`
            language files, so a reader approving the app's twelve keys has not thereby approved these. `OWNER_PR_GUIDE` asked for
            this read against pull request 72 and no answer is on record.
            Read with k:298, because the app and the server say the same thing to the same person and a reader approving one wording
            in the app and another on the server would leave the scan speaking in two voices.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing: both sentences are live in sa and ae.
            TEXT,
    ],
    'Every Arabic string a pull request of lavkoo adds is on a na' => [
        'reviewer' => 'a native Arabic reader',
        'packet' => 'R5 (native Arabic reader)',
        'proposal' => <<<'TEXT'
            This row is about the LIST, not the reading, and the list half is closed mechanically: `scripts/ci/arabic-review-guard.php`
            fails any pull request of this repository that adds an Arabic line `docs/gcc/ARABIC_TEXT_FOR_REVIEW.md` does not hold, so
            the list can no longer go short by anyone forgetting to regenerate it -- which is how it once went 120 lines short.
            What is left is the row's own last five words: "nobody has read them". That is i:412's reading, and this row closes with it.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing is disabled. The guard blocks a pull request that ADDS an unlisted Arabic line; it does not block one whose listed
            lines are unread.
            TEXT,
    ],
    'The mapping from SEC id to the thing that closed it exists (' => [
        'reviewer' => 'NOT law, accounting or translation -- the authors of security stages 1-3, or whoever holds the restricted annex',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            `docs/gcc/audits/2026-11-25-p0-security-id-closure-map.md` exists and carries one row per explicit P0: its dossier
            citation, the subject reconstructed from the dossier's own prose, the file and line it names, the code and the test that
            closes it, and a state. Re-audited 2026-12-21 under this delegation, two ids moved to CLOSED-WITH-TEST on evidence the map
            did not know about.
            Fourteen of the 23 are NOT-RECOVERABLE, and the reason is not a gap in this work: where the dossier states no technical
            fact for an id, there is nothing to reconstruct from. What is asked for is one line per id -- either the technical fact
            behind it, or "withdrawn" with the reason. This is a request for a document, not a review of a change.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing ships disabled. Fourteen P0 ids stay NOT-RECOVERABLE and the map says so in those words, so no reader is told they
            are closed.
            TEXT,
    ],
    'The restricted annex is read by someone (The public triage (' => [
        'reviewer' => 'whoever holds the restricted annex -- and it has to exist before anyone can read it',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            Measured before being asked for: NO annex is at any path on any ref of the three repositories -- 142, 24 and 21 remote refs
            swept. The public triage carries the ids only and says each P0's detail is in an unpublished restricted annex; eight units
            of `coverage-gaps.md` each say their dossier's annex was not read or not opened.
            So this row cannot be closed by reading. Either the annex is produced, and then read; or the row is WITHDRAWN with the
            reason recorded, which is the owner's call and is in the owner register. There is no third answer, and writing one here
            would be inventing a document.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing ships disabled, and eight coverage-gap units say in their own words that their annex was never opened. That is the
            state of the record, not a gate.
            TEXT,
    ],
    'A feature is classified BEFORE it is designed (The order hel' => [
        'reviewer' => 'a reviewer of each pull request -- a machine can check that a class was declared, not that it is the right one',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            The gate is built and has teeth: the pull request template carries the six classes, the CI job reads them FROM the template
            rather than holding its own copy, `Decided here` is itself an answer and the template says so, and the body reaches the gate
            through `env: PR_BODY` and never through the shell text of a `run:` line -- a body interpolated there is a script injection
            into this repository's own CI. 15 tests / 284 assertions, five teeth, each on the gate or the workflow.
            **A CLAIM IN THIS ROW IS NOW STALE AND IS CORRECTED, 2026-12-22.** It says the job "has never run on a real event" and that
            its first real run waits on a pull request being opened. It has run, on a real event, four times: pull request 233's heads
            `06ee19eb` (run 50925060472), `e202f6ce` (50925410862), `15685b22` (50931656614) and `7e28b8f8` (50932025496) -- job "The
            pull request says which reuse class it works on", conclusion success on each.
            What is left for a reviewer is only what the row already says a machine cannot do: judge that the declared class is RIGHT,
            and that it truly came before the design -- a date in that field can be typed.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing is disabled. The gate blocks a pull request whose body declares no class; it cannot block one that declares the
            wrong class.
            TEXT,
    ],
    'All of it is audited for SIX markets, not one (None of M2-18' => [
        'reviewer' => 'a lawyer, per market, on where that market\'s data and backups may sit',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            The row's own text names the reason and it has not moved: six markets means six legal entities whose digital files and
            backups may not be allowed to sit in one place, and which jurisdiction permits what is a legal reading nobody has given.
            No code decides it and no dormant switch makes it safe to assume one answer.
            What is asked: per market, whether that market's law permits its customer and order data, and its backups, to be stored and
            restored where this platform stores them -- and if not, what it requires instead. The answer is an input to the storage and
            rollback design, not a check on it, which is why no proposal here can be more specific without inventing the law.
            TEXT,
        'disabled' => <<<'TEXT'
            Only Saudi Arabia is active, so nothing is stored for a second legal entity yet; activating a market is the owner's and is
            forbidden to this track. The storage and rollback design for six markets cannot be settled until this reading lands.
            TEXT,
    ],
    'Each finding names a file, a line and VERIFIED or INFERRED (' => [
        'reviewer' => 'the author of the Discovery reports -- another Claude account, whose reports this track does not overwrite',
        'packet' => 'NONE',
        'proposal' => <<<'TEXT'
            Measured, not sampled, by `docs/gcc/tools/check_citations.php`: in report 04, 296 table rows, of which 157 carry both a
            `<repo>:<path>:<line>` and a VERIFIED / INFERRED / UNKNOWN tag, 21 carry a tag only and 118 carry neither. Across all twelve
            reports and the twenty evidence annexes of Discovery-01: 7,274 rows, 2,480 with both. The rows with neither are not empty --
            they cite an evidence annex section instead of a file.
            Why this track must not close it: the 118 rows are another account's audit report, the collaboration rule is that another
            agent's reports are not overwritten, and tagging them would ASSERT verified-or-inferred for findings this pass never
            verified -- the opposite of what the criterion asks. What is needed is that author's own pass over their own rows, or their
            written agreement that this track may tag them, naming which it verified.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing is disabled. The checker is in the repository and its figure is in the row, so the shortfall is measured and
            published rather than hidden.
            TEXT,
    ],
];

/** The criteria the blocked list's own classifier puts in this class, asked of that tool rather than re-derived here. */
function criteriaOfTheClass(): array
{
    $json = shell_exec(sprintf('php %s --of-class=%s', escapeshellarg(BLOCKED_LIST_TOOL), escapeshellarg(THE_CLASS)));

    return json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A criterion's first 60 characters, which is the key PROPOSALS is written against and the same string the pinner stores in
 * `docs/gcc/criterion-references.json` -- so one can be grepped for and the other found. Read from the tracker at the line the blocked
 * list reports, with the `- [CODED] ` or `- [MISSING] ` marker stripped, exactly as `build_criterion_reference_register.php::criterionAt`
 * does it. A prefix two criteria of one axis share would key them both to one proposal; that tool measures those collisions already and
 * none is in this class today.
 */
function criterionPrefixAt(string $where): string
{
    [$file, $line] = explode(':', $where);
    $lines = file(REPOSITORY_ROOT . '/docs/gcc/tracker/' . $file);
    preg_match('/^\s*- \[(CODED|MISSING)\]\s*(.*)$/', $lines[(int) $line - 1] ?? '', $found);

    return substr(trim($found[2] ?? ''), 0, 60);
}

/** The `<axis letter>:<line>` a tracker location shortens to, spelled as the blocked list spells it. */
function shortIdOf(string $where): string
{
    [$file, $line] = explode(':', $where);

    preg_match('/^axis-([a-m])-/', $file, $matches);

    return ($matches[1] ?? '?') . ':' . $line;
}

/** A heredoc's text as one paragraph per blank line, so the register reads as prose and not as a code block. */
function paragraphs(string $text): string
{
    $out = [];

    foreach (preg_split('/\n\s*\n/', trim($text)) as $paragraph) {
        $out[] = preg_replace('/\s*\n\s*/', ' ', trim($paragraph));
    }

    return implode("\n\n", $out);
}

$criteria = criteriaOfTheClass();
$byPrefix = [];

foreach ($criteria as $where => $headline) {
    $byPrefix[criterionPrefixAt($where)] = ['where' => $where, 'headline' => $headline, 'id' => shortIdOf($where)];
}

$unwritten = array_diff(array_keys($byPrefix), array_keys(PROPOSALS));
$orphaned = array_diff(array_keys(PROPOSALS), array_keys($byPrefix));

if ($unwritten !== [] || $orphaned !== []) {
    foreach ($unwritten as $id) {
        fwrite(STDERR, "no proposal for {$byPrefix[$id]['id']}, whose criterion begins \"{$id}\"\n");
    }

    foreach ($orphaned as $id) {
        fwrite(STDERR, "a proposal for a criterion beginning \"{$id}\", which this class no longer holds\n");
    }

    exit(1);
}

$register = <<<HEADER
    # What waits on a human reviewer

    Generated by `php docs/gcc/tools/build_human_review_register.php`. Do not edit this file by hand: a guard test fails when it
    is not what that tool produces.

    Which rows this holds is asked of `build_blocked_list.php --of-class=…` on every run, so this register and
    [WHAT-WAITS-ON-SOMEONE-ELSE.md](./WHAT-WAITS-ON-SOMEONE-ELSE.md) cannot come to hold different rows. The proposals are
    authored, because a criterion says what is missing and not what to ask a reviewer for. The tool refuses to write anything
    when a row in the class has no proposal, or a proposal names a row the class no longer holds.

    **This document is not a review and contains no reviewer's answer.** Nothing in it approves any wording, any legal position
    or any set of books. Every entry is marked «AWAITING_MARK» for that reason.

    Written under point 5 of the owner's delegation of list C (2026-12-20), which says in its own words that this track is not
    the reviewer: write the proposal in full, mark it awaiting human review, and say what stays disabled until it arrives.

    ## What the class name is, and where it is loose

    The blocked list calls this class "a human reviewer (legal, accounting, translation)". Measured against the fourteen rows,
    that parenthetical is right for ten and loose for four, which is recorded here rather than quietly ignored:

    - `h:483` needs whoever holds the channel accounts to read a vendor's published marketplace list.
    - `m:451` needs the authors of the original security stages, or the holder of the restricted annex.
    - `m:453` needs that annex to exist before anyone can read it.
    - `m:1090` needs another Claude account's agreement about their own audit report.

    None of the four is a lawyer, an accountant or a translator. All four are a person who must read something this track
    cannot read for them, which is the class the list is really drawing, so the rows stay where they are.

    ## One correction found while writing this

    `m:949` said its classification gate "has never run on a real event". It has: four heads of pull request 233, job "The pull
    request says which reuse class it works on", success on each. The entry below carries the run ids. The row's own tracker
    text is corrected in the same change as this file.

    HEADER;

$register = str_replace('AWAITING_MARK', AWAITING, preg_replace('/^    /m', '', $register)) . "\n";

$register .= "\n| criterion | what it asks | who must read it | packet | state |\n|---|---|---|---|---|\n";

foreach ($byPrefix as $prefix => $row) {
    $register .= sprintf(
        "| [`%s`](#%s) | %s | %s | %s | %s |\n",
        $row['id'],
        str_replace(':', '', $row['id']),
        str_replace('|', '\\|', $row['headline']),
        str_replace('|', '\\|', PROPOSALS[$prefix]['reviewer']),
        PROPOSALS[$prefix]['packet'] ?? 'NONE',
        AWAITING,
    );
}

$register .= sprintf("\n**%d criteria. Every one is «%s»: not one has been read.**\n", count($byPrefix), AWAITING);

foreach ($byPrefix as $prefix => $row) {
    $proposal = PROPOSALS[$prefix];

    $register .= sprintf(
        "\n<a id=\"%s\"></a>\n## `%s` — %s\n\n- **Criterion:** `docs/gcc/tracker/%s`\n- **Who must read it:** %s\n"
        . "- **Reviewer packet:** %s\n- **State:** «%s»\n\n### The proposal\n\n%s\n\n### What stays disabled until the review arrives\n\n%s\n",
        str_replace(':', '', $row['id']),
        $row['id'],
        $row['headline'],
        $row['where'],
        $proposal['reviewer'],
        $proposal['packet'] ?? 'none — no packet in `docs/gcc/reviews/` carries this subject',
        AWAITING,
        paragraphs($proposal['proposal']),
        paragraphs($proposal['disabled']),
    );
}

if (in_array('--check', $argv, true)) {
    $committed = is_file(REGISTER_PATH) ? file_get_contents(REGISTER_PATH) : '';

    exit($committed === $register ? 0 : 1);
}

file_put_contents(REGISTER_PATH, $register);

printf("wrote %s (%d lines, %d criteria)\n", 'docs/gcc/WHAT-WAITS-ON-A-HUMAN-REVIEWER.md', substr_count($register, "\n"), count($byPrefix));
