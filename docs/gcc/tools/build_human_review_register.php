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
 * tool's doing. `m:949`, `m:1015` and `m:1090` (which have all since left this class) are in `build_blocked_list.php`'s own `READ_RATHER_THAN_MATCHED`, which is keyed BY LINE, so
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
    // The ledger row that carries its storefront, company and currency left this class on 2026-12-23: it is built and tested, and waits for a CI run.
    // The accountant's two questions about it are in packet R6.
    'The markets each channel serves are data verified against ve' => [
        'reviewer' => 'NOT law, accounting or translation -- a person with a browser, reading each vendor\'s own public page',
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
            Two sheets hold every Arabic text this programme added, once each, beside the English it stands for:
            [the platform's](./reviews/R5-arabic-texts-of-the-platform.md) and [the two apps'](./reviews/R5-arabic-texts-of-the-apps.md).
            Read each line and write `yes`, or `no` and the better words. What speaks of money, tax, law, consent or deletion comes
            first in both, so a reader with one hour reads what matters most. `TheArabicReadingSheetHoldsEveryTextTest` refuses the
            first sheet when a text is missing; the second is written again from both apps before it is handed over.
            TEXT,
        'disabled' => <<<'TEXT'
            NOTHING is disabled by this, which is the row's point: every Arabic line this programme added is LIVE in the sa and ae
            locales today, unread. The guard keeps the list complete; it cannot make anyone read it.
            TEXT,
    ],
    'Each non-default country has a recorded independent legal re' => [
        'reviewer' => 'a lawyer or a firm OF THAT COUNTRY, one per non-default market',
        'packet' => 'R6 opens with the audit of the legal pages and what was built since; the record of the reading is described in docs/gcc/I2-07-LEGAL-REVIEW.md',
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
            The answer is written on [the reading sheet](./audits/2026-11-26-arabic-native-read-sheet.md): section 1 holds the texts with a
            column for the reader, section 5 the screens they stand on.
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
            Both were reworded on 2026-12-23, because they spoke to a developer; section 2 of
            [the reading sheet](./audits/2026-11-26-arabic-native-read-sheet.md) holds today's words and a column for the reader.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing: both sentences are live in sa and ae.
            TEXT,
    ],
    'The restricted annex is read by someone (The public triage (' => [
        'reviewer' => 'a security reviewer the owner names, and gives the annexes to privately',
        'packet' => '`docs/gcc/reviews/restricted-annexes-reading-sheet.md`',
        'proposal' => <<<'TEXT'
            Measured before being asked for: NO annex is at any path on any ref of the three repositories -- 142, 24 and 21 remote refs
            swept. The public triage carries the ids only and says each P0's detail is in an unpublished restricted annex; eight units
            of `coverage-gaps.md` each say their dossier's annex was not read or not opened.
            The audit's author wrote them and gave them to nobody the repositories record, so the owner hands them to the person he names,
            privately. That person's sheet is ready: `docs/gcc/reviews/restricted-annexes-reading-sheet.md` lists the 222 ids, the 27 that
            carry P0 first, each with an empty cell for "closed by", "still open" and "claim withdrawn", and holds no detail of any. The
            reading is recorded in `docs/gcc/REVIEW_GATES.md` with the reader, the day and the ids read. The row stays until then.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing ships disabled, and eight coverage-gap units say in their own words that their annex was never opened. That is the
            state of the record, not a gate.
            TEXT,
    ],
    'An outcome is recorded where merges are decided (every Reque' => [
        'reviewer' => 'one person per review of `REVIEW_GATES.md`: finance, security, a native Arabic reader, and a lawyer with an accountant',
        'packet' => 'R1 to R6, each with its own packet under `docs/gcc/reviews/`',
        'proposal' => <<<'TEXT'
            The place exists and is held: every step of `main`, and every pull request inside one, has a row in `docs/gcc/REVIEW_GATES.md`,
            and a CI job names the reviews that a change touches. On 2026-12-24 the owner had the merges and his approvals recorded, and the
            reviews carried out within the way the work is done now (decisions 9 and 10). That is done: what each merge rests on is in
            `docs/gcc/WHAT-EACH-MERGE-RESTS-ON.md`.
            An outcome is another thing: a named person writes that they read a packet, at which commit, and what they found. The code is
            merged, so the packets are read against `main`. Finance first, because the wallets, the refunds and the settlements rest on it.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing is held back by this in the code. It is a condition of the launch: no country other than Saudi Arabia is opened, and
            nothing is said to have been reviewed, until a person's name and day stand in those cells.
            TEXT,
    ],
    'Each P0 of the security triage is closed by a named pull req' => [
        'reviewer' => 'the authors of the restricted annexes, or a security reviewer the owner gives them to privately',
        'packet' => '`docs/gcc/reviews/restricted-annexes-reading-sheet.md`',
        'proposal' => <<<'TEXT'
            Of the 27 P0 ids, 11 are closed with a test and none is open. The other 16 cannot be recovered: no document of the three
            repositories says what they are, so nobody here can close them, defer them on their merits or accept them (DR-8 of
            `docs/gcc/DEFERRED_RISKS.md`).
            Read with the row about the restricted annex, because one reading answers both: whoever holds the annexes writes beside each of
            the 16 which change closed it, or that it is still open, or that the claim is withdrawn. What is still open is then code, and is
            mended.
            TEXT,
        'disabled' => <<<'TEXT'
            Nothing ships disabled. The sixteen stay an open risk that nobody has judged, and no document may say the system is secure while
            they do.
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

    The blocked list calls this class "a human reviewer (legal, accounting, translation)". Measured against the fourteen rows it held then,
    that parenthetical is right for ten and loose for four, which was recorded here rather than quietly ignored:

    - `h:483` needs a person with a browser to read three vendors' public pages; no seller account is needed.
    - `m:451` needs the authors of the original security stages, or the holder of the restricted annex.
    - `m:453` needs the owner to give the annexes to a named security reviewer.
    - `m:1090` needed another Claude account's agreement about their own audit report. It has left the class: what the report leaves out stands beside it.

    None of the four is a lawyer, an accountant or a translator. All four are a person who must read something this track
    cannot read for them, which is the class the list is really drawing, so the rows stay where they are.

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
