<?php

namespace Tests\Feature\Money;

use Tests\TestCase;

/**
 * The settlement of a delivered order is worked out in ONE place, applied in one transaction, and added rather than overwritten.
 *
 * Read from the source, because the defect this closes is not a figure a test can be shown: it is the SHAPE of the write. Two copies of
 * ~260 lines each read a wallet, worked a new total out in PHP and wrote the whole figure back, so a seventh screen or a later edit of
 * either copy would reintroduce the same lost credit with every figure still correct in isolation. What the figures do is
 * {@see TheSettlementOfADeliveryTest}, case by case, on both of the names the six screens call; what the code may not do is here.
 */
class TheSettlementIsInOnePlaceTest extends TestCase
{
    private const SERVICE = 'app/Services/Settlement/DeliverySettlement.php';

    private const DELTAS = 'app/Services/Settlement/WalletDeltas.php';

    /** The two names the six screens call, and the body each of them must now be. */
    private const THE_TWO_ENTRY_POINTS = [
        'app/Utils/OrderManager.php' => 'getWalletManageOnOrderStatusChange',
        'app/Repositories/OrderRepository.php' => 'manageWalletOnOrderStatusChange',
    ];

    /** Every screen that settles a delivery, and the entry point each reaches it through. */
    private const EVERY_SCREEN_THAT_SETTLES = [
        'app/Http/Controllers/Admin/Order/OrderController.php' => 'manageWalletOnOrderStatusChange',
        'app/Http/Controllers/Vendor/Order/OrderController.php' => 'manageWalletOnOrderStatusChange',
        'app/Http/Controllers/RestAPI/v2/seller/OrderController.php' => 'getWalletManageOnOrderStatusChange',
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php' => 'getWalletManageOnOrderStatusChange',
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => 'getWalletManageOnOrderStatusChange',
    ];

    public function test_every_screen_that_settles_a_delivery_reaches_the_one_settlement(): void
    {
        foreach (self::EVERY_SCREEN_THAT_SETTLES as $path => $entryPoint) {
            $this->assertStringContainsString(
                $entryPoint . '(',
                $this->codeOf($path),
                $path . ' settles a delivery and must do it through ' . $entryPoint . '()',
            );
        }
    }

    public function test_neither_entry_point_works_a_wallet_figure_out_for_itself(): void
    {
        foreach (self::THE_TWO_ENTRY_POINTS as $path => $method) {
            $body = $this->bodyOf($path, $method);

            $this->assertStringContainsString('DeliverySettlement::class)->settle(', $body, $method . ' must hand the delivery to the one settlement');
            $this->assertDoesNotMatchRegularExpression('/\+=|-=/', $body, $method . ' may not work a total out itself');
            $this->assertStringNotContainsString('->save()', $body, $method . ' may not write a wallet itself');
            $this->assertStringNotContainsString('admin_wallets', $body, $method . ' may not name a wallet table');
            $this->assertStringNotContainsString('seller_wallets', $body, $method . ' may not name a wallet table');
        }
    }

    public function test_the_settlement_adds_and_never_assigns_a_wallet_total(): void
    {
        $service = $this->codeOf(self::SERVICE);

        $this->assertDoesNotMatchRegularExpression(
            '/\$(wallet|platform|shop)\w*->\w+ \+=/',
            $service,
            'a total worked out in PHP from an unheld read is the defect this closes',
        );
        $this->assertDoesNotMatchRegularExpression(
            '/(adminWallet|sellerWallet|admin_wallets|seller_wallets)[^\n]*->update\(/',
            $service,
            'a wallet figure may only be applied as an addition, through WalletDeltas',
        );
        $this->assertStringContainsString('->applyTo(', $service, 'the gathered deltas are what is applied');
    }

    public function test_the_deltas_are_applied_as_one_addition_per_row(): void
    {
        $deltas = $this->codeOf(self::DELTAS);

        $this->assertStringContainsString('incrementEach(', $deltas, 'column = column + ? is the one form two sessions can both apply');
        $this->assertStringNotContainsString('->first()', $deltas, 'the deltas may not read the row they add to');
    }

    public function test_the_whole_settlement_is_one_transaction(): void
    {
        $service = $this->codeOf(self::SERVICE);

        $this->assertStringContainsString('DB::transaction(', $service);
        $this->assertSame(
            1,
            preg_match_all('/DB::transaction\(/', $service),
            'one transaction, so a delivery that fails halfway leaves no credit without its record',
        );
    }

    /** It is handed an order and who delivered it, and nothing else: a settlement may not depend on which screen asked for it. */
    public function test_the_settlement_never_reads_a_request(): void
    {
        $service = $this->codeOf(self::SERVICE);

        $this->assertStringNotContainsString('$request', $service);
        $this->assertStringNotContainsString('auth(', $service);
        $this->assertStringNotContainsString('session(', $service);
    }

    /** The expense rows a delivery files were the two records the copies had drifted apart over, so one place writes them. */
    public function test_the_expense_a_delivery_files_is_written_in_one_place(): void
    {
        $writers = [];
        foreach ($this->applicationSources() as $path) {
            if (str_contains($this->codeOf($path), "'transaction_type' => 'expense'")) {
                $writers[] = $path;
            }
        }

        $this->assertSame([self::SERVICE], $writers, 'the coupon, the referral discount and the free delivery a shop bears are recorded in one place');
    }

    /** @return list<string> */
    private function applicationSources(): array
    {
        $paths = [];
        $directory = new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($directory) as $file) {
            if ($file->getExtension() === 'php') {
                $paths[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }
        sort($paths);

        return $paths;
    }

    /**
     * The code of a file with its comments taken out.
     *
     * Every claim here is about what the code DOES, and the docblocks of this change quote the very statements it forbids -- a census
     * that read them would report the explanation as the defect.
     */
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

    /** The source of one method, brace by brace, so a claim about it is not a claim about the file around it. */
    private function bodyOf(string $path, string $method): string
    {
        $lines = explode("\n", $this->codeOf($path));
        $start = null;
        foreach ($lines as $index => $line) {
            if (str_contains($line, 'function ' . $method . '(')) {
                $start = $index;
                break;
            }
        }
        $this->assertNotNull($start, $method . ' is not declared in ' . $path);

        $depth = 0;
        $opened = false;
        $body = [];
        for ($index = $start; $index < count($lines); $index++) {
            $body[] = $lines[$index];
            $depth += substr_count($lines[$index], '{') - substr_count($lines[$index], '}');
            $opened = $opened || str_contains($lines[$index], '{');
            if ($opened && $depth === 0) {
                break;
            }
        }

        return implode("\n", $body);
    }
}
