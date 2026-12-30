<?php

namespace App\Console\Commands;

use App\Services\Payments\GatewayStatementCheck;
use App\Services\Payments\GatewayStatementFile;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Console\Command;

/**
 * Compares a gateway's settlement statement with the payments this shop recorded (D2-16).
 *
 * READ-ONLY and nothing about that is provisional: the comparison reports, and a person decides. A
 * command that settled what it found would be settling on the strength of a file somebody put on a disk,
 * which is not the evidence the recovery sweep settles on (the gateway's own API answer, under its own
 * switch).
 *
 * What the file has to look like is said by {@see GatewayStatementFile}.
 */
class CheckGatewayStatement extends Command
{
    protected $signature = 'payments:check-statement
                            {gateway : The gateway key, as addon_settings spells it (paymob_accept, fatoorah, ...)}
                            {file : A CSV of the gateway settlement lines}';

    protected $description = 'Compare a gateway statement with recorded payments, per company and currency (writes nothing)';

    public function handle(GatewayStatementCheck $check, StorefrontCurrency $currencies): int
    {
        $gateway = (string) $this->argument('gateway');
        $file = (string) $this->argument('file');

        if (!is_file($file) || !is_readable($file)) {
            $this->error("Cannot read {$file}.");

            return self::FAILURE;
        }

        if (filesize($file) > GatewayStatementFile::MOST_KILOBYTES * 1024) {
            $this->error(sprintf('%s is larger than %d MB, which is not a settlement statement.', $file, GatewayStatementFile::MOST_KILOBYTES / 1024));

            return self::FAILURE;
        }

        $lines = GatewayStatementFile::read(file: $file);

        if ($lines === null) {
            $this->error('The header names no reference, amount or currency column. Looked for: '
                . implode('; ', array_map(static fn (string $field, array $names): string => $field . ' = ' . implode('/', $names), array_keys(GatewayStatementFile::COLUMNS), GatewayStatementFile::COLUMNS)));

            return self::FAILURE;
        }

        $found = $check->compare(gateway: $gateway, statement: $lines);

        $this->line(sprintf('%d statement line(s) read from %s.', count($lines), $file));

        $this->table(
            ['company', 'market', 'currency', 'lines', 'statement', 'recorded', 'difference', 'matched'],
            array_map(function (array $row) use ($currencies): array {
                $decimals = $currencies->decimalsOf($row['currency'] === '' ? 'USD' : $row['currency']);
                $major = static fn (int $minor): string => number_format($minor / (10 ** $decimals), $decimals, '.', '');

                return [
                    $row['company'],
                    $row['market'] ?? '-',
                    $row['currency'],
                    $row['lines'],
                    $major($row['statement_minor']),
                    $major($row['recorded_minor']),
                    $major($row['statement_minor'] - $row['recorded_minor']),
                    $row['matched'],
                ];
            }, $found['per_market']),
        );

        foreach ([
            'not_read' => 'The amount is not clear, so the line was not compared',
            'in_the_statement_only' => 'The gateway took money this shop has no settled payment for',
            'recorded_only' => 'Settled here and in no line of the statement',
            'amount_differs' => 'The same reference for two different amounts',
            'currency_differs' => 'The same reference in two different currencies',
        ] as $key => $heading) {
            if ($found[$key] === []) {
                continue;
            }

            $this->newLine();
            $this->warn(sprintf('%s (%d):', $heading, count($found[$key])));
            $this->table(array_keys($found[$key][0]), array_map('array_values', $found[$key]));
        }

        $this->newLine();
        $this->info('Nothing was written. A payment is settled by the recovery sweep or by a gateway confirmation, never by a statement.');

        return self::SUCCESS;
    }
}
