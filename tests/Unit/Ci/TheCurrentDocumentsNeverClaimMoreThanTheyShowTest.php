<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The documents the owner actually reads still cite what they claim and still refuse to claim more (M3-13, M3-14, M3-16).
 *
 * `OWNER_PR_GUIDE.md`, `SECURITY_RELEASE_PLAN.md` and the release-readiness handoff are the three documents a decision would be taken
 * from. The failure they exist against is a single sentence: an open draft described as though it were live. Everything else in this
 * programme is downstream of that distinction, and nothing was checking it.
 *
 * Four properties, each the thing a reader cannot verify for themselves:
 *
 *   - the guide opens by saying the pull requests are DRAFTS and that nothing is merged or deployed, and nowhere says otherwise. The
 *     phrase is pinned, not counted: a guide that lost it reads as a description of production;
 *   - the release plan keeps a section that separates what IS verified from what is NOT, says that nothing was applied to a real tree,
 *     and cites the tree hashes its runs were made on. A plan that lists only what passed is a plan that reads as readiness;
 *   - CI is never offered as proof of a live integration: the plan has to say the provider calls in the tests are faked, which is the
 *     sentence that stops a green matrix being read as a working gateway;
 *   - the handoff keeps the section where another account's reading CORRECTED this one, which is the only evidence in the programme
 *     that a published batch was checked by somebody who did not write it.
 *
 * The two app-compatibility audits are read beside them: each must name the pull requests it analysed and cite commits, because "the
 * apps were checked" without a list is a sentence, not an analysis.
 *
 * What this does NOT check: whether a claim is TRUE. It checks that a claim carries its citation and that the refusals are still
 * written. A document cannot be made honest by a test; it can be stopped from quietly becoming dishonest.
 *
 * Teeth, each confirmed red before this was committed: "nothing is merged or deployed" struck from the guide's opening; the
 * not-verified half removed from section 7 of the release plan; the faked-provider sentence removed; the independent-verification
 * section renamed in the handoff; the pull-request numbers stripped from the seller app's compatibility audit.
 */
class TheCurrentDocumentsNeverClaimMoreThanTheyShowTest extends TestCase
{
    private const GUIDE = 'docs/gcc/OWNER_PR_GUIDE.md';

    private const RELEASE_PLAN = 'docs/gcc/SECURITY_RELEASE_PLAN.md';

    private const HANDOFF = 'docs/gcc/handoffs/2026-11-17-2320-release-readiness-claude-exciting-shannon.md';

    /** The two audits that asked what the open security pull requests do to the published apps. */
    private const COMPATIBILITY_AUDITS = [
        'docs/gcc/audits/2026-11-17-customer-app-compat-security-prs.md' => 20,
        'docs/gcc/audits/2026-11-17-seller-app-compat-security-prs.md' => 5,
    ];

    public function test_the_guide_says_the_pull_requests_are_drafts_and_nothing_is_merged_or_deployed(): void
    {
        $guide = $this->read(self::GUIDE);

        $this->assertMatchesRegularExpression(
            '/^# [^\n]*draft pull requests/mu',
            $guide,
            'The title of ' . self::GUIDE . ' is the first thing read and is where the word "draft" has to be. A guide to "the pull '
            . 'requests" reads as a guide to what is running.',
        );

        $this->assertStringContainsString(
            'nothing is merged or deployed',
            $guide,
            'The opening of the guide carries this phrase. It is pinned rather than counted because a guide that kept its length and '
            . 'lost this sentence would pass any measure of size.',
        );

        $this->assertMatchesRegularExpression(
            '/commits ahead|698aa1e/u',
            $guide,
            'The guide has to say what the server actually runs, or how far `main` is from it. Without that the reader has no way to '
            . 'tell the tree the guide describes from the one the shop is serving.',
        );
    }

    public function test_the_release_plan_separates_what_is_verified_from_what_is_not(): void
    {
        $section = $this->sectionNamed(self::RELEASE_PLAN, 7);
        $this->assertNotNull($section, 'Section 7 of ' . self::RELEASE_PLAN . ' is the verified-and-not section.');

        $this->assertMatchesRegularExpression(
            '/^## 7\. What is verified and what is not/mu',
            $this->read(self::RELEASE_PLAN),
            'The heading itself has to carry both halves. A section called "What is verified" is a section that will only ever grow '
            . 'the half that passed.',
        );

        $this->assertMatchesRegularExpression(
            '/Nothing was applied to a real tree/u',
            $section,
            'Every run in this section was made on a scratch copy, and this is the sentence that says so. Without it the table of '
            . 'results reads as a record of deployments.',
        );

        $this->assertGreaterThanOrEqual(
            6,
            preg_match_all('/\b[0-9a-f]{7,40}\b/', $section),
            'The runs are cited by the tree or head they were made on. A result with no tree behind it cannot be repeated or doubted.',
        );

        $this->assertMatchesRegularExpression(
            '/not verified|cannot be verified|unverified|UNKNOWN|could not/iu',
            $section,
            'The half that says what is NOT verified is the half this criterion is about, and the half a reader cannot supply.',
        );
    }

    public function test_the_plan_says_the_provider_calls_in_the_tests_are_faked(): void
    {
        $plan = $this->read(self::RELEASE_PLAN);

        $this->assertMatchesRegularExpression(
            '/fake|mock|stub/iu',
            (string) $this->sectionNamed(self::RELEASE_PLAN, 7),
            'Section 7 has to say the provider calls in the tests are faked. That one sentence is what stops a green CI matrix being '
            . 'read as a working payment gateway or a working courier, which is the error this criterion exists against.',
        );

        $this->assertDoesNotMatchRegularExpression(
            '/CI (is|proves|means)[^.]{0,40}(live|production|deployed)/iu',
            $plan,
            'Nowhere may the plan offer CI as proof of a live integration.',
        );
    }

    public function test_the_handoff_keeps_the_reading_that_another_account_made_of_it(): void
    {
        $handoff = $this->read(self::HANDOFF);

        $this->assertMatchesRegularExpression(
            '/^## Independent verification of this batch/mu',
            $handoff,
            'This section is the only evidence in the programme that a published batch was checked by somebody who did not write it. '
            . 'A batch nobody else read is a batch verified by its author.',
        );

        $this->assertMatchesRegularExpression(
            '/^## Further findings of the independent check/mu',
            $handoff,
            'The independent check found things, and the section that records them is what makes it a check rather than a signature.',
        );

        $this->assertMatchesRegularExpression(
            '/^## CI, as read on/mu',
            $handoff,
            'CI is recorded as READ on a date, not as a state. A table titled "CI" without the date it was read is a claim about now.',
        );
    }

    public function test_each_app_compatibility_audit_names_the_pull_requests_it_analysed(): void
    {
        $thin = [];

        foreach (self::COMPATIBILITY_AUDITS as $path => $leastPullRequests) {
            $file = dirname(__DIR__, 3) . '/' . $path;

            if (!is_file($file)) {
                $thin[] = "{$path}: not in the tree";
                continue;
            }

            $audit = (string) file_get_contents($file);
            $pullRequests = count(array_unique($this->matchesIn('/#\d+/', $audit)));

            if ($pullRequests < $leastPullRequests) {
                $thin[] = "{$path}: names {$pullRequests} pull requests, fewer than the {$leastPullRequests} it analysed";
            }
            if (preg_match_all('/\b[0-9a-f]{7,40}\b/', $audit) < 5) {
                $thin[] = "{$path}: cites fewer than five commits";
            }
        }

        $this->assertSame(
            [],
            $thin,
            "\"The apps were checked\" without a list of what was checked is a sentence, not an analysis:\n  "
            . implode("\n  ", $thin),
        );
    }

    /** @return list<string> */
    private function matchesIn(string $pattern, string $subject): array
    {
        preg_match_all($pattern, $subject, $found);

        return $found[0];
    }

    private function sectionNamed(string $document, int $number): ?string
    {
        $pattern = '/^##[ \t]*' . $number . '\.[ \t][^\n]*\n(.*?)(?=^##[ \t]|\z)/msu';

        return preg_match($pattern, $this->read($document), $match) === 1 ? $match[1] : null;
    }

    private function read(string $document): string
    {
        $path = dirname(__DIR__, 3) . '/' . $document;
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
