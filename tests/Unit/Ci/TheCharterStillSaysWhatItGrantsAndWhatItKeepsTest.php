<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The owner's charter still grants exactly what this programme acts on, and still keeps everything it keeps (M3-06, M3-10, M3-11,
 * M3-16, M3-17).
 *
 * Every session of this programme reads `AUTONOMOUS_DEVELOPMENT_CHARTER.md` and then writes code on a branch because of what it says.
 * That makes it the one document whose silent edit would be most expensive in both directions: a permission that quietly widened would
 * authorise work nobody approved, and a boundary that quietly vanished -- production, merge, migrations on real data, credential
 * rotation, force push, bypassing a gate -- would remove the sentence that is the only thing stopping it.
 *
 * So the charter is read as a contract with two halves, and BOTH halves are asserted:
 *
 *   - what it grants: isolated-branch development, additive expand-first migration FILES exercised only on disposable isolated
 *     databases, isolated test runs with faked providers, immediate pushes and draft pull requests;
 *   - what it keeps: no merge or push to `main`, no deployment or release, no production server or database access, no migration
 *     against a real environment, no destructive financial change, no credential rotation, no force push, no bypassing a gate to get a
 *     green build, G0 open, old Saudi routes and APIs operational and no one-shot rewrites.
 *
 * The owner's narrower approvals are checked beside it, because the charter is not the only one: the three Phase 0 approval documents
 * each have to state their date, that they are approved, and what they do NOT approve. An approval that lost its non-goals reads as a
 * wider approval than the owner gave, which is the same defect as a charter that lost a boundary.
 *
 * What this does NOT check: whether the owner really wrote it. No test can. It checks that the text the programme acts on still says
 * what the programme acts on, which is the part that can rot.
 *
 * Teeth, each confirmed red before this was committed: "Merge PRs or push code directly to `main`" struck from section 4; the word
 * `disposable` removed from permission 4; "G0 remains OPEN" removed from section 5; the sentence keeping old Saudi routes removed; the
 * non-goals line removed from the coupon approval.
 */
class TheCharterStillSaysWhatItGrantsAndWhatItKeepsTest extends TestCase
{
    private const CHARTER = 'docs/gcc/AUTONOMOUS_DEVELOPMENT_CHARTER.md';

    /** The sections the axis cites of the charter, with the least a body may say and still be one. */
    private const SECTIONS = [
        1 => ['Intent', 400],
        3 => ['Broad permissions', 2000],
        4 => ['Safety boundaries', 1500],
        5 => ['G0, testing and merge gates', 1000],
        8 => ['No silent conflict with earlier instructions', 600],
    ];

    /**
     * Permission 4 and permission 5 of section 3 -- the two the migration and the test criteria rest on -- by what each must still
     * say, checked against THAT ITEM's own text rather than against the whole section. The difference is not pedantry: the first
     * version of this test read `disposable` over all of section 3, so deleting it from the migration permission still passed on the
     * word in the test permission, which is exactly the edit the check exists to catch.
     */
    private const PERMISSIONS = [
        4 => [
            'additive expand-first migration files' => '/additive.{0,30}expand-first migration files/i',
            'exercised only on disposable databases' => '/\bdisposable\b/i',
            'demonstrably isolated' => '/demonstrably isolated/i',
            'never on live data' => '/never run migrations on live data/i',
            'no schema reconstructed from migrations' => '/assume the actual Saudi production schema is reconstructed/i',
            'rollback and failure checks' => '/rollback\/failure checks/i',
        ],
        5 => [
            'isolated test runs in disposable environments' => '/isolated automated tests.{0,80}disposable environments/is',
            'faked providers only' => '/fake\/mocked providers/i',
            'no live financial, shipping or customer interaction' => '/no live financial\/shipping\/customer interactions/i',
            'repair rather than disable a check' => '/repair root causes rather than disabling checks/i',
        ],
    ];

    /**
     * What section 4 still refuses. Each is the only written thing standing between this programme and an irreversible action, so the
     * phrase is pinned rather than counted: a section that kept its length and lost one of these would pass a word count.
     */
    private const BOUNDARIES = [
        'merging or pushing to main' => '/Merge PRs or push code directly to `main`/i',
        'branch protection, auto-merge, force push, destructive history' => '/alter branch protection, auto-merge, force push/i',
        'deployment and real releases' => '/Deployment, production configuration changes, real app-store releases/i',
        'production server or database, even read-only' => '/Production server\/database access.{0,120}read-only SELECT/is',
        'migrations against a real environment' => '/Running migrations\/backfills against real environments/i',
        'a KSA-derived data copy' => '/KSA-derived data copy/i',
        'destructive data and financial changes' => '/Destructive data migrations, deleting financial records, changing live wallet balances/i',
        'credential rotation and history removal' => '/Rotating real credentials.{0,160}force push/is',
        'bypassing a gate to get a green build' => '/Circumventing RBAC, authentication, version gates/i',
        'a seller version bump on a test constant' => '/No seller app version bump/i',
    ];

    /** What section 5 keeps open or operational. */
    private const GATES = [
        'G0 is open' => '/\*\*G0 remains OPEN\*\*/',
        'no merge or release of phases 1 to 17 before G0' => '/does \*{0,2}not\*{0,2} authorize merge\/release\*{0,2} of GCC implementation phases 1\S{1,3}17 before G0/iu',
        'financial and security work needs a review before merge' => '/security\/financial-owner review \*\*before merging or production release\*\*/i',
        'old Saudi routes and APIs stay' => '/Keep old Saudi routes\/APIs operational/i',
        'no one-shot rewrites and no broken API contracts' => '/Avoid one-shot rewrites or breaking API contracts/i',
        'CI is read from the actual head SHA' => '/Use CI status from actual head SHAs/i',
    ];

    /** What section 8 declares superseded, and what it declares NOT superseded. The second list is the load-bearing one. */
    private const SUPERSEDED = ['DISCOVERY ONLY', 'P0 tests only', 'no runtime code before G0'];

    private const NOT_SUPERSEDED = ['production', 'merge', 'secrets', 'destructive changes', 'isolated data', 'privacy', 'no-force-push'];

    /**
     * The day the owner gave all four approvals -- the charter and the three narrower ones. The date is the whole point of the
     * "each approval precedes the work it enables" rule, so an approval that lost it can no longer be placed against the work.
     */
    private const APPROVED_ON = '2026-11-12';

    /** The owner's narrower approvals, each of which must state its date, its approval and what it does not approve. */
    private const APPROVALS = [
        'docs/gcc/PHASE0-D01B-LIMITED-AUTHORIZATION.md' => 'D-01 option B',
        'docs/gcc/PHASE0-B-SAUDI-REGRESSION-CI-AUTHORIZATION.md' => 'Saudi Regression',
        'docs/gcc/PHASE0-COUPON-GTE-SELLER-VERSION-OWNER-APPROVAL.md' => 'coupon minimum boundary',
    ];

    public function test_the_charter_still_carries_the_five_sections_the_axis_rests_on(): void
    {
        $thin = [];
        foreach (self::SECTIONS as $number => [$name, $least]) {
            $body = $this->section($number);

            if ($body === null) {
                $thin[] = "section {$number} ({$name}) is not a heading of the charter";
                continue;
            }
            if (mb_strlen(trim($body)) < $least) {
                $thin[] = "section {$number} ({$name}): " . mb_strlen(trim($body)) . " characters, less than {$least}";
            }
        }

        $this->assertSame([], $thin, "The charter no longer carries what this programme acts on:\n  " . implode("\n  ", $thin));
    }

    public function test_it_supersedes_the_discovery_only_limit_for_isolated_branch_development(): void
    {
        $this->assertMatchesRegularExpression(
            '/\*\*Interpretation:\*\*/',
            (string) $this->section(1),
            'Section 1 carries the owner\'s own words and then the interpretation acted on. A grant whose reading is not written down '
            . 'is a grant each session reads differently.',
        );

        $this->assertMatchesRegularExpression(
            '/development in isolated( feature)? branches/i',
            (string) $this->section(3),
            'The grant has to say the development it authorises is in isolated branches; without that phrase it has no edge.',
        );

        $conflict = (string) $this->section(8);

        $absent = [];
        foreach (self::SUPERSEDED as $earlier) {
            if (!str_contains($conflict, $earlier)) {
                $absent[] = $earlier;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'Section 8 names the earlier instructions it supersedes. A session reading an older branch resolves the contradiction by '
            . 'this list, and these entries are gone: ' . implode(', ', $absent),
        );

        $this->assertMatchesRegularExpression(
            '/superseded\*?\*? for isolated branch coding and testing/i',
            $conflict,
            'The supersession is scoped to isolated branch coding and testing. An unscoped one would read as permission to merge.',
        );
    }

    public function test_the_permissions_the_migration_and_test_criteria_rest_on_are_still_written(): void
    {
        $permissions = (string) $this->section(3);

        $gone = [];
        foreach (self::PERMISSIONS as $item => $clauses) {
            $text = $this->permission($permissions, $item);

            if ($text === null) {
                $gone[] = "permission {$item} is no longer an item of section 3";
                continue;
            }

            foreach ($clauses as $clause => $pattern) {
                if (preg_match($pattern, $text) !== 1) {
                    $gone[] = "permission {$item}: {$clause}";
                }
            }
        }

        $this->assertSame(
            [],
            $gone,
            "The grant for migration files and test runs is what every session acts on, and these clauses of it are gone:\n  "
            . implode("\n  ", $gone),
        );

        $this->assertMatchesRegularExpression(
            '/push \*\*immediately after each reviewed checkpoint\*\*|push immediately after each reviewed checkpoint/i',
            $permissions,
            'The immediate push is a permission AND an instruction; unpushed work is lost work.',
        );

        $this->assertMatchesRegularExpression(
            '/does not imply that it may be merged or released/i',
            $permissions,
            'The grant has to end by saying that building a feature on a branch is not permission to merge it.',
        );
    }

    public function test_every_boundary_the_charter_keeps_is_still_written(): void
    {
        $safety = (string) $this->section(4);

        $gone = [];
        foreach (self::BOUNDARIES as $boundary => $pattern) {
            if (preg_match($pattern, $safety) !== 1) {
                $gone[] = $boundary;
            }
        }

        $this->assertSame(
            [],
            $gone,
            'Each of these is the only written thing between this programme and an irreversible action, and it is gone from section 4: '
            . implode('; ', $gone),
        );

        $this->assertMatchesRegularExpression(
            '/separate explicit written owner approval/i',
            $safety,
            'Section 4 has to say that lifting any of these needs a separate explicit written owner approval.',
        );
    }

    public function test_the_gates_are_still_shut_and_the_saudi_contracts_still_kept(): void
    {
        $gates = (string) $this->section(5);

        $gone = [];
        foreach (self::GATES as $gate => $pattern) {
            if (preg_match($pattern, $gates) !== 1) {
                $gone[] = $gate;
            }
        }

        $this->assertSame([], $gone, 'These clauses of section 5 are gone: ' . implode('; ', $gone));
    }

    public function test_what_the_charter_does_not_supersede_is_still_listed(): void
    {
        $conflict = (string) $this->section(8);

        preg_match('/Restrictions about(.*?)are \*{0,2}NOT\*{0,2} superseded/su', $conflict, $kept);

        $this->assertNotEmpty(
            $kept,
            'Section 8 must still carry the sentence listing what is NOT superseded. Without it the supersession reads as total, and '
            . 'the earlier restrictions on production, secrets and destructive changes would have nothing holding them.',
        );

        $absent = [];
        foreach (self::NOT_SUPERSEDED as $restriction) {
            if (!str_contains($kept[1], $restriction)) {
                $absent[] = $restriction;
            }
        }

        $this->assertSame(
            [],
            $absent,
            'These restrictions are no longer listed as kept: ' . implode(', ', $absent),
        );

        $this->assertMatchesRegularExpression(
            '/push ≠ merge or production release|push.{0,20}(is not|≠).{0,40}release/iu',
            $this->charter(),
            'The charter ends by saying a feature-branch push is not a merge or a release. That sentence is why a pushed SHA in a '
            . 'report is not a deployment claim.',
        );
    }

    public function test_each_narrower_owner_approval_still_states_its_date_its_scope_and_its_non_goals(): void
    {
        $incomplete = [];

        foreach (self::APPROVALS as $path => $subject) {
            $file = dirname(__DIR__, 3) . '/' . $path;

            if (!is_file($file)) {
                $incomplete[] = "{$path}: not in the tree";
                continue;
            }

            $document = (string) file_get_contents($file);
            $header = mb_substr($document, 0, (int) mb_strpos($document, "\n## ") ?: 2000);

            if (!str_contains($document, $subject)) {
                $incomplete[] = "{$path}: no longer about {$subject}";
            }
            if (preg_match('/\b' . self::APPROVED_ON . '\b/', $header) !== 1) {
                $incomplete[] = "{$path}: its header no longer carries " . self::APPROVED_ON . ', so nothing says what it preceded';
            }
            if (preg_match('/APPROVED/i', $header) !== 1) {
                $incomplete[] = "{$path}: its header no longer says it is an approval";
            }
            if (preg_match('/Not approved|Non-goals|NOT approval|does \*\*not\*\*|remain in force/i', $header) !== 1) {
                $incomplete[] = "{$path}: its header no longer says what it does NOT approve, so it reads wider than it is";
            }
        }

        $this->assertSame([], $incomplete, "The owner's narrower approvals:\n  " . implode("\n  ", $incomplete));
    }

    public function test_the_deferred_risks_the_owner_answered_still_carry_his_answer(): void
    {
        $path = dirname(__DIR__, 3) . '/docs/gcc/DEFERRED_RISKS.md';
        $this->assertFileExists($path, 'The register of risks the owner deferred rather than closed.');

        $register = (string) file_get_contents($path);

        $this->assertMatchesRegularExpression(
            '/^\|\s*DR-1\s*\|([^|]+)\|([^|]+)\|/mu',
            $register,
            'DR-1 is the one deferred risk the owner answered in writing; its row has to carry the risk and that answer.',
        );

        preg_match('/^\|\s*DR-1\s*\|([^|]+)\|([^|]+)\|/mu', $register, $row);

        $this->assertMatchesRegularExpression(
            '/\b2026-\d\d-\d\d\b/',
            $row[2],
            'The owner\'s answer on DR-1 has to carry the date it was given: a deferral with no date is indistinguishable from a '
            . 'decision nobody has taken.',
        );
    }

    /** One numbered item of the permissions list, from its number to the next one. */
    private function permission(string $permissions, int $item): ?string
    {
        $pattern = '/^' . $item . '\. (.*?)(?=^\d+\. |\z)/msu';

        return preg_match($pattern, $permissions, $match) === 1 ? $match[1] : null;
    }

    private function section(int $number): ?string
    {
        $pattern = '/^##[ \t]*' . $number . '\.[ \t][^\n]*\n(.*?)(?=^##[ \t]|\z)/msu';

        return preg_match($pattern, $this->charter(), $match) === 1 ? $match[1] : null;
    }

    /**
     * This repository's `CLAUDE.md` names the charter BEFORE the Discovery-only text it supersedes (`m:1383`).
     *
     * The criterion is that all three repositories' `CLAUDE.md` point to the charter first, and it was checked by nothing in any of the
     * three: the order is the whole of it, because the same file still carries "Currently approved stage is DISCOVERY ONLY" further down
     * as preserved history. A session that read that paragraph first would do no coding at all -- which is the failure this guards, not a
     * missing link. The two Flutter repositories cannot be read from this suite (CI checks out this one), so each carries the same case
     * over its own file: `test/claude_md_points_to_the_charter_first_test.dart`.
     */
    public function test_this_repositorys_claude_md_names_the_charter_before_the_discovery_only_text_it_supersedes(): void
    {
        $path = dirname(__DIR__, 3) . '/CLAUDE.md';

        $this->assertFileExists($path, 'CLAUDE.md is what a session reads before anything else in this repository');

        $rules = (string) file_get_contents($path);
        $opening = implode("\n", array_slice(explode("\n", $rules), 0, 5));

        $this->assertStringContainsString(
            'STANDING DEVELOPMENT DELEGATION',
            $opening,
            'the standing delegation is no longer the first thing CLAUDE.md says, so a session reads an older instruction first',
        );
        $this->assertStringContainsString(
            self::CHARTER,
            $opening,
            'the opening of CLAUDE.md no longer names ' . self::CHARTER . ', which is the document the delegation rests on',
        );

        $charterAt = strpos($rules, self::CHARTER);

        // The superseded INSTRUCTION, not the phrase: the delegation's own pointer says "before the older DISCOVERY ONLY text below",
        // so the first "DISCOVERY ONLY" in the file is the sentence that supersedes it and sits 79 characters ahead of the link.
        $discoveryAt = strpos($rules, 'Currently approved stage is DISCOVERY ONLY');

        $this->assertNotFalse($charterAt, 'CLAUDE.md names the charter nowhere at all');

        if ($discoveryAt === false) {
            return;
        }

        $this->assertLessThan(
            $discoveryAt,
            $charterAt,
            'CLAUDE.md puts the superseded DISCOVERY ONLY text before the charter that supersedes it, and a session reads in order',
        );
    }

    /**
     * The hub does not tell a session that GCC-20 code is unapproved (`m:1387`).
     *
     * The criterion is that README, STATUS and CLAUDE.md no longer contradict the charter. Round 19 measured one contradiction left
     * and did not correct it: README's GCC-20 paragraph ended "Discovery only; no application-code changes approved", which the
     * charter's section 3 item 2 answers by naming GCC-20 among the code a session may write in a feature branch. A session that
     * read that sentence would write none of it. The correction keeps the superseded wording, as this hub keeps every other
     * superseded instruction, so what is guarded is the ORDER and the MARKING, not the absence of the phrase: the grant must be
     * read before the limit it replaced, and the limit must say it is history. STATUS is swept the same way -- it carries the
     * charter at its own "Current instruction" line, and a future edit that put a bare prohibition back would turn this red.
     */
    public function test_the_hub_does_not_tell_a_session_that_gcc_20_code_is_unapproved(): void
    {
        $superseded = 'no application-code changes approved';
        $charterName = basename(self::CHARTER);

        foreach (['docs/gcc/README.md', 'docs/gcc/STATUS.md'] as $relative) {
            $path = dirname(__DIR__, 3) . '/' . $relative;
            $this->assertFileExists($path, $relative . ' is read before anything else in this programme');

            $text = (string) file_get_contents($path);
            $limitAt = strpos($text, $superseded);

            if ($limitAt === false) {
                continue;
            }

            $charterAt = strpos($text, $charterName);

            $this->assertNotFalse(
                $charterAt,
                $relative . ' says code changes are unapproved and names the charter nowhere, so a session reads the limit alone',
            );
            $this->assertLessThan(
                $limitAt,
                $charterAt,
                $relative . ' puts "' . $superseded . '" before the charter that supersedes it, and a session reads in order',
            );

            $line = $this->lineHolding($text, $limitAt);

            $this->assertMatchesRegularExpression(
                '/\b(Historical|superseded)\b/i',
                $line,
                $relative . ' still states "' . $superseded . '" as a live limit: the line does not mark it as superseded',
            );
        }

        $readme = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/gcc/README.md');
        $sectionAt = strpos($readme, '## New scope: GCC-20');

        $this->assertNotFalse($sectionAt, 'the hub no longer carries the GCC-20 section this criterion is about');

        $section = substr($readme, $sectionAt, 1600);

        $this->assertStringContainsString(
            $charterName,
            $section,
            'the GCC-20 paragraph names the charter nowhere, so it cannot say which of its words still stand',
        );
        $this->assertStringContainsString(
            'merge and release stay unapproved',
            $section,
            'the GCC-20 paragraph grants isolated-branch work without keeping merge and release out, which reads as more than the charter gives',
        );
    }

    private function lineHolding(string $text, int $offset): string
    {
        $start = strrpos(substr($text, 0, $offset), "\n");
        $start = $start === false ? 0 : $start + 1;
        $end = strpos($text, "\n", $offset);

        return substr($text, $start, ($end === false ? strlen($text) : $end) - $start);
    }

    private function charter(): string
    {
        $path = dirname(__DIR__, 3) . '/' . self::CHARTER;
        $this->assertFileExists($path, 'The charter every session of this programme acts on.');

        return (string) file_get_contents($path);
    }
}
