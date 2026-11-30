<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The twelve Discovery-01 reports still say the four things every one of them is cited for (M3-13, M3-15).
 *
 * These reports are DATED ARTIFACTS. They were read at `lavkoo@7f42777` on 2026-11-12 and they are deliberately not rewritten when the
 * code moves: the living half of each claim is a separate document with a guard of its own (`EXECUTIVE_ASSESSMENT.md`,
 * `COVERAGE_GAPS.md`, `GO_NO_GO_TODAY.md`, `REUSE_CLASSIFICATION.md`). That is exactly why nothing was checking them, and exactly why
 * something must: a document nobody checks and nobody is allowed to rewrite is the one that gets edited quietly. Four properties are
 * cited of all twelve across the axis and none of them was asserted anywhere:
 *
 *   - the report names the commit of each repository it was read at, so a reader can follow a citation to the tree it describes rather
 *     than to today's. Strip that header and every `file:line` in the report becomes unfalsifiable;
 *   - the report ends with a limits-and-UNKNOWN section. The requirement is "what could not be inspected is stated as a coverage gap",
 *     and a report that loses its limits section reads as complete coverage. This is the cheapest way for an audit to start lying;
 *   - the report is in Arabic, because the owner reads Arabic. Technical names are left in Latin script on purpose -- a translated
 *     identifier is an identifier nobody can grep for -- so the check is a RATIO, not an absence of Latin letters;
 *   - the report keeps its evidence log, the list that turns its prose into something that can be re-walked.
 *
 * What this does NOT check: whether any conclusion is still TRUE. Nothing a test can read says that, and the per-report guards beside
 * this one check the structure each report is separately cited for.
 *
 * Teeth, each confirmed red before this was committed: the base-SHA line deleted from one report; the limits heading of report 11
 * (which numbers its sections, `## 6. حدود ...`, where the other eleven do not) renamed; a report machine-translated into English;
 * the evidence log of report 07 removed.
 */
class EveryDiscoveryReportStatesItsBaseAndItsUnknownsTest extends TestCase
{
    private const DIRECTORY = 'docs/gcc/audits/2026-11-12-0115-discovery-01';

    /** The twelve reports of DISCOVERY_PROMPT_01, pinned here rather than globbed: a report that was deleted must fail, not vanish. */
    private const REPORTS = [
        '01-executive-summary.md',
        '02-cross-repo-architecture-api-contracts.md',
        '03-data-ownership-isolation-matrix.md',
        '04-preserve-extend-refactor-new-matrix.md',
        '05-gap-risk-register.md',
        '06-git-lineage-legacy-prs.md',
        '07-migration-rollback-plan.md',
        '08-web-customer-seller-impact-matrix.md',
        '09-test-strategy.md',
        '10-implementation-roadmap.md',
        '11-open-decisions-for-owner.md',
        '12-go-no-go-recommendation.md',
    ];

    /**
     * The commit of each repository the batch was read at. These are the SHAs `docs/gcc/tools/check_citations.php` resolves citations
     * against, so a report that named a different one would send a reader to the wrong tree.
     */
    private const BASE_SHAS = ['lavkoo@7f42777', 'lavkooapp@eedbbb8', 'lavkooappseller@8ea0092'];

    private const AUDIT_DATE = '2026-11-12';

    /**
     * The share of Arabic among the letters of the prose, once code spans and link targets are removed. Measured on 2026-11-30: the
     * twelve run from 0.745 (report 05, a register of identifiers) to 0.945 (report 07). 0.65 fails a report that was translated and
     * passes the one that is mostly `R-0xx` and column names.
     */
    private const LEAST_ARABIC_SHARE = 0.65;

    /** Names that have to survive in Latin script, one per layer the reports describe. A translated identifier cannot be grepped. */
    private const TECHNICAL_NAMES = [
        '01-executive-summary.md' => ['BusinessSetting', 'OrderManager', 'wallet_balance'],
        '02-cross-repo-architecture-api-contracts.md' => ['RouteServiceProvider', 'middleware', 'dio_client.dart'],
        '03-data-ownership-isolation-matrix.md' => ['shop_id', 'seller_id', 'customer_id'],
        '04-preserve-extend-refactor-new-matrix.md' => ['Preserve', 'Extend', 'Refactor'],
        '05-gap-risk-register.md' => ['R-001', 'P0'],
        '06-git-lineage-legacy-prs.md' => ['merge', 'main'],
        '07-migration-rollback-plan.md' => ['Expand', 'Contract', 'outbox'],
        '08-web-customer-seller-impact-matrix.md' => ['PROPOSED'],
        '09-test-strategy.md' => ['CI', 'checkout'],
        '10-implementation-roadmap.md' => ['PROPOSED', 'G0'],
        '11-open-decisions-for-owner.md' => ['Q-38', 'SYP'],
        '12-go-no-go-recommendation.md' => ['Go', 'No-Go'],
    ];

    public function test_every_one_of_the_twelve_reports_is_in_the_tree(): void
    {
        $absent = [];
        foreach (self::REPORTS as $report) {
            if (!is_file($this->path($report))) {
                $absent[] = $report;
            }
        }

        $this->assertSame([], $absent, 'These reports of ' . self::DIRECTORY . ' are gone: ' . implode(', ', $absent));
    }

    public function test_every_report_names_the_commit_of_each_repository_it_was_read_at(): void
    {
        $silent = [];
        foreach (self::REPORTS as $report) {
            $header = $this->header($report);

            foreach (self::BASE_SHAS as $sha) {
                if (!str_contains($header, $sha)) {
                    $silent[] = "{$report}: no {$sha} in its header";
                }
            }
            if (!str_contains($header, self::AUDIT_DATE)) {
                $silent[] = "{$report}: no audit date " . self::AUDIT_DATE;
            }
        }

        $this->assertSame(
            [],
            $silent,
            "A citation of a line number means nothing without the commit it was read at:\n  " . implode("\n  ", $silent),
        );
    }

    public function test_every_report_ends_with_what_it_could_not_inspect(): void
    {
        $thin = [];
        foreach (self::REPORTS as $report) {
            $limits = $this->sectionNamed('حدود هذا التقرير وعناصر UNKNOWN', $report);

            if ($limits === null) {
                $thin[] = "{$report}: no limits-and-UNKNOWN section";
                continue;
            }
            if (mb_strlen(trim($limits)) < 300) {
                $thin[] = "{$report}: a limits heading and almost nothing under it (" . mb_strlen(trim($limits)) . ' characters)';
            }
        }

        $this->assertSame(
            [],
            $thin,
            "A report that loses its limits section reads as complete coverage:\n  " . implode("\n  ", $thin),
        );
    }

    public function test_every_report_keeps_the_evidence_log_that_lets_it_be_rewalked(): void
    {
        $without = [];
        foreach (self::REPORTS as $report) {
            if ($this->sectionNamed('سجل الأدلة الرئيسية', $report) === null) {
                $without[] = $report;
            }
        }

        $this->assertSame([], $without, 'These reports no longer log their evidence: ' . implode(', ', $without));
    }

    public function test_every_report_is_still_written_in_arabic(): void
    {
        $shares = [];
        foreach (self::REPORTS as $report) {
            $share = $this->arabicShare($this->prose($report));
            if ($share < self::LEAST_ARABIC_SHARE) {
                $shares[] = sprintf('%s: %.3f Arabic of its letters', $report, $share);
            }
        }

        $this->assertSame(
            [],
            $shares,
            'The owner reads Arabic; these reports no longer do (least allowed ' . self::LEAST_ARABIC_SHARE . "):\n  "
            . implode("\n  ", $shares),
        );
    }

    public function test_the_technical_names_are_left_in_latin_script(): void
    {
        $translated = [];
        foreach (self::TECHNICAL_NAMES as $report => $names) {
            $document = $this->read($report);
            foreach ($names as $name) {
                if (!str_contains($document, $name)) {
                    $translated[] = "{$report}: {$name}";
                }
            }
        }

        $this->assertSame(
            [],
            $translated,
            "An identifier nobody can grep for is an identifier nobody can follow:\n  " . implode("\n  ", $translated),
        );
    }

    private function path(string $report): string
    {
        return dirname(__DIR__, 3) . '/' . self::DIRECTORY . '/' . $report;
    }

    private function read(string $report): string
    {
        $path = $this->path($report);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }

    /** The quoted block above the first `##`, which is where the phase, the session, the base SHAs and the date are written. */
    private function header(string $report): string
    {
        $document = $this->read($report);
        $firstSection = mb_strpos($document, "\n## ");

        return $firstSection === false ? $document : mb_substr($document, 0, $firstSection);
    }

    /**
     * The body under a top-level section, whether the report numbers its sections (report 11 writes `## 6. حدود ...`) or not.
     *
     * The body runs to the next `##`, not to the next heading of any depth: report 02 splits its limits into `### أ.` and `### ب.`,
     * and a reader of that report has read its limits.
     *
     * @return string|null null when no such section is in the report
     */
    private function sectionNamed(string $heading, string $report): ?string
    {
        $document = $this->read($report);
        $pattern = '/^##[ \t]*(?:\d+\.[ \t]*)?' . preg_quote($heading, '/') . '[ \t]*\n(.*?)(?=^#{1,2}[ \t]|\z)/msu';

        return preg_match($pattern, $document, $match) === 1 ? $match[1] : null;
    }

    /** The report with its code spans, fenced blocks and link targets removed, which is the part that has to be Arabic. */
    private function prose(string $report): string
    {
        $document = $this->read($report);
        $document = (string) preg_replace('/```.*?```/su', ' ', $document);
        $document = (string) preg_replace('/`[^`]*`/u', ' ', $document);

        return (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/u', '$1', $document);
    }

    private function arabicShare(string $prose): float
    {
        preg_match_all('/\p{Arabic}/u', $prose, $arabic);
        preg_match_all('/[A-Za-z]/u', $prose, $latin);

        $letters = count($arabic[0]) + count($latin[0]);

        return $letters === 0 ? 0.0 : count($arabic[0]) / $letters;
    }
}
