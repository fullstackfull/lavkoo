<?php

namespace Tests\Feature\Money;

use Tests\TestCase;

/**
 * Every place that still works a wallet balance out in PHP is listed here with the reason it is safe.
 *
 * `$wallet->column += $figure; $wallet->save()` is correct ONLY while the row it read is held: the statement writes a total computed
 * before the read of any other session, so without the lock the later write silently replaces the earlier one. That is the defect behind
 * the courier's withdrawal, the cash collected off a courier, the delivery credit and the settlement of a delivered order, closed one at
 * a time on this branch. What remains is this census: three screens that read under `lockForUpdate()` inside the transaction that writes,
 * and nothing else.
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

    /** Every file that works one of those columns out in PHP, and why that is safe there. */
    private const EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL = [
        'app/Http/Controllers/Admin/Vendor/VendorController.php' =>
            'the admin decision on a seller’s withdrawal: the wallet row and the request are both read with lockForUpdate() inside the transaction that writes them',
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php' =>
            'the seller API’s own filing and closing of a withdrawal: the wallet row is read with lockForUpdate() inside the transaction that writes it',
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php' =>
            'the seller app’s own filing and closing of a withdrawal: the wallet row is read with lockForUpdate() inside the transaction that writes it',
    ];

    public function test_every_place_that_writes_a_wallet_total_in_php_is_listed_with_its_reason(): void
    {
        $found = [];
        foreach ($this->applicationSources() as $path) {
            foreach (self::BALANCE_COLUMNS as $column) {
                if (preg_match('/->' . $column . '\s*(\+=|-=)/', $this->codeOf($path)) === 1) {
                    $found[] = $path;
                    break;
                }
            }
        }

        sort($found);
        $listed = array_keys(self::EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL);
        sort($listed);

        $this->assertSame(
            $listed,
            $found,
            'A place that works a wallet balance out in PHP appeared or went away. A new one has to hold the row it read for as long as '
            . 'it writes -- lockForUpdate() inside the transaction -- or add to the column in the database instead, and then be listed '
            . 'here with which of the two it does.',
        );
    }

    /** The reason given is not folklore: each listed file really does take the row lock it claims. */
    public function test_each_listed_place_holds_the_row_it_read(): void
    {
        foreach (self::EVERY_PLACE_THAT_STILL_WRITES_A_TOTAL as $path => $reason) {
            $code = $this->codeOf($path);

            $this->assertStringContainsString('lockForUpdate()', $code, $path . ' is listed as holding the row it reads');
            $this->assertStringContainsString('DB::transaction(', $code, $path . ' must write inside the transaction it locked in');
            $this->assertStringContainsString('lockForUpdate', $reason, 'the reason given for ' . $path . ' must say what makes it safe');
        }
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
        $full = base_path($path);
        $this->assertFileExists($full);

        $kept = '';
        foreach (token_get_all((string) file_get_contents($full)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $kept .= is_array($token) ? $token[1] : $token;
        }

        return $kept;
    }
}
