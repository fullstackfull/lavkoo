<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A criterion reference in a live document still names the criterion it was written for.
 *
 * This programme's documents cite a criterion by its LINE in an axis card -- `m:618` is line 618 of
 * `docs/gcc/tracker/axis-m-security-tests-and-deployment.md`. A line is not an identity. Inserting one criterion above another shifts every
 * reference below it, silently, and nothing read the result until 2026-12-18.
 *
 * WHAT WAS MEASURED, and it is the reason this test exists. Each of the 603 references in `docs/gcc` was resolved against the axis card as
 * it stood in the commit that introduced that reference, and compared with what the same line says now:
 *
 *   253  still named their criterion
 *   175  named ANOTHER criterion
 *   150  named no criterion at all
 *    25  never named a criterion -- a card's `(8) Dependencies` or `(9) Acceptance criteria` paragraph, cited on purpose
 *
 * The second group is the dangerous one, because the reader gets a plausible answer rather than an obvious gap. The owner register's row
 * for the point-of-sale question cited `m:615`: that WAS the criterion "POS and marketplace-order sales follow the same storefront rule"
 * when the row was written at `7df7b0f0`, and three insertions later the same number is a MET criterion about approved legal texts, so a
 * reader following the register's own pointer for an OPEN decision read "answered". The blocked list had already measured the symptom --
 * "37 name one that is now MET, 37 name no criterion line at all" -- and read it as the questions perhaps having been answered. They had
 * not been. {@see \docs\gcc\tools\build_blocked_list} now carries the corrected reading.
 *
 * The repair repointed the live documents from that recovered intent and pinned each reference to the criterion's own first characters in
 * `docs/gcc/criterion-references.json`, so the NUMBER is derived from the pin rather than trusted. This test holds that register to the
 * cards. It cannot be satisfied by rebuilding the register, because the tool's default mode moves the documents and only `--adopt` moves a
 * pin, printing every one it moves.
 *
 * @see \docs\gcc\tools\build_criterion_reference_register
 */
final class EveryCriterionReferenceNamesTheCriterionItWasWrittenForTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/build_criterion_reference_register.php';
    private const REGISTER = 'docs/gcc/criterion-references.json';
    private const TRACKER = 'docs/gcc/tracker';

    /** A criterion row of an axis card. */
    /**
     * The marks a criterion line can carry. **WITHDRAWN was added 2026-12-19**, when the owner approved decision 56 and the nine
     * criteria whose subject no longer exists left the count: a reference to one of them still has to land on its line, because the
     * register goes on citing them to say WHY they were withdrawn. The tool's own `CRITERION` carries the same list, and this one is
     * deliberately a second copy rather than a read of the tool: a test that borrowed the tool's pattern could not catch the tool
     * getting the pattern wrong.
     */
    private const CRITERION = '/^\s*-\s*\[(MET|CODED|MISSING|PARTIAL|N\/A|WITHDRAWN)\]\s*(.*)$/';

    /** A reference to one, as every document of this programme writes it. */
    private const REFERENCE = '/`([a-m]):(\d{1,4})`/';

    /**
     * The four lines that QUOTE a stale id instead of citing a criterion, measured 2026-12-18.
     *
     * Two rows of the owner register and the two criteria they belong to say what each stale id pointed at, so that a reader can see why the
     * row beside them was corrected. Repointing one makes the sentence say the CORRECT id is the prose bullet -- a first pass of this repair
     * did that to two sentences before it was caught. They are matched by the shape of the sentence, not by a line number that drifts too.
     */
    private const QUOTED_LINES = 4;

    #[Test]
    public function test_the_register_is_in_step_with_the_axis_cards(): void
    {
        $command = sprintf('%s %s --check 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($this->root() . '/' . self::TOOL));
        exec($command, $output, $status);

        $this->assertSame(
            0,
            $status,
            "A criterion reference in a live document no longer names the criterion it was pinned to, or a reference is not registered.\n"
            . "Run: php " . self::TOOL . "\n"
            . "That repoints the documents from the pins and prints every move. Only --adopt changes a pin.\n"
            . implode("\n", $output)
        );
    }

    #[Test]
    public function test_the_register_declares_the_prefix_length_the_tool_uses(): void
    {
        $register = $this->register();
        $tool = (string) file_get_contents($this->root() . '/' . self::TOOL);

        $this->assertSame(1, preg_match('/^const PREFIX_LENGTH = (\d+);$/m', $tool, $declared));
        $this->assertSame((int) $declared[1], $register['prefix_length'], 'The register was written by another prefix length.');
    }

    #[Test]
    public function test_every_pinned_reference_lands_on_its_criterion(): void
    {
        $cards = $this->axisCards();
        foreach ($this->register()['references'] as $document => $references) {
            foreach ($references as $reference => $pin) {
                [$letter, $line] = explode(':', (string) $reference);
                $criterion = $this->criterionAt($cards[$letter] ?? [], (int) $line);
                $this->assertNotNull($criterion, sprintf('%s cites %s, which is not a criterion line.', $document, $reference));
                $this->assertStringStartsWith(
                    (string) $pin,
                    $criterion,
                    sprintf('%s cites %s, which is now a different criterion.', $document, $reference)
                );
            }
        }
    }

    #[Test]
    public function test_every_reference_in_a_live_document_is_registered_or_quoted(): void
    {
        $pins = $this->register()['references'];
        foreach ($this->liveDocuments() as $document) {
            foreach ($this->referencesOf($document) as $reference => $onlyQuoted) {
                $this->assertTrue(
                    isset($pins[$document][$reference]) || $onlyQuoted,
                    sprintf('%s cites %s and nothing pins it. Run: php %s', $document, $reference, self::TOOL)
                );
            }
        }
    }

    #[Test]
    public function test_the_quoted_shape_matches_only_the_lines_it_was_written_for(): void
    {
        $tool = (string) file_get_contents($this->root() . '/' . self::TOOL);
        $this->assertSame(1, preg_match("/^const DRIFT_IS_QUOTED = '(.+)';$/m", $tool, $declared));
        $shape = str_replace('\\\\', '\\', $declared[1]);

        $found = [];
        foreach ($this->liveDocuments() as $document) {
            foreach (explode("\n", (string) file_get_contents($this->root() . '/' . $document)) as $number => $line) {
                if (preg_match($shape, $line) === 1) {
                    $found[] = $document . ':' . ($number + 1);
                }
            }
        }

        $this->assertCount(
            self::QUOTED_LINES,
            $found,
            "The sentences that quote a stale id as an example are not the four measured on 2026-12-18.\n"
            . "A new one is not wrong, but it must be read before it is accepted: a line this shape matches is never repointed, so a\n"
            . "REAL citation written in that shape would be left broken on purpose.\n"
            . implode("\n", $found)
        );
    }

    #[Test]
    public function test_the_documents_left_out_are_named_and_exist(): void
    {
        $tool = (string) file_get_contents($this->root() . '/' . self::TOOL);
        $this->assertSame(1, preg_match('/const NOT_KEPT_IN_STEP = \[(.+?)\];/s', $tool, $declared));
        preg_match_all("/'([^']+)'/", $declared[1], $paths);

        $this->assertNotEmpty($paths[1]);
        foreach ($paths[1] as $path) {
            $this->assertTrue(
                is_file($this->root() . '/' . $path) || is_dir($this->root() . '/' . rtrim($path, '/')),
                sprintf('%s is left out of the register and is in the tree under neither name.', $path)
            );
        }
    }

    #[Test]
    public function test_the_dated_records_are_left_exactly_as_written(): void
    {
        $registered = array_keys($this->register()['references']);
        foreach ($registered as $document) {
            $this->assertStringStartsNotWith(
                'docs/gcc/audits/',
                (string) $document,
                'A dated audit record says what was true on its date. Repointing one edits history to match a tree it never saw.'
            );
            $this->assertStringStartsNotWith('docs/gcc/handoffs/', (string) $document);
        }
    }

    /** @return array<string, list<string>> axis letter => the card's lines */
    private function axisCards(): array
    {
        $cards = [];
        foreach (glob($this->root() . '/' . self::TRACKER . '/axis-*.md') ?: [] as $path) {
            $cards[explode('-', basename($path))[1]] = explode("\n", (string) file_get_contents($path));
        }

        return $cards;
    }

    private function criterionAt(array $lines, int $line): ?string
    {
        $text = $lines[$line - 1] ?? null;

        return $text !== null && preg_match(self::CRITERION, $text, $found) === 1 ? trim($found[2]) : null;
    }

    /** @return list<string> every live document, read from the tool's own exclusion list */
    private function liveDocuments(): array
    {
        $tool = (string) file_get_contents($this->root() . '/' . self::TOOL);
        preg_match('/const NOT_KEPT_IN_STEP = \[(.+?)\];/s', $tool, $declared);
        preg_match_all("/'([^']+)'/", $declared[1] ?? '', $excluded);

        $documents = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/docs/gcc'));
        foreach ($walk as $entry) {
            if (!$entry->isFile() || !str_ends_with($entry->getFilename(), '.md')) {
                continue;
            }
            $relative = str_replace(realpath($this->root()) . '/', '', (string) $entry->getRealPath());
            foreach ($excluded[1] as $path) {
                if (str_starts_with($relative, $path)) {
                    continue 2;
                }
            }
            $documents[] = $relative;
        }
        sort($documents);

        return $documents;
    }

    /** @return array<string, bool> reference => whether every line that holds it quotes it as an example */
    private function referencesOf(string $document): array
    {
        $tool = (string) file_get_contents($this->root() . '/' . self::TOOL);
        preg_match("/^const DRIFT_IS_QUOTED = '(.+)';$/m", $tool, $declared);
        $shape = str_replace('\\\\', '\\', $declared[1] ?? '/$^/');

        $quoted = $cited = [];
        foreach (explode("\n", (string) file_get_contents($this->root() . '/' . $document)) as $line) {
            preg_match_all(self::REFERENCE, $line, $found, PREG_SET_ORDER);
            foreach ($found as $reference) {
                $where = preg_match($shape, $line) === 1 ? 'quoted' : 'cited';
                ${$where}[$reference[1] . ':' . $reference[2]] = true;
            }
        }

        $references = [];
        foreach (array_keys($cited + $quoted) as $reference) {
            $references[(string) $reference] = !isset($cited[$reference]);
        }

        return $references;
    }

    private function register(): array
    {
        return (array) json_decode((string) file_get_contents($this->root() . '/' . self::REGISTER), true);
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
