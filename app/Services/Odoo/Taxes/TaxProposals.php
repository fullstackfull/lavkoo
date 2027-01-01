<?php

namespace App\Services\Odoo\Taxes;

use App\Enums\Odoo\TaxRuleState;
use App\Models\OdooTaxRule;
use Illuminate\Support\Facades\DB;

/**
 * The register of what was found in official sources: leads, and the rules that follow from them. All of it is data, all of it is "being checked", and
 * bringing it in switches nothing on. A row that is there already is refreshed; a rule of a company is never touched.
 */
class TaxProposals
{
    /** The page itself was opened and read by a person. */
    public const READ = 'read';

    /** Only what a search said of the page. */
    public const SEEN_IN_A_SEARCH = 'seen_in_a_search';

    private const FILE = 'data/odoo/tax-proposals.json';

    /** @return int how many proposals the register holds */
    public function bringIn(): int
    {
        $proposals = $this->read()['rules'];
        DB::transaction(static function () use ($proposals): void {
            foreach ($proposals as $proposal) {
                OdooTaxRule::query()->updateOrCreate(
                    ['legal_entity_id' => OdooTaxRule::REGISTER, 'country' => $proposal['country'], 'code' => $proposal['code'], 'version' => 1],
                    ['state' => TaxRuleState::Proposed->value, 'is_on' => false, 'approved_at' => null, 'approved_by' => null]
                        + array_diff_key($proposal, ['country' => null, 'code' => null]),
                );
            }
        });

        return count($proposals);
    }

    /** @return list<array<string, string|null>> what was found about a country, by topic */
    public function leadsOf(string $country): array
    {
        return array_values(array_filter($this->read()['leads'], static fn (array $lead): bool => $lead['country'] === $country));
    }

    /** @return list<string> the countries the register knows anything of */
    public function countries(): array
    {
        return array_values(array_unique(array_column($this->read()['leads'], 'country')));
    }

    /** @return array{looked_on: string, leads: list<array<string, string|null>>, rules: list<array<string, mixed>>} */
    private function read(): array
    {
        return json_decode((string) file_get_contents(resource_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }
}
