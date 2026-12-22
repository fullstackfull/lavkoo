<?php

namespace Tests\Support;

/**
 * The register of the reviews and its six packs, as short as the scripts that read them allow, for a throwaway repository.
 */
trait WritesAReviewRegister
{
    private const NOBODY_NAMED = 'nobody named';

    private const REVIEWS = ['R1', 'R2', 'R3', 'R4', 'R5', 'R6'];

    /**
     * The register with the people named for some reviews, and `$tail` behind its table.
     *
     * @param array<string, string> $named review => the text of its "Named reviewer" cell
     * @return array<string, string>
     */
    private function registerNaming(array $named = [], string $tail = ''): array
    {
        $rows = array_map(
            static fn (string $review): string => "| [{$review}](reviews/{$review}.md) | the review {$review} | "
                . ($named[$review] ?? self::NOBODY_NAMED) . " | not requested | none recorded |\n",
            self::REVIEWS,
        );

        return ['docs/gcc/REVIEW_GATES.md' => "# The register\n\n| # | Review | Named reviewer | Requested | Outcome |\n|---|---|---|---|---|\n"
            . implode('', $rows) . $tail];
    }

    /**
     * A pack whose outcome table holds these rows above the empty one the next outcome goes into.
     *
     * @return array<string, string>
     */
    private function packSaying(string $review, string $rows = '', string $about = ''): array
    {
        return ["docs/gcc/reviews/{$review}.md" => "# {$review}\n\n{$about}\n\n## Outcome (written by the reviewer)\n\n"
            . "| Reviewer | Date | Head read | Outcome | Link |\n|---|---|---|---|---|\n{$rows}| | | | | |\n"];
    }

    /** @return array<string, string> */
    private function sixEmptyPacks(): array
    {
        return array_merge(...array_map(fn (string $review): array => $this->packSaying(review: $review), self::REVIEWS));
    }

    private function outcome(string $reviewer, string $head, string $decision = 'approved', string $day = '2026-12-02'): string
    {
        return "| {$reviewer} | {$day} | `" . substr($head, 0, 8) . "` | {$decision} | link |\n";
    }
}
