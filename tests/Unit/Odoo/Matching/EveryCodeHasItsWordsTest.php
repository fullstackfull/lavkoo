<?php

namespace Tests\Unit\Odoo\Matching;

use App\Enums\Odoo\Matching\Aspect;
use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\Matching\ProposalKind;
use App\Enums\Odoo\Matching\ProposalState;
use App\Enums\Odoo\Matching\ReadState;
use App\Enums\Odoo\MatchState;
use App\Services\Odoo\Matching\CaseBook;
use App\Services\Odoo\Matching\EventComparison;
use App\Services\Odoo\Matching\MatchingBoard;
use App\Services\Odoo\Matching\MatchingScopes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The centre keeps codes and builds the key of their words in one place. This holds every code it can keep against every language. */
class EveryCodeHasItsWordsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return ['ae' => ['ae'], 'bd' => ['bd'], 'en' => ['en'], 'es' => ['es'], 'in' => ['in'], 'ks' => ['ks'], 'sa' => ['sa']];
    }

    #[DataProvider('languages')]
    public function testEveryCodeIsSaidInEveryLanguage(string $language): void
    {
        $words = require self::ROOT . "resources/lang/$language/new-messages.php";
        $missing = [];
        foreach ($this->codes() as $group => $codes) {
            foreach ($codes as $code) {
                trim((string) ($words["odoo_matching_{$group}_$code"] ?? '')) !== '' || $missing[] = "odoo_matching_{$group}_$code";
            }
        }
        $this->assertSame([], $missing);
    }

    public function testTheReasonsAreReadOutOfTheComparison(): void
    {
        $this->assertGreaterThan(44, count($this->codes()['reason']));
    }

    /** @return array<string, list<string>> */
    private function codes(): array
    {
        $values = static fn (array $cases): array => array_column($cases, 'value');
        $file = file_get_contents(self::ROOT . 'app/Services/Odoo/Matching/MatchingFile.php');
        preg_match("/HEADINGS = \[(.*?)\];/s", $file, $headings);

        return [
            'state' => $values(MatchState::cases()), 'column' => [...$values(Aspect::cases()), ...$this->quoted($headings[1])], 'read' => $values(ReadState::cases()), 'case' => $values(CaseState::cases()),
            'asked' => $values(ProposalKind::cases()), 'answer' => $values(ProposalState::cases()), 'why' => CaseBook::REASONS, 'shown' => MatchingBoard::SHOWN, 'order' => MatchingBoard::ORDERS, 'switch' => MatchingScopes::SWITCHES,
            'step' => [...array_map(static fn (string $kind): string => "asked_$kind", $values(ProposalKind::cases())), ...array_map(static fn (ProposalState $state): string => "answered_{$state->value}", array_filter(ProposalState::cases(), static fn (ProposalState $state): bool => $state !== ProposalState::Asked)), 'opened', 'settled', 'opened_again', 'moved', 'cannot_be_seen', 'described', 'explained', 'handed_over', 'frozen', 'came_late', 'switched'],
            'side' => ['shop', 'channel', 'gateway', 'carrier', 'supplier', 'bank', 'odoo'], 'month' => ['frozen', 'asked', 'approved', 'replaced'],
            'line' => ['costs_that_came_other_than_estimated'], 'figure' => [...EventComparison::MONEY_PARTS, ...EventComparison::TAXES, ...EventComparison::QUANTITIES], 'reason' => $this->reasons(),
        ];
    }

    /** The reasons are written where they are found, as the second word of a pair after a state or as a word of their own. @return list<string> */
    private function reasons(): array
    {
        $found = [];
        foreach (['EventComparison', 'RecordShares', 'ItemBook', 'MatchingRuns'] as $class) {
            // How a side was read has a reason of its own, which no page shows as the reason of a difference.
            $code = preg_replace('/new SideRead\(.*/', '', file_get_contents(self::ROOT . "app/Services/Odoo/Matching/$class.php"));
            preg_match_all("/(?:MatchState::\w+,|notApplicable\(|reason:|(?:ReadState::\w+|default) =>|reason' =>|isOverdue\(\) \?|\?|\s:)\s*'([a-z]+(?:_[a-z]+)+|agrees|overdue)'/", $code, $words);
            $found = [...$found, ...$words[1]];
        }

        return array_values(array_unique([...$found, 'another_company', 'another_document', 'another_unit', 'another_product', 'another_tax_class', 'another_party']));
    }

    /** @return list<string> */
    private function quoted(string $code): array
    {
        preg_match_all("/'([a-z_]+)'/", $code, $words);

        return $words[1];
    }
}
