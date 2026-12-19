<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A test that reads a `json` column may not assert the whole decoded object with `assertSame`.
 *
 * ## The mechanism, and why it is invisible on two of the three engines
 *
 * MySQL 8's native `json` type does not store the text it was given: it stores a parsed document, and when it hands the
 * object back it orders the keys **by key length first, then bytewise**. So `{"method_name":"Bank transfer","iban":"SA03..."}`
 * comes back with `iban` (4 characters) before `method_name` (11), whatever order the writer used. `assertSame` on two
 * arrays is order-sensitive -- it is `===`, and for arrays `===` compares key order -- so an assertion that names the keys
 * in the order the application wrote them fails on MySQL 8 and nowhere else:
 *
 *   - **MariaDB 10.11** declares a `json` column as `longtext ... CHECK (json_valid(...))`. The text is stored verbatim and
 *     comes back in the written order, so this cannot be reproduced on the engine this container runs.
 *   - **SQLite** has no `json` type at all; the column is TEXT and the order is the written one.
 *   - **MySQL 8** is the only engine that reorders, and it is in CI on seven jobs.
 *
 * ## Why this is a guard and not two edits
 *
 * It has gone red twice, both times on work of this programme's own:
 *
 *  1. **2026-12-14, card #309.** A setup guide was asserted in the order the writer used, and the MySQL 8 jobs of
 *     `a5b103c9` were the only instrument that could see it. It was found by chance: a job can fail before its run is
 *     cancelled, and that run was cancelled by the next push.
 *  2. **2026-12-15, card #316.** `WithdrawBoundaryCharacterizationTest` asserted `withdrawal_method_fields` the same way.
 *     Card #310's json pass had just converted that fixture from `text` to `->json()`, which is what made a passing
 *     assertion start to fail; the rule was already written in
 *     `InlineTablesDoNotDivergeFurtherFromProductionTest`'s docblock, and writing it there did not sweep the tree for the
 *     tests that were already doing the forbidden thing. Three jobs failed on that one assertion, again inside runs the
 *     next push cancelled, so it surfaced only through the queued webhook events.
 *
 *  3. **2026-12-19, card #423.** Not an assertion this time, and that is the point: `ContractFixturesTest` compares the
 *     whole of an answer as TEXT against a committed fixture, and the platform admin API's audit trail handed a stored
 *     `context` -- a `json` column -- straight into that answer. So the server's own bytes differed by engine, and the
 *     byte-exact fixture could not be true of both. It was fixed where it belonged, in the answer rather than in the
 *     test: `PlatformAuditLogReader` now sorts the context through `PlatformAdminAuditChain::keysSortedAtEveryDepth`,
 *     the same canonicalisation the line's hash was already taken over, and `AuditLogsTest` pins it by storing one line
 *     in the order MySQL would give back and another in the writer's, and asserting one answer.
 *
 * A rule in a docblock is read by whoever opens that file. This is the same rule where a scanner can apply it.
 *
 * ## What to write instead
 *
 * The house convention is `assertEquals` with the reason given, and it was already in the tree two files away from the
 * second red -- `TorodCityMappingServiceTest` and `TorodCityResolutionTest` both carry
 * `'MySQL keeps the keys of a JSON column in its own order'`. `assertEquals` compares an array's keys and values and not
 * their order, so it still fails on a missing key, an extra key or a wrong value: nothing is given up but the ordering,
 * which no engine promises. Naming the keys one at a time (`json_decode(...)['name_en']`) is equally fine, and so is
 * sorting both sides.
 *
 * ## What this scanner reads, and what it cannot
 *
 * One line at a time: an `assertSame` whose first argument is an array literal with **two or more** string keys and whose
 * line also contains `json_decode`. A single-key array is left alone, because one key has no order to get wrong. An
 * assertion split over several lines is NOT read, and neither is one that compares a json_encoded string rather than a
 * decoded array -- both are stated here rather than implied, so the next reader knows the edge this does not cover. The
 * second of those edges is how the third red above got through, and it is also a reminder that a test is not the only
 * place an order can be wrong: an ANSWER that passes a stored json object on to a client is engine-dependent too, and no
 * scanner here reads production code. Where one does, canonicalise it there, as the audit trail's reader now does.
 *
 * It also cannot tell, from one line, whether the decoded text came from a database column or from somewhere else, so
 * what does not come from an engine is named below with its reason rather than left to the reader to re-derive. There is
 * one such line on this tree, and its order is not incidental: a JWT's header is part of what the signature covers.
 */
class NoTestAssertsAWholeJsonObjectInAWrittenOrderTest extends TestCase
{
    /** An `assertSame` of an array literal against a decoded json document, on one line. */
    private const ORDER_SENSITIVE = '/assertSame\(\s*\[[^]]*=>[^]]*\].*json_decode/';

    /** A `'key' =>` entry of an array literal. */
    private const A_STRING_KEY = "/'[^']*'\s*=>/";

    /**
     * Lines that carry the shape over a document no engine ever ordered, each with the reason it stays as it is.
     *
     * @var array<string, string> path:line => why the written order is the right thing to assert
     */
    private const NOT_A_DOCUMENT_AN_ENGINE_RETURNED = [
        'tests/Feature/SalesChannels/NoonConnectionTest.php:93' => "a JWT header this test base64-decodes from the token the"
            . " code under test signed. The signature covers those bytes, so the written order is the thing being asserted"
            . " and no database returned it.",
    ];

    public function test_no_test_asserts_a_whole_decoded_json_object_with_assert_same(): void
    {
        $found = [];
        foreach ($this->testFiles() as $file) {
            foreach (file($this->root() . '/' . $file) as $number => $line) {
                $at = $file . ':' . ($number + 1);
                if ($this->assertsAWholeObjectInOrder($line) && !array_key_exists($at, self::NOT_A_DOCUMENT_AN_ENGINE_RETURNED)) {
                    $found[] = $at . '  ' . trim($line);
                }
            }
        }

        $this->assertSame([], $found, count($found) . ' assertion(s) compare a whole decoded json object with `assertSame`, whose'
            . ' arrays are order-sensitive, where MySQL 8 returns a json object\'s keys ordered by key length then bytewise. Use'
            . ' `assertEquals` with the reason `MySQL keeps the keys of a JSON column in its own order`, or name the keys one at a'
            . ' time. This cannot be reproduced on MariaDB or SQLite:' . PHP_EOL . implode(PHP_EOL, $found));
    }

    public function test_the_scanner_reads_the_shape_that_went_red_twice(): void
    {
        $this->assertTrue($this->assertsAWholeObjectInOrder(
            "\$this->assertSame(['method_name' => 'Bank transfer', 'iban' => 'SA03'], json_decode(\$row->withdrawal_method_fields, true));"
        ), 'the line of card #316');
        $this->assertTrue($this->assertsAWholeObjectInOrder(
            "\$this->assertSame(['a' => 1, 'bb' => 2], json_decode(\$row->settings, true));"
        ), 'the same shape with short keys');
    }

    public function test_the_scanner_leaves_alone_what_has_no_order_to_get_wrong(): void
    {
        $this->assertFalse($this->assertsAWholeObjectInOrder(
            "\$this->assertSame(['mode' => 'off'], json_decode(\$audit->before, true));"
        ), 'one key cannot be out of order');
        $this->assertFalse($this->assertsAWholeObjectInOrder(
            "\$this->assertEquals(['a' => 1, 'bb' => 2], json_decode(\$row->after, true), 'MySQL keeps the keys of a JSON column in its own order');"
        ), 'the convention itself');
        $this->assertFalse($this->assertsAWholeObjectInOrder(
            "\$this->assertSame('Jeddah', json_decode(\$audit->before, true)['name_en']);"
        ), 'one key named at a time');
        $this->assertFalse($this->assertsAWholeObjectInOrder(
            "\$this->assertSame(['method_name' => 'Bank transfer', 'iban' => 'SA03'], \$response->json());"
        ), 'a response body is PHP order, not an engine\'s');
    }

    public function test_every_named_line_still_exists_and_still_carries_the_shape(): void
    {
        foreach (self::NOT_A_DOCUMENT_AN_ENGINE_RETURNED as $at => $why) {
            [$file, $number] = explode(':', $at);
            $lines = @file($this->root() . '/' . $file);
            $this->assertIsArray($lines, "{$at} names a file that is not in the tree");
            $this->assertTrue($this->assertsAWholeObjectInOrder($lines[(int) $number - 1] ?? ''),
                "{$at} no longer carries the shape, so its exemption is dead and belongs out of the list. Its reason read: {$why}");
        }
    }

    private function assertsAWholeObjectInOrder(string $line): bool
    {
        if (preg_match(self::ORDER_SENSITIVE, $line) !== 1) {
            return false;
        }

        preg_match('/assertSame\(\s*(\[[^]]*\])/', $line, $literal);

        return preg_match_all(self::A_STRING_KEY, $literal[1] ?? '') > 1;
    }

    /** @return list<string> every test and test-case file of the suite, as a path from the root */
    private function testFiles(): array
    {
        $files = [];
        $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root() . '/tests', \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $file) {
            $isATest = str_ends_with((string) $file, 'Test.php') || str_ends_with((string) $file, 'TestCase.php');
            if ($file->isFile() && $isATest && (string) $file !== __FILE__) {
                $files[] = str_replace($this->root() . '/', '', (string) $file);
            }
        }
        sort($files);

        return $files;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
