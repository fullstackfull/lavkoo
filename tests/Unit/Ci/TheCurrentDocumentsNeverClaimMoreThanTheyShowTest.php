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
 * Two more readings of the same documents live here, because they are about the same refusal:
 *
 *   - the overlay job's failure is recorded SEPARATELY and never bypassed. Section 6 of the guide has to say what that job is (it
 *     builds an artifact and deploys nothing) and what its red means (the server runs `698aa1e`, `main` is far ahead), and the
 *     handoff has to say `Not bypassed` in as many words. A red gate explained away in prose is a gate that is gone;
 *   - a job that was pending, queued or CANCELLED is never reported as green. The handoff's CI section is checked for recording
 *     non-green states by name -- a cancelled job, a red head, a flake -- rather than summarising a set as green, which is the
 *     reporting error this criterion exists against. `CiNoJobIsCancelledByItsOwnCeilingTest` is the living half of it and has to be
 *     in the tree.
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

    /** The handoff whose own subject is the engineering default, cited by the readiness criterion beside the configuration. */
    private const READINESS_HANDOFF = 'docs/gcc/handoffs/2026-11-15-legal-security-next-execution.md';

    /** The configuration the readiness criterion names: the disclaimer has to be where the values are, not only in a handoff. */
    private const CONFIGURATION = 'config/gcc.php';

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

    /**
     * axis-m:25's first half, which the case above does not reach: section 7 separating the two halves says nothing about WHICH TREE the
     * verified half was verified on, and a result with no tree behind it is the claim this whole file exists against.
     */
    public function test_the_release_plan_names_the_tree_it_describes_in_its_own_header(): void
    {
        $header = explode("\n## ", $this->read(self::RELEASE_PLAN))[0];

        $this->assertMatchesRegularExpression(
            '/\bcommit `?[0-9a-f]{7,40}`?/u',
            $header,
            'The header of ' . self::RELEASE_PLAN . ' has to name the commit the server is said to run. A plan whose header names no tree '
            . 'describes an unnamed tree, and every "verified" in it then means "verified somewhere".',
        );

        $this->assertMatchesRegularExpression(
            '/statement about the (server|tree)[^.]{0,80}statement about the tree|is a statement about the tree it is said to run/u',
            $header,
            'The header carries the sentence that makes the tree a QUALIFIER and not a date: what the server answers is not known until '
            . 'the steps are run. Without it, naming a commit reads as having checked that commit.',
        );

        $this->assertMatchesRegularExpression(
            '/Status: prepared, not executed/u',
            $header,
            'The status line is the first thing read, and is the one sentence that stops a prepared plan being read as a performed one.',
        );
    }

    /**
     * axis-m:25's second half. The guide's own opening is pinned above; this is the property across BOTH documents, and it is written as a
     * refusal because the failure is a sentence being ADDED, not one going missing -- "PR 78 is live", "the hotfix is on the server".
     * `#78` is a draft deployment branch, so a sentence putting a numbered pull request in production is the exact error.
     */
    public function test_neither_document_says_an_open_pull_request_is_running_in_production(): void
    {
        foreach ([self::GUIDE, self::RELEASE_PLAN] as $document) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?:PR|pull request)\s*#?\d+[^.\n]{0,60}\b(?:is (?:now )?(?:live|deployed|merged|in production)|runs in production|has been deployed)/iu',
                $this->read($document),
                $document . ' may not say that a numbered pull request is live, deployed or merged. Every one of them is a draft, and the '
                . 'single sentence this programme is downstream of is an open draft described as though it were running.',
            );
        }
    }

    /**
     * axis-m:1342. The release plan's "Not verified" half is pinned above by its words; what nothing read is the HANDOFF's own list, which
     * is the only place the limits of the reading itself are written down -- what the proxy refuses, what production runs, the published
     * seller app version, the runs quoted from pull request bodies with no CI log behind them.
     *
     * The list is required to NAME things, not to exist. "Some things could not be verified" is the sentence a reader cannot act on, and
     * it would satisfy any check for the heading alone.
     */
    public function test_the_handoff_lists_what_could_not_be_verified_from_here(): void
    {
        $handoff = $this->read(self::HANDOFF);

        $this->assertMatchesRegularExpression(
            '/[Cc]ould not be verified from here/u',
            $handoff,
            self::HANDOFF . ' has to carry this phrase. A batch that lists only its findings reads as a batch that checked everything it '
            . 'could have checked.',
        );

        preg_match('/[Cc]ould not be verified from here:(?<list>[^\n]*)/u', $handoff, $found);
        $list = $found['list'] ?? '';

        foreach ([
            'what the proxy refuses' => '/secret|variable|hook|protection rule/iu',
            'what the live server runs' => '/production|live server/iu',
            'the published seller app version' => '/seller app version|published .{0,20}version/iu',
            'the runs quoted with no log behind them' => '/no CI log|quoted from pull request bodies/iu',
        ] as $subject => $pattern) {
            $this->assertMatchesRegularExpression(
                $pattern,
                $list,
                'The list of what could not be verified has to name ' . $subject . '. A list that names nothing is a disclaimer, and the '
                . 'reader still cannot tell which claims were read and which were taken on trust.',
            );
        }

        $this->assertMatchesRegularExpression(
            '/^### Not verified/mu',
            $this->read(self::RELEASE_PLAN),
            'The release plan carries the same half under its own heading, in as many words, inside section 7.',
        );
    }

    /**
     * axis-i:587. The readiness defaults -- which document types a market must publish, in which locales, what else it must have before it
     * may sell -- are an engineering choice made to REFUSE rather than permit, and they are the owner's to confirm with counsel. The
     * handoff and pull request 38 said so from the first day; the CONFIGURATION, where an operator actually meets the values, said it
     * nowhere until 2026-12-04, although the acceptance criterion names this file. The pull request body is not in the tree and cannot be
     * read by a run, so the two halves that ARE in the tree are pinned here.
     */
    public function test_the_readiness_defaults_are_declared_an_engineering_default_and_not_legal_advice(): void
    {
        $configuration = $this->read(self::CONFIGURATION);

        $this->assertMatchesRegularExpression(
            '/ENGINEERING DEFAULT AND NOT LEGAL ADVICE/u',
            $configuration,
            self::CONFIGURATION . ' is where an operator meets these values, so it is where the disclaimer has to be. A default that '
            . 'refuses by design still decides which markets may sell, and an operator reading only the file would take it for a ruling.',
        );

        $this->assertMatchesRegularExpression(
            '/owner\x27s to confirm with counsel|confirm with counsel/u',
            $configuration,
            'The disclaimer has to say WHOSE decision it is and what closes it. "Not legal advice" alone leaves the reader with a value and '
            . 'no next step.',
        );

        $this->assertMatchesRegularExpression(
            '/(?:not|nor) legal advice/iu',
            $this->read(self::READINESS_HANDOFF),
            self::READINESS_HANDOFF . ' is the other half this criterion cites, and says the same of the work itself. The pull request body '
            . 'is the third and is not in the tree: a run cannot read it, so it is not claimed here.',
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

    public function test_the_overlay_failure_is_recorded_separately_and_never_bypassed(): void
    {
        $ci = $this->sectionNamed(self::GUIDE, 6);
        $this->assertNotNull($ci, 'Section 6 of ' . self::GUIDE . ' is the CI section.');

        $this->assertMatchesRegularExpression(
            '/Deployment overlay \(artifact, deploys nothing\)/u',
            $ci,
            'The overlay job\'s own name says it deploys nothing, and the guide has to carry it. A red job whose name a reader does '
            . 'not know is a red job they will ask to be turned off.',
        );

        $this->assertMatchesRegularExpression(
            '/What the overlay job is telling you/u',
            $ci,
            'The guide explains the overlay red separately rather than folding it into "CI is red". That paragraph is what keeps a '
            . 'standing red from becoming noise.',
        );

        $this->assertMatchesRegularExpression(
            '/Not bypassed/u',
            $this->read(self::HANDOFF),
            'The handoff has to say the overlay red was not bypassed, in as many words. A red gate explained away in prose is a gate '
            . 'that is gone.',
        );
    }

    public function test_a_cancelled_or_red_job_is_never_summarised_as_green(): void
    {
        $document = $this->read(self::HANDOFF);
        $ci = preg_match('/^## CI, as read on[^\n]*\n(.*?)(?=^## )/msu', $document, $match) === 1 ? $match[1] : '';

        $this->assertNotSame('', $ci, 'The handoff must carry its CI section.');

        foreach (['cancelled', 'red', 'flake'] as $state) {
            $this->assertMatchesRegularExpression(
                '/\b' . $state . '\b/iu',
                $ci,
                'The CI section has to record a ' . $state . ' state BY NAME where one occurred. A section that reports a set of '
                . 'heads as green, with the exceptions left out, is the reporting error this criterion exists against.',
            );
        }

        $this->assertMatchesRegularExpression(
            '/`main`[^\n]*(itself )?red/u',
            $ci,
            'When `main` itself was red the handoff said so. That is the hardest one to write down and the one a reader most needs.',
        );

        $this->assertFileExists(
            dirname(__DIR__, 3) . '/tests/Unit/Ci/CiNoJobIsCancelledByItsOwnCeilingTest.php',
            'The living half of this rule: a job killed by its own ceiling reports NO RESULT, which reads exactly like a job that was '
            . 'never meant to run. The document records it; this test stops it happening.',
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
