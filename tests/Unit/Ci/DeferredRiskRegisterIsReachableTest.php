<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The register of deferred risks can be found by following links from the hub, and each of its rows still says what it has to (M1-15).
 *
 * The risks the owner decided not to act on -- tracked credentials, the live application key, the public repositories, unprotected `main`,
 * the CI cost of a private repository -- are only a register if somebody reading the canonical documents arrives at them. For a while it
 * was linked from the owner guide and from a handoff and from nothing a new reader opens, which is the same as not being written down:
 * whoever read the hub, the decisions and the status could finish believing the key material had been dealt with.
 *
 * So reachability is checked the way a reader does it: start at `docs/gcc/README.md` and follow Markdown links to other documents under
 * `docs/gcc`, as far as they go. The register has to be in what that reaches. It is reached twice over today -- straight from the hub's
 * "Read in this order", and through STATUS.md, which the hub names second -- and either disappearing is a failure here rather than a
 * discovery later.
 *
 * The walk is also made to say NO: the same reader, asked for a document nothing links, must not find it. A reachability check that
 * reaches everything proves nothing.
 *
 * It reads files and runs no database, so it sits with the other guards in tests/Unit/Ci rather than in a directory of its own -- a new
 * test directory has to be declared in two CI guards, and this does not need one.
 */
class DeferredRiskRegisterIsReachableTest extends TestCase
{
    private const DOCS = 'docs/gcc';

    private const HUB = 'README.md';

    private const REGISTER = 'DEFERRED_RISKS.md';

    /** The rows the requirement names. A row that is dropped, renamed or added is a change to what the owner decided and is not silent. */
    private const RISKS = ['DR-1', 'DR-2', 'DR-3', 'DR-4', 'DR-5'];

    public function test_the_register_is_reached_by_following_links_from_the_hub(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayHasKey(
            self::REGISTER,
            $reached,
            'nothing a reader opens leads to ' . self::REGISTER . ', so the deferred risks are not recorded where they are read. '
            . 'Reached from the hub: ' . implode(', ', array_keys($reached)),
        );

        $this->assertNotSame(
            '',
            $reached[self::REGISTER],
            'the register is the hub itself, which cannot be: the walk starts there',
        );
    }

    /** The same walk, asked for a document nothing links: a reader who finds everything has not been reading. */
    public function test_the_walk_does_not_reach_a_document_nothing_links(): void
    {
        $reached = $this->documentsReachableFromTheHub();

        $this->assertArrayNotHasKey('NO_DOCUMENT_LINKS_THIS.md', $reached, 'the walk reaches names that are in no link at all');
    }

    public function test_the_hub_links_the_register_itself_and_not_only_through_another_document(): void
    {
        $this->assertContains(
            self::REGISTER,
            $this->linksIn(document: self::HUB),
            'the hub must name the register among the documents a reader opens, not leave it to be found two hops away',
        );
    }

    public function test_every_risk_has_a_decision_a_status_and_where_it_is_described(): void
    {
        $rows = $this->registerRows();

        $this->assertSame(self::RISKS, array_keys($rows), 'the register no longer holds exactly the five rows the requirement names');

        foreach ($rows as $id => $cells) {
            $this->assertCount(5, $cells, $id . ' must give the risk, the owner decision, the status and where it is described');

            foreach (['risk', 'decision', 'status', 'where it is described'] as $index => $what) {
                $this->assertNotSame('', trim($cells[$index + 1]), $id . ' has no ' . $what);
            }

            $this->assertMatchesRegularExpression(
                '/\bOpen\b/i',
                $cells[3],
                $id . ' is in a register of risks that are open and not remediated; a row that is closed belongs somewhere else',
            );
        }
    }

    public function test_every_pointer_that_names_a_document_leads_to_one_that_is_there(): void
    {
        $missing = [];

        foreach ($this->registerRows() as $id => $cells) {
            foreach ($this->documentsNamedIn(text: $cells[4] . ' ' . $cells[2]) as $named) {
                if (!is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $named) && !is_file($this->repositoryRoot() . '/' . $named)) {
                    $missing[] = $id . ' points at ' . $named;
                }
            }
        }

        $this->assertSame([], $missing, "A pointer that leads nowhere is the same as no pointer:\n  " . implode("\n  ", $missing));
    }

    public function test_the_register_still_refuses_to_let_anything_claim_safety_while_a_risk_is_open(): void
    {
        $text = $this->contentsOf(document: self::REGISTER);

        $this->assertStringContainsString('not remediated', $text, 'the register must say the risks are not remediated');
        $this->assertStringContainsString(
            'claims the system is secure while they stay open',
            $text,
            'the sentence that stops a document or a pull request calling the system secure has gone',
        );
    }

    /**
     * Every document under docs/gcc that a reader gets to from the hub by following links, with the document that led to each.
     *
     * @return array<string, string> document => the document that linked it (the hub itself maps to '')
     */
    private function documentsReachableFromTheHub(): array
    {
        $reached = [self::HUB => ''];
        $queue = [self::HUB];

        while ($queue !== []) {
            $document = array_shift($queue);

            foreach ($this->linksIn(document: $document) as $link) {
                if (!array_key_exists($link, $reached)) {
                    $reached[$link] = $document;
                    $queue[] = $link;
                }
            }
        }

        return $reached;
    }

    /**
     * The documents under docs/gcc that a Markdown link in this document points at, as paths relative to docs/gcc. A link out of the
     * directory, to a heading, or to a URL is not a document of this hub and is left out.
     *
     * @return list<string>
     */
    private function linksIn(string $document): array
    {
        $directory = trim(dirname($document), '.');
        $links = [];

        if (preg_match_all('/\]\(([^)\s#]+)/', $this->contentsOf(document: $document), $matches) === 0) {
            return [];
        }

        foreach ($matches[1] as $target) {
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $target) === 1) {
                continue;
            }

            $path = $this->normalise(path: ($directory === '' ? '' : $directory . '/') . $target);
            if ($path !== null && is_file($this->repositoryRoot() . '/' . self::DOCS . '/' . $path)) {
                $links[] = $path;
            }
        }

        return array_values(array_unique($links));
    }

    /** The path with `.` and `..` resolved, or null when it climbs out of docs/gcc and so is not a document of this hub. */
    private function normalise(string $path): ?string
    {
        $parts = [];

        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part !== '..') {
                $parts[] = $part;

                continue;
            }
            if ($parts === []) {
                return null;
            }
            array_pop($parts);
        }

        return $parts === [] ? null : implode('/', $parts);
    }

    /**
     * The rows of the register's table, by risk id.
     *
     * @return array<string, list<string>>
     */
    private function registerRows(): array
    {
        $rows = [];

        foreach (explode("\n", $this->contentsOf(document: self::REGISTER)) as $line) {
            if (preg_match('/^\|\s*(DR-\d+)\s*\|/', $line, $match) !== 1) {
                continue;
            }

            $cells = array_map('trim', explode('|', trim($line, "| \t")));
            $rows[$match[1]] = array_values($cells);
        }

        $this->assertNotEmpty($rows, 'no DR row was read out of the register, so everything below means nothing');

        return $rows;
    }

    /**
     * The document names a piece of text points at: a Markdown link target or a bare `NAME.md` in backticks or in prose.
     *
     * @return list<string>
     */
    private function documentsNamedIn(string $text): array
    {
        preg_match_all('#[A-Za-z0-9_./-]+\.md#', $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    private function contentsOf(string $document): string
    {
        $path = $this->repositoryRoot() . '/' . self::DOCS . '/' . $document;
        $this->assertFileExists($path, $document . ' is not under ' . self::DOCS);

        return (string) file_get_contents($path);
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
