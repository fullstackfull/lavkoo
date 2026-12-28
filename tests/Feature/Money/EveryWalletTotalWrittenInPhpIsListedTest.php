<?php

namespace Tests\Feature\Money;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\Support\MethodSource;
use Tests\TestCase;

/**
 * Every place that still works a wallet balance out in PHP is listed here with the reason it is safe.
 *
 * `$wallet->column += $figure; $wallet->save()` is correct ONLY while the row it read is held: the statement writes a total computed
 * before the read of any other session, so without the lock the later write silently replaces the earlier one. That is the defect behind
 * the courier's withdrawal, the cash collected off a courier, the delivery credit and the settlement of a delivered order, closed one at
 * a time on this branch.
 *
 * It is the arithmetic that is looked for, and not one way of writing its result back. While this looked for `+=` and `-=` alone, the refund
 * desk and both panels' return of an edited order wrote `'total_earning' => $wallet['total_earning'] - $figure` without holding anything,
 * and it said that nothing else remained. Those three add to the column in the database now. What does remain is this census: five screens
 * that hold the row inside the transaction that writes it, and two places that show the figure and write nothing.
 *
 * A new entry fails, so the next place to be written this way has to be argued for rather than appear. An entry that goes away fails too,
 * so the list cannot rot while the code moves on.
 */
class EveryWalletTotalWrittenInPhpIsListedTest extends TestCase
{
    /** The columns whose value IS a balance: a total written over one of these replaces whatever another session had added. */
    private const BALANCE_COLUMNS = [
        'total_earning', 'commission_given', 'commission_earned', 'inhouse_earning', 'delivery_charge_earned', 'total_tax_collected',
        'collected_cash', 'pending_amount', 'pending_withdraw', 'withdrawn', 'current_balance', 'cash_in_hand', 'total_withdraw',
    ];

    /** Every file that works one of those columns out in PHP and writes it, and why that is safe there. */
    private const EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL = [
        'app/Http/Controllers/Admin/Vendor/VendorController.php' =>
            'the admin decision on a seller’s withdrawal: the wallet row and the request are both read with lockForUpdate() inside the transaction that writes them',
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php' =>
            'the seller API’s own filing and closing of a withdrawal: the wallet row is read with lockForUpdate() inside the transaction that writes it',
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php' =>
            'the seller app’s own filing and closing of a withdrawal: the wallet row is read with lockForUpdate() inside the transaction that writes it',
        'app/Http/Controllers/Vendor/DashboardController.php' =>
            'the seller panel’s filing and closing of a withdrawal: the wallet row is read with getFirstWhereForUpdate() inside the transaction that writes it',
        'app/Http/Controllers/Vendor/WithdrawController.php' =>
            'the seller panel’s closing of a withdrawal from its list: the wallet row is read with getFirstWhereForUpdate() inside the transaction that writes it',
    ];

    /** Every file that works one out to show it. */
    private const EVERY_PLACE_THAT_ONLY_SHOWS_ONE = [
        'app/Http/Controllers/Admin/ReportController.php' => 'what the shops together can withdraw, on the vendor earning report',
        'app/Services/Delivery/RidersOfAShop.php' => 'what lies between a shop and each of its riders, for the shop’s own list of them',
        'app/Traits/CommonTrait.php' => 'what a courier has earned in all, for the courier’s own pages',
    ];

    /** What takes the lock: the query itself, or the repository method that is named after it. */
    private const HOLDS_THE_ROW = ['lockForUpdate()', 'getFirstWhereForUpdate('];

    public function test_every_place_that_works_a_wallet_total_out_in_php_is_listed_with_its_reason(): void
    {
        $found = [];
        foreach ($this->applicationSources() as $path) {
            foreach (self::BALANCE_COLUMNS as $column) {
                if (self::isWorkedOut(code: $this->codeOf($path), column: $column)) {
                    $found[] = $path;
                    break;
                }
            }
        }

        sort($found);
        $listed = array_keys(self::EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL + self::EVERY_PLACE_THAT_ONLY_SHOWS_ONE);
        sort($listed);

        $this->assertSame(
            $listed,
            $found,
            'A place that works a wallet balance out in PHP appeared or went away. A new one has to hold the row it read for as long as '
            . 'it writes -- lockForUpdate() inside the transaction -- and then be listed here with that, or add to the column in the '
            . 'database instead, which this does not find.',
        );
    }

    /**
     * The reason given is not folklore: each method that works a total out takes the row lock its file is listed with. It is the method that is asked: the older
     * seller API closed a withdrawal under the lock and filed one without it, in the same file.
     */
    public function test_each_method_of_a_listed_place_holds_the_row_it_read(): void
    {
        foreach (self::EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL as $path => $reason) {
            foreach ($this->methodsThatWorkOneOut($path) as $method => $code) {
                $how = array_values(array_filter(self::HOLDS_THE_ROW, static fn (string $lock): bool => str_contains($code, $lock)));
                $this->assertNotSame([], $how, "{$path}::{$method}() works a total out without holding the row it read");
                $this->assertStringContainsString('DB::transaction(', $code, "{$path}::{$method}() must write inside the transaction it locked in");
                $this->assertStringContainsString($how[0], $reason, 'the reason given for ' . $path . ' must say what makes it safe');
            }
        }
    }

    /** @return array<string, string> the code of each method of the file in which a balance is worked out, by its name */
    private function methodsThatWorkOneOut(string $path): array
    {
        $lines = file(base_path($path));
        $methods = [];
        foreach ((new ReflectionClass('App\\' . str_replace(['app/', '.php', '/'], ['', '', '\\'], $path)))->getMethods() as $method) {
            if ($method->getFileName() !== base_path($path)) {
                continue;
            }
            $code = MethodSource::withoutComments(implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1)));
            foreach (self::BALANCE_COLUMNS as $column) {
                if (self::isWorkedOut(code: $code, column: $column)) {
                    $methods[$method->getName()] = $code;
                }
            }
        }
        $this->assertNotSame([], $methods, 'no method of ' . $path . ' works a total out, so it is not to be listed');

        return $methods;
    }

    /** @return iterable<string, array{0: string, 1: bool}> */
    public static function waysToWriteOne(): iterable
    {
        yield 'added to in place' => ['$wallet->total_earning += $amount;', true];
        yield 'taken from in place' => ["\$wallet['total_earning'] -= \$amount;", true];
        yield 'in the array of an update' => ["\$repo->updateWhere(data: ['total_earning' => \$wallet['total_earning'] - \$amount]);", true];
        yield 'on the other side of the sum' => ['$total = $amount + $wallet->total_earning;', true];
        yield 'through a cast and a default' => ["\$total = ((float) (\$wallet['total_earning'] ?? 0)) + \$amount;", true];
        yield 'handed to another method' => ["\$service->data(totalEarning: \$wallet['total_earning'] - \$amount);", true];
        yield 'added by the database' => ["\$row->increment('total_earning', \$amount);", false];
        yield 'read and shown' => ["\$shown = \$wallet['total_earning'];", false];
        yield 'another column of the row' => ['$total = $wallet->total_earning_shown + $amount;', false];
    }

    #[DataProvider('waysToWriteOne')]
    public function test_the_census_sees_each_way_a_total_is_worked_out(string $code, bool $isWorkedOut): void
    {
        $this->assertSame($isWorkedOut, self::isWorkedOut(code: $code, column: 'total_earning'));
    }

    /** A total that was read, with an addition or a subtraction on either side of it. */
    private static function isWorkedOut(string $code, string $column): bool
    {
        $read = "(?:\\[['\"]{$column}['\"]\\]|->{$column}\\b)";
        $sign = '[-+](?!>)';

        return preg_match("/{$read}\s*(?:\?\?\s*0\s*)?\)*\s*{$sign}/", $code) === 1
            || preg_match("/{$sign}\s*\(*\s*(?:\(\w+\)\s*)?\\$\w+(?:->\w+|\[[^\]]+\])*?{$read}/", $code) === 1;
    }

    /** @return list<string> */
    private function applicationSources(): array
    {
        $paths = [];
        foreach (['app', 'Modules'] as $tree) {
            if (!is_dir(base_path($tree))) {
                continue;
            }
            $directory = new \RecursiveDirectoryIterator(base_path($tree), \FilesystemIterator::SKIP_DOTS);
            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                if ($file->getExtension() === 'php') {
                    $paths[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }
        sort($paths);

        return $paths;
    }

    private function codeOf(string $path): string
    {
        return MethodSource::withoutComments((string) file_get_contents(base_path($path)));
    }
}
