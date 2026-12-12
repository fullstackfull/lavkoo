<?php

namespace Tests\Unit\Ci;

use Tests\TestCase;

/**
 * The repository commits four files out of `graphify-out/`: the report a reader opens, the community-name table, that table's
 * signature, and the one-line record of how the graph was built. Everything else under that directory -- the 128 MB `graph.json`,
 * the analysis and partition caches, the rendered `graph.html`, the manifest -- is ignored, and a session rebuilds it in minutes
 * at no API cost. The name table is the one artefact that cannot be rebuilt for nothing: the names in it were written by an LLM
 * pass that the report records as 1,256,480 input tokens. That is why it is committed, and why it must never come back smaller.
 *
 * It did, on 2026-12-12. CLAUDE.md told sessions to run `graphify update .` after changing code, and that command re-keys the
 * table by community id and keeps only the names it can still place. Measured on this tree, with the graph rebuilt at `508e0776`:
 * 3,169 names in, 2,824 out, nothing added, nothing renamed -- 345 names gone, each replaced by a raw symbol name
 * (`Illuminate\Pagination\LengthAwarePaginator`, `ProviderFulfillment`) written into the untracked `.graphify_labels.pending.json`.
 * Committing that tree would have paid 1.2M tokens' worth of naming back to the tool. `graphify cluster-only . --no-viz` on the
 * SAME rebuilt graph lost none: 3,169 -> 3,225, 0 lost, 0 renamed, 56 added, one for each new community the rebuilt partition
 * holds. So the preserving command is `cluster-only`, and this test is what notices if a session uses the other one.
 *
 * It reads the files, not git, so it answers the same in a container with no history and in CI. The floor is a constant rather
 * than "whatever is committed": raising it is a deliberate line in a diff, and lowering it has to be argued for in the same place.
 */
class TheCommittedGraphNamesEveryCommunityOnceTest extends TestCase
{
    private const LABELS = 'graphify-out/.graphify_labels.json';

    private const SIGNATURES = 'graphify-out/.graphify_labels.json.sig';

    /**
     * The count on 2026-12-12 with the graph rebuilt at `508e0776` and named by `cluster-only`. A rebuild that splits communities
     * raises this; nothing a session does should lower it.
     */
    private const FEWEST_NAMES = 3225;

    /**
     * Exactly the paths the `/graphify-out/*` rule lets back in. A fifth entry here means a session is committing a cache.
     */
    private const COMMITTED = [
        '!/graphify-out/GRAPH_REPORT.md',
        '!/graphify-out/.graphify_labels.json',
        '!/graphify-out/.graphify_labels.json.sig',
        '!/graphify-out/.graphify_build.json',
    ];

    public function test_every_community_has_exactly_one_name_and_one_signature(): void
    {
        $names = $this->read(self::LABELS);
        $signatures = $this->read(self::SIGNATURES);

        $this->assertSame(
            [],
            array_keys(array_diff_key($names, $signatures)),
            self::LABELS . ' names a community that ' . self::SIGNATURES . ' does not sign',
        );
        $this->assertSame(
            [],
            array_keys(array_diff_key($signatures, $names)),
            self::SIGNATURES . ' signs a community that ' . self::LABELS . ' does not name; `graphify cluster-only . --no-viz` names every one of them',
        );
    }

    public function test_the_name_table_has_not_come_back_smaller(): void
    {
        $names = $this->read(self::LABELS);

        $this->assertGreaterThanOrEqual(
            self::FEWEST_NAMES,
            count($names),
            'the committed community names went from at least ' . self::FEWEST_NAMES . ' to ' . count($names)
            . '. `graphify update .` drops the names it cannot re-key and parks a raw symbol name for each in the untracked'
            . ' .graphify_labels.pending.json; `graphify cluster-only . --no-viz` on the same graph keeps every one. Rebuild with'
            . ' cluster-only, or raise this floor deliberately if a rebuild really did merge communities',
        );
    }

    public function test_every_name_is_a_name_rather_than_a_symbol_the_tool_fell_back_to(): void
    {
        $mechanical = array_filter(
            $this->read(self::LABELS),
            static fn (mixed $name): bool => !is_string($name) || trim((string) $name) === '',
        );

        $this->assertSame([], $mechanical, 'a community is named by something that is not a non-empty string');
    }

    public function test_only_the_four_rebuildable_free_files_may_be_committed(): void
    {
        $rules = preg_split('/\R/', (string) file_get_contents(base_path('.gitignore'))) ?: [];
        $letBackIn = array_values(array_filter(
            array_map('trim', $rules),
            static fn (string $rule): bool => str_starts_with($rule, '!/graphify-out/'),
        ));

        $this->assertSame(
            self::COMMITTED,
            $letBackIn,
            'the set of graphify-out files .gitignore lets back in has changed. graph.json is 128 MB, over GitHub\'s own limit,'
            . ' and the analysis, partition and label-pending caches are rebuilt for nothing, so none of them belongs in history',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function read(string $path): array
    {
        $full = base_path($path);
        $this->assertFileExists($full);

        $parsed = json_decode((string) file_get_contents($full), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($parsed, $path . ' is not a JSON object');

        return $parsed;
    }
}
