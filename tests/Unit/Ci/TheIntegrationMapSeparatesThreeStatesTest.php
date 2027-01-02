<?php

namespace Tests\Unit\Ci;

use App\Enums\SalesChannels\SalesChannel;
use App\Services\Payments\PaymentGatewayCatalog;
use Tests\TestCase;

/**
 * `docs/gcc/INTEGRATION_MAP.md` keeps three states apart for every integration: the code here, the old pull request, production (`h:715`).
 *
 * The page once said that no noon account could be made and that nothing put a cost into Odoo's queue, long after both had been built, and it
 * had a dash where the old pull requests of three integrations belonged. So the list of integrations is taken from the code, and a cell is
 * checked for what it claims.
 */
class TheIntegrationMapSeparatesThreeStatesTest extends TestCase
{
    private const MAP = 'docs/gcc/INTEGRATION_MAP.md';

    /** What the code names an integration by, where the map uses the provider's own name. */
    private const NAMED_ON_THE_MAP = [
        'torod_point' => 'Torod Point',
        'm5azn' => 'M5AZN',
        'amazon' => 'Amazon',
        'trendyol' => 'Trendyol',
        'noon' => 'noon',
        'odoo' => 'Odoo',
        'oto' => 'OTO', 'bosta' => 'Bosta', 'flextock' => 'Flextock', 'aramex' => 'Aramex', 'mylerz' => 'Mylerz',
        'oto' => 'OTO',
        'aramex' => 'Aramex',
        'mylerz' => 'Mylerz',
        'bosta' => 'Bosta',
        'flextock' => 'Flextock',
    ];

    /** The old pull requests `DECISIONS.md` names, by the integration each was for. */
    private const OLD_PULL_REQUESTS = ['MyFatoorah' => '#10', 'Amazon' => '#12', 'Trendyol' => '#13', 'noon' => '#14', 'Odoo' => '#15'];

    public function test_every_integration_the_code_knows_is_on_the_map(): void
    {
        $rows = $this->rows();
        $page = $this->contentsOf(self::MAP);

        $known = [
            ...array_keys((array) config('fulfillment.providers')),
            ...array_map(static fn (SalesChannel $channel): string => $channel->value, SalesChannel::connectable()),
            'odoo',
        ];
        foreach ($known as $code) {
            $name = self::NAMED_ON_THE_MAP[$code] ?? $code;
            $this->assertArrayHasKey($name, $rows, $code . ' is in the code and has no row on the map.');
        }

        foreach (array_keys(PaymentGatewayCatalog::startRoutes()) as $gateway) {
            $this->assertStringContainsString('`' . $gateway . '`', $page, 'the gateway ' . $gateway . ' can take a payment and is not on the map.');
        }
    }

    public function test_the_three_states_have_a_column_each_and_none_is_empty(): void
    {
        $rows = $this->rows();
        $this->assertGreaterThanOrEqual(18, count($rows));

        foreach ($rows as $name => $row) {
            foreach (['Classification', 'Code in this repository', 'Legacy PR', 'Production'] as $column) {
                $this->assertArrayHasKey($column, $row, $name . ' stands in a table without the column ' . $column . '.');
                $this->assertMatchesRegularExpression('/\pL/u', $row[$column], $name . ': "' . $column . '" says nothing.');
            }
        }
    }

    public function test_production_is_unknown_until_somebody_reads_it_and_dates_it(): void
    {
        foreach ($this->rows() as $name => $row) {
            $this->assertMatchesRegularExpression(
                '/^UNKNOWN$|read .*20\d\d-\d\d-\d\d/',
                $row['Production'],
                $name . ': production is claimed without a dated reading of the server.',
            );
        }
    }

    public function test_an_old_pull_request_the_decisions_name_is_on_its_integrations_row(): void
    {
        $decisions = $this->contentsOf('docs/gcc/DECISIONS.md');
        $rows = $this->rows();

        foreach (self::OLD_PULL_REQUESTS as $name => $number) {
            $this->assertMatchesRegularExpression('/' . $number . ' \(' . $name . '\)/i', $decisions, 'the decisions no longer name ' . $number . ' for ' . $name . '.');
            $this->assertStringContainsString($number, $rows[$name]['Legacy PR'], $name . ': its old pull request is not on its row.');
        }
    }

    public function test_every_path_and_contract_a_row_cites_is_in_the_tree(): void
    {
        foreach ($this->rows() as $name => $row) {
            preg_match_all('#`((?:app|config|tests|routes|database|Modules)/[^`]+)`#', $row['Code in this repository'], $cited);
            $this->assertNotEmpty($cited[1], $name . ' cites no code.');
            foreach ($cited[1] as $path) {
                $this->assertFileExists(base_path($path), $name . ' cites a path that is not there.');
            }
        }
    }

    public function test_what_a_marketplace_is_said_to_implement_is_what_its_connector_implements(): void
    {
        foreach (SalesChannel::connectable() as $channel) {
            $code = $this->rows()[self::NAMED_ON_THE_MAP[$channel->value]]['Code in this repository'];
            $contracts = array_map('class_basename', class_implements('App\\Services\\SalesChannels\\' . $channel->name . '\\' . $channel->name . 'Connector'));

            foreach (preg_split('/(?=\*\*Not built)|(?=Implements )/', $code) as $sentence) {
                preg_match_all('/`((?:Reads|Publishes|Confirms|Creates|Resolves)\w+)`/', $sentence, $named);
                foreach ($named[1] as $contract) {
                    str_starts_with($sentence, '**Not built')
                        ? $this->assertNotContains($contract, $contracts, $channel->value . ' has ' . $contract . ', which the map calls unbuilt.')
                        : $this->assertContains($contract, $contracts, $channel->value . ' has no ' . $contract . ', which the map says it has.');
                }
            }
        }
    }

    /** @return array<string, array<string, string>> the cells of every integration, by its name and then by the column's heading */
    private function rows(): array
    {
        $rows = $columns = [];
        foreach (explode("\n", $this->contentsOf(self::MAP)) as $line) {
            if (!str_starts_with($line, '|')) {
                $columns = [];

                continue;
            }
            $cells = array_map('trim', explode('|', trim($line, '| ')));
            if ($columns === []) {
                $columns = $cells;

                continue;
            }
            $row = count($cells) === count($columns) ? array_combine($columns, $cells) : [];
            if (preg_match('/^\*\*(.+)\*\*$/', $row['Integration'] ?? '', $name) === 1) {
                $rows[$name[1]] = $row;
            }
        }

        return $rows;
    }

    private function contentsOf(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }
}
