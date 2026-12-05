<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every review gate has a pack to read and a row to write the outcome in, with the head that was read (M1-13).
 *
 * The register is the only record of what a reviewer read, because nothing stops a merge mechanically yet: `main` is unprotected
 * (DEFERRED_RISKS DR-4) and the ruleset in BRANCH_PROTECTION.md is a document a person applies. So the register's SHAPE is the gate --
 * an empty "Outcome" is the open state, and a register that lost its Outcome column, or a pack whose outcome table went missing, would
 * leave a reviewer with nowhere to record a decision and nobody able to tell a read gate from an unread one.
 *
 * What this asserts, and why each part:
 *
 *  - the six reviews the requirement names are the six rows, and each links a pack that is in the tree. A row whose pack is missing is a
 *    reading guide that cannot be opened;
 *  - the register's columns include **Requested** and **Outcome**, which are the two cells that say whether a gate is open;
 *  - every pack carries what the requirement asks a pack to carry: its pull requests with their HEADS, the CI of the head that was read,
 *    what the reviewer decides, the order to read in, the questions, and an outcome table whose columns include the head that was read;
 *  - and every outcome row is still EMPTY, with the register saying so. That last one is the point of the file: a filled outcome is a
 *    person's decision and the moment one appears, this guard has to be changed deliberately by whoever records it -- which is exactly
 *    the review trail the requirement asks for. A session or CI filling one in would be caught here.
 */
class ReviewGatesHaveSomewhereToWriteTheOutcomeTest extends TestCase
{
    private const REGISTER = 'docs/gcc/REVIEW_GATES.md';

    /** The reviews of the requirement, and the pack each row has to link. */
    private const REVIEWS = [
        'R1' => 'reviews/R1-finance-seller-money-access.md',
        'R2' => 'reviews/R2-security-gcc20-server.md',
        'R3' => 'reviews/R3-security-gcc20-seller-app.md',
        'R4' => 'reviews/R4-security-hotfix.md',
        'R5' => 'reviews/R5-native-arabic-reader.md',
        'R6' => 'reviews/R6-legal-finance-gcc-money.md',
    ];

    /**
     * What a pack has to hold, in the requirement's own words, as a pattern each one must match.
     *
     * Patterns and not fixed headings, because the six packs are deliberately not uniform and should not be made so: R5 is read by a
     * native Arabic READER rather than a reviewer of pull requests, and lists its thirteen pull requests and their heads in prose because
     * the lines to read are in a generated document; R6 is read by a lawyer of each country and carries open decisions instead of
     * questions. What every pack must have is the same four things: who decides what, what to read, the heads it is about, and a table to
     * write the answer in.
     *
     * @var array<string, string>
     */
    private const PACK_MUST_HAVE = [
        'a section saying what the reviewer or reader decides' => '/^## What the (reviewer|reviewers|reader)s? decides?/m',
        'a section saying what to read' => '/^## (Read in this order|What to read|Pull requests|Evidence)/m',
        'the head of at least one pull request, because a review of one head says nothing about the next' => '/`[0-9a-f]{7,40}`/',
        'an outcome table filled in by the person, not by a session' => '/^## Outcome \(written by the (reviewer|reader)/m',
        'a column in that table for the head that was read' => '/\|\s*(Reviewer|Reader)[^|]*\|\s*Date\s*\|\s*Heads? read\s*\|/',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function contentsOf(string $path): string
    {
        $file = $this->repositoryRoot() . '/docs/gcc/' . $path;
        $this->assertFileExists($file, $path . ' is not in the tree');

        return (string) file_get_contents($file);
    }

    public function test_the_register_holds_the_six_reviews_and_each_links_a_pack_that_exists(): void
    {
        $register = $this->contentsOf(path: 'REVIEW_GATES.md');
        $missing = [];

        foreach (self::REVIEWS as $review => $pack) {
            if (!str_contains($register, '[' . $review . '](' . $pack . ')')) {
                $missing[] = $review . ' is not in the register, or no longer links ' . $pack;

                continue;
            }

            if (!is_file($this->repositoryRoot() . '/docs/gcc/' . $pack)) {
                $missing[] = $review . ' links ' . $pack . ', which is not in the tree';
            }
        }

        $this->assertSame([], $missing, "A review gate a reader cannot open is not a gate:\n  " . implode("\n  ", $missing));
    }

    public function test_the_register_has_a_column_for_whether_a_review_was_requested_and_one_for_its_outcome(): void
    {
        $register = $this->contentsOf(path: 'REVIEW_GATES.md');

        $this->assertMatchesRegularExpression(
            '/\|\s*#\s*\|\s*Review\s*\|.*\|\s*Requested\s*\|\s*Outcome\s*\|/',
            $register,
            'the register\'s header no longer has both the Requested and the Outcome column, which are the two cells that say whether a gate is open',
        );

        $this->assertStringContainsString(
            'An empty "Outcome" is not a pass',
            $register,
            'the sentence that stops an empty outcome being read as an approval has gone',
        );
    }

    public function test_every_pack_says_what_to_read_what_to_decide_and_where_to_write_the_outcome(): void
    {
        $missing = [];

        foreach (self::REVIEWS as $review => $pack) {
            $text = $this->contentsOf(path: $pack);

            foreach (self::PACK_MUST_HAVE as $what => $pattern) {
                if (preg_match($pattern, $text) !== 1) {
                    $missing[] = $review . ' is missing ' . $what;
                }
            }
        }

        $this->assertSame([], $missing, "A pack that does not say what to read or where to write the answer is not a pack:\n  " . implode("\n  ", $missing));
    }

    /** Every gate is still open, and the register still says none was requested: a filled cell is a person's decision, never a session's. */
    /**
     * The GCC-20 document says in its own words that the work is NOT release ready, and says what has to happen first (M1-11).
     *
     * The criterion was recorded against "PR 71 body", and a pull request body is not something a test can hold -- the body is on GitHub,
     * it is editable, and every pull request of this repository is closed now, so a reader following that citation finds a merged pull
     * request and no statement in the tree. The statement that matters is the one in the DOCUMENT, which ships with the code: it is
     * asserted here, so it cannot quietly go away while the feature stays off.
     *
     * Read on 2026-12-01 for the record: pull request 71's body still opens "**Not release ready.** The charter (section 5) requires a
     * security review of GCC-20 privileged authentication before merge or release."
     */
    public function test_the_gcc20_document_says_it_is_not_release_ready_and_names_the_review_that_has_to_come_first(): void
    {
        $document = $this->contentsOf('GCC-20-PLATFORM-ADMIN-API.md');

        $this->assertMatchesRegularExpression(
            '/[Nn]ot release ready/',
            $document,
            'the GCC-20 document no longer says it is not release ready, while its security review is still unrequested in REVIEW_GATES.md',
        );
        $this->assertMatchesRegularExpression(
            '/review gate|security review/i',
            $document,
            'it no longer names the review that has to come before a release, so "not release ready" does not say what would change it',
        );
        $this->assertMatchesRegularExpression(
            '/switched off by default|off by default|dormant/i',
            $document,
            'it no longer says the feature ships off, which is the only reason an unreviewed privileged interface is safe to carry',
        );

        foreach (['R2-security-gcc20-server.md', 'R3-security-gcc20-seller-app.md'] as $pack) {
            $this->assertStringContainsString(
                'Not requested',
                $this->contentsOf('reviews/' . $pack),
                $pack . ' no longer says the review is unrequested -- if it has been requested or done, the outcome belongs in its own table',
            );
        }
    }

    public function test_no_outcome_has_been_written_by_anything_that_is_not_a_person(): void
    {
        $register = $this->contentsOf(path: 'REVIEW_GATES.md');

        $this->assertStringContainsString(
            '**No review in this register has been requested or done.**',
            $register,
            'the register no longer states that no review has been requested. If a review really happened, this guard is the right place '
            . 'to record it: name the reviewer and the head, and change this case deliberately',
        );

        $this->assertStringContainsString(
            'The reviewer is a person; Claude sessions and CI do not fill an outcome',
            $register,
            'the rule that only a person writes an outcome has gone',
        );

        foreach (self::REVIEWS as $review => $pack) {
            $this->assertStringContainsString(
                "| | | | | |",
                $this->contentsOf(path: $pack),
                $review . '\'s outcome row is no longer empty. That is either a real review -- then record the reviewer and the head here '
                . 'and in the register -- or something filled a reviewer\'s cell in, which is what this case exists to catch',
            );
        }
    }
}
