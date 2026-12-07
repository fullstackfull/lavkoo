<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOperationResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionClass;
use Tests\Support\BuildsBnplSchema;
use Tests\TestCase;

/**
 * Every refusal code this module can write fits the column it is written to, and comes back out of the database whole.
 *
 * This was a real defect, and it is the kind SQLite cannot report. `last_error_code` was declared `string(..., 32)` on both
 * buy-now-pay-later tables while the module's codes are sentences in snake_case -- the longest,
 * `an_authorisation_can_only_be_given_up_before_anything_is_captured`, is 65 characters. On SQLite, which keeps whatever length
 * it is given, every test passed. On MySQL 8 and MariaDB 11.4.2 the value was silently cut at 32, so
 * `the_authorised_amount_is_not_the_one_requested` and `the_authorised_currency_is_not_the_one_requested` both came back as
 * different truncations of themselves and seven cases failed; under `STRICT_TRANS_TABLES` the insert throws instead, which
 * means a refusal path failing while recording why it refused.
 *
 * So two questions are asked, and the second is the one that would have caught it:
 *
 *  1. **statically**, that every code the module declares is no longer than the column the migration declares -- both read
 *     from the source, so neither number is copied here and a longer code added tomorrow fails this test rather than a
 *     payment;
 *  2. **through the database**, that the longest code written to a row comes back identical. On SQLite that passes by
 *     construction and asserts nothing; on a real engine it is the measurement. It is left in both places on purpose: a guard
 *     that only runs on one engine is a guard somebody deletes when the other engine is the one they have.
 *
 * The static half over-collects rather than under-collects: it takes every string constant the module's classes declare, so
 * `BnplMode::OFF` is in the set as well as the refusals. Over-collecting can only make the test stricter, never weaker. The
 * limit that follows is named rather than hidden: a constant holding a long string that is NOT written to this column -- a
 * configuration path, an index name -- would ask for a wider column than anything needs. None does today.
 */
class BnplRefusalCodesFitTheirColumnTest extends TestCase
{
    use BuildsBnplSchema;

    /** The two tables that carry a refusal code, and the migration each is declared in. */
    private const COLUMN_IS_DECLARED_IN = [
        'bnpl_payment_attempts' => '2027_02_10_100000_create_bnpl_payment_attempts_table.php',
        'bnpl_attempt_operations' => '2027_02_10_100100_create_bnpl_attempt_operations_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBnplSchema();
        config(['gcc.payments.bnpl.mode' => BnplMode::PREPARED]);
    }

    public function test_no_refusal_code_is_longer_than_the_column_it_is_written_to(): void
    {
        $codes = $this->everyCodeTheModuleDeclares();
        $this->assertNotEmpty($codes, 'no code was collected, so this test is measuring nothing');

        foreach (self::COLUMN_IS_DECLARED_IN as $table => $migration) {
            $width = $this->declaredWidthOf(migration: $migration);
            $this->assertNotNull($width, $table . ": the migration declares no last_error_code, so this test cannot read a width");

            $tooLong = array_values(array_filter($codes, fn (string $code): bool => strlen($code) > $width));
            sort($tooLong);

            $this->assertSame([], $tooLong, sprintf(
                "%s.last_error_code is %d characters and these codes do not fit it. A real engine truncates them or throws, "
                . "and SQLite reports neither. Widen the column in %s:\n - %s",
                $table,
                $width,
                $migration,
                implode("\n - ", array_map(fn (string $c): string => $c . ' (' . strlen($c) . ')', $tooLong)),
            ));
        }
    }

    /**
     * The longest code there is, written to a row and read back off the database.
     *
     * On SQLite this cannot fail; on MySQL and MariaDB it is what caught the defect. The assertion is deliberately on the
     * value and not on the length: a truncation and a correct write differ by their content, and comparing lengths would pass
     * for a row the engine had silently padded.
     */
    public function test_the_longest_code_comes_back_out_of_the_database_whole(): void
    {
        $codes = $this->everyCodeTheModuleDeclares();
        usort($codes, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $longest = $codes[0];

        $this->assertGreaterThan(32, strlen($longest), 'the longest code is now short enough that this test no longer '
            . 'measures the failure it was written for: it was 65 characters against a column of 32');

        $attempt = BnplPaymentAttempt::query()->create([
            'provider' => 'tabby',
            'payment_request_id' => (string) Str::uuid(),
            'external_identifier' => (string) Str::uuid(),
            'storefront_country' => 'KW',
            'requested_amount' => '10.234',
            'requested_currency' => 'KWD',
            'status' => AttemptStatus::Created->value,
            'mode' => 'test',
            'last_error_code' => $longest,
        ]);

        $this->assertSame($longest, DB::table('bnpl_payment_attempts')->where('id', $attempt->id)->value('last_error_code'));
    }

    /**
     * Every string constant the module's own classes declare.
     *
     * Read by reflection rather than by scanning text, so a constant that moves between classes is still found, and the
     * literals the authorisation check returns in place of a constant are collected beside them.
     *
     * @return list<string>
     */
    private function everyCodeTheModuleDeclares(): array
    {
        $codes = [];

        foreach (glob(dirname(__DIR__, 4) . '/app/Services/Payments/Bnpl/*.php') ?: [] as $file) {
            $class = 'App\\Services\\Payments\\Bnpl\\' . basename($file, '.php');

            if (!class_exists($class)) {
                continue;
            }

            foreach ((new ReflectionClass($class))->getConstants() as $value) {
                if (is_string($value)) {
                    $codes[] = $value;
                }
            }

            // The authorisation mismatch reasons are returned as literals where a constant would be read once and never
            // again; they are written to the same column, so they belong in the same measurement.
            preg_match_all("/return '([a-z][a-z0-9_]*)';/", (string) file_get_contents($file), $found);
            $codes = array_merge($codes, $found[1]);
        }

        return array_values(array_unique($codes));
    }

    /** The width the migration itself declares for `last_error_code`, read out of its source. */
    private function declaredWidthOf(string $migration): ?int
    {
        $source = (string) file_get_contents(database_path('migrations/' . $migration));

        return preg_match("/string\('last_error_code', *(\d+)\)/", $source, $found) === 1 ? (int) $found[1] : null;
    }
}
