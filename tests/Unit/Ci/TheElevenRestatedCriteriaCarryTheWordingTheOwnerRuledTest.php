<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The eleven criteria the owner restated on 2026-12-19 still carry the wording he ruled, still quote the wording they replaced, and
 * still say which ruling moved them.
 *
 * **Why a guard, and why this one.** Editing a criterion's text until it becomes true is the one move that would make the completion
 * percentage meaningless, and this programme has refused it everywhere -- `i:660`'s own card says so in those words. On 2026-12-19 the
 * owner ruled that eleven criteria, each describing a behaviour chosen deliberately whose wording was never updated, be restated to the
 * wording its own row of `OWNER_DECISION_REGISTER.md` recommended («ابدأ بالخمسة», decision 37; recorded in `DECISIONS.md`). Carrying
 * that out moved eleven marks to MET and the proven share from 90.2% to 90.8%, so the one thing a later reader needs is the ability to
 * check the move rather than take it: what each criterion said before, what it says now, and whose decision it was.
 *
 * So this test is deliberately NOT a test of the platform. It asserts three things about the TRACKER and nothing about the code:
 *
 * 1. each of the eleven lines reads exactly `- [MET] <the ruled wording>` -- the mark and the text together, because either alone can
 *    be moved without the other and both were moved by this ruling;
 * 2. each line quotes, verbatim, the wording it replaced, so the change is visible on the row and not only in a commit message; and
 * 3. each line names the ruling -- its date and that it is decision 37 -- so a reader who disagrees knows exactly whose it was.
 *
 * It also holds the register's section to ANSWERED and to naming all eleven, so the question cannot read as open while the marks read
 * as moved, and holds `DECISIONS.md` to recording decision 37 with the limit the approval came with: **a restated criterion is not
 * thereby MET**.
 *
 * What this does NOT check, and a reader should not read it as checking: whether the evidence behind any of the eleven is sound. Each
 * row names its own test and that test is its own guard; this one only makes the WORDING immovable without another ruling. Nor does it
 * stop a twelfth criterion being restated -- nothing can, short of a human reading a diff -- but it does mean the eleven cannot be
 * quietly re-worded a second time, and that a session which edits one of them has to edit this file too and say why.
 *
 * Teeth, each confirmed red before this was committed: one criterion's restated wording changed by a single word; a mark put back to
 * CODED with the restated text left in place; the quoted old wording struck from a row; the register's heading left at its unanswered
 * form.
 */
class TheElevenRestatedCriteriaCarryTheWordingTheOwnerRuledTest extends TestCase
{
    private const REGISTER = 'docs/gcc/OWNER_DECISION_REGISTER.md';

    private const DECISIONS = 'docs/gcc/DECISIONS.md';

    /**
     * The eleven, as `axis:line => [the wording the owner ruled, the wording it replaced]`.
     *
     * The line numbers are the references every document of this programme cites these criteria by, and the texts are the owner's
     * ruling and what it displaced. Both strings are spelt out here rather than read from the tracker, because a test that read the
     * tracker for its expectation would pass whatever the tracker said, which is the failure this guard exists to prevent.
     */
    private const RESTATED = [
        'f:47' => [
            "A publish in AE does not clear SA's cached theme, and does not wake another market's apps or is documented as global",
            "A publish in AE does not clear SA's cached theme and does not wake SA's apps",
        ],
        'd:424' => [
            "A return whose success is not 'true' marks nothing paid and runs the failure hook, and a return that cannot prove it is the gateway's marks nothing paid and decides nothing",
            "A return with a wrong HMAC, or success not 'true', marks nothing paid and runs the failure hook",
        ],
        'm:1412' => [
            'A per-head CI table is published on GitHub and every open head has a run',
            'A per-head CI table is published on GitHub and every head has a run',
        ],
        'i:589' => [
            'Configuration and the handoff record state that readiness is an engineering default, not legal advice',
            'Configuration and PR bodies state that readiness is an engineering default, not legal advice',
        ],
        'm:541' => [
            'Promotions, storefront content, vendors, reviews, marketplace, integrations, costs, vendor panel and seller-API staff follow the scope; a restricted employee reaches exactly the legal entities of their own markets',
            'Promotions, storefront content, vendors, reviews, marketplace, integrations, costs, vendor panel and seller-API staff follow the scope; legal-entity scopes exist',
        ],
        'i:137' => [
            "An order with no storefront record is notified as the default Saudi storefront, in the platform's own money",
            'An order with no storefront record is notified as the default Saudi storefront, exactly as today',
        ],
        'i:683' => [
            'Every change made through the panel is permission-gated and audited (who, when, from, to, reason)',
            'Every change is permission-gated and audited (who, when, from, to, reason)',
        ],
        'm:963' => [
            'The overlay path is the supported path by which a change reaches the server, and a change made by hand on the server stops the next deployment',
            'A change reaches the server by the overlay path, not by hand',
        ],
        'm:24' => [
            'The ledger gives the CI of each head per job as a dated reading, true of the time it names',
            'The ledger gives the CI of each head per job and the time it was read',
        ],
        'i:660' => [
            'The cart and checkout screens show the notice and disable Proceed, and no request that starts a sale leaves the app',
            'The cart and checkout screens show the notice and disable Proceed, and no order, payment or wallet top-up request leaves the app',
        ],
        'm:946' => [
            'Every subsystem component of the reuse matrix carries a class',
            'Every existing feature carries a class',
        ],
    ];

    public function test_each_of_the_eleven_reads_as_met_with_exactly_the_wording_the_owner_ruled(): void
    {
        foreach (self::RESTATED as $reference => [$ruled, $replaced]) {
            $line = $this->criterionLine($reference);

            $this->assertStringStartsWith(
                '  - [MET] ' . $ruled,
                $line,
                "{$reference} no longer reads as MET with the wording the owner ruled on 2026-12-19. Expected the line to begin\n"
                . "  - [MET] {$ruled}\nand it begins\n" . substr($line, 0, 40 + strlen($ruled)) . "\n"
                . 'Both the mark and the text were moved by that one ruling, so either changing alone is a change nobody ruled.'
            );
        }
    }

    public function test_each_of_the_eleven_still_quotes_the_wording_it_replaced(): void
    {
        foreach (self::RESTATED as $reference => [$ruled, $replaced]) {
            $this->assertStringContainsString(
                $replaced,
                $this->criterionLine($reference),
                "{$reference} no longer quotes the wording the ruling replaced. It read, word for word:\n\"{$replaced}\"\n"
                . 'A restatement a reader cannot see is a restatement a reader cannot undo, which is why the old words stay on the row.'
            );
        }
    }

    public function test_each_of_the_eleven_names_the_ruling_that_moved_it(): void
    {
        foreach (array_keys(self::RESTATED) as $reference) {
            $line = $this->criterionLine($reference);

            foreach (['RESTATED ON THE OWNER', '2026-12-19', 'decision 37'] as $needle) {
                $this->assertStringContainsString(
                    $needle,
                    $line,
                    "{$reference} no longer names the ruling that moved it (missing \"{$needle}\"). A mark that moved on a decision "
                    . 'has to say which decision, or the next reader cannot tell a ruling from a session helping itself.'
                );
            }
        }
    }

    public function test_the_register_records_the_question_as_answered_and_still_names_all_eleven(): void
    {
        $register = $this->read(self::REGISTER);

        $this->assertStringContainsString(
            '### ANSWERED 2026-12-19 — the eleven criterion restatements',
            $register,
            'The register no longer records the restatements question as answered. While the eleven read MET, a register that still '
            . 'asks the question says the marks moved on nothing.'
        );

        foreach (array_keys(self::RESTATED) as $reference) {
            $this->assertStringContainsString(
                '`' . $reference . '`',
                $register,
                "The register's answered section no longer names {$reference}, which is one of the eleven it answered."
            );
        }
    }

    public function test_decisions_records_decision_37_and_that_a_restatement_is_not_a_proof(): void
    {
        $decisions = $this->read(self::DECISIONS);

        $this->assertStringContainsString(
            'Restate the eleven criteria',
            $decisions,
            'DECISIONS.md no longer records decision 37, which is the authority for all eleven of these marks.'
        );

        $this->assertStringContainsString(
            'A restated criterion is **not** thereby MET',
            $decisions,
            'DECISIONS.md no longer records the limit the approval came with. The ruling settled the WORDING; it proved nothing, and '
            . 'a mark was allowed to move only where the evidence already covered the new words.'
        );
    }

    /** The one line of the tracker a reference names, with its mark and text, read from the axis file the letter picks out. */
    private function criterionLine(string $reference): string
    {
        [$letter, $number] = explode(':', $reference);

        $files = glob($this->root() . "/docs/gcc/tracker/axis-{$letter}-*.md");
        $this->assertCount(1, (array) $files, "axis {$letter} does not name exactly one tracker file");

        $lines = explode("\n", (string) file_get_contents((string) $files[0]));
        $line = $lines[(int) $number - 1] ?? null;

        $this->assertNotNull($line, "{$reference} names a line the axis file does not have -- the criterion has MOVED, and every "
            . 'document of this programme that cites it by line is now citing something else.');

        return (string) $line;
    }

    private function read(string $relative): string
    {
        $path = $this->root() . '/' . $relative;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
