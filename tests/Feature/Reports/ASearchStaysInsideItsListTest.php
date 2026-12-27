<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\TransactionReportController as AdminTransactionReport;
use App\Http\Controllers\Vendor\TransactionReportController as VendorTransactionReport;
use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * What a person types into a search narrows the list they are looking at. An "or" that is not held in brackets of its own does the opposite:
 * it takes the list out of the shop, the status or the customer it was asked for.
 */
class ASearchStaysInsideItsListTest extends TestCase
{
    private const SHOP = 31;

    private const ANOTHER_SHOP = 32;

    /** An "or" that is one of several of its own group, whose brackets are around the whole of them. */
    private const HELD_BY_THE_GROUP_AROUND_IT = [
        'app/Http/Controllers/Web/UserWalletController.php' => 4,
        'app/Repositories/CustomerRepository.php' => 2,
        'app/Repositories/ProductRepository.php' => 1,
        'app/Repositories/RestockProductRepository.php' => 1,
        'app/Repositories/ReviewRepository.php' => 1,
        'app/Repositories/WithdrawRequestRepository.php' => 1,
    ];

    public function test_a_shop_that_searches_its_transactions_is_shown_its_own(): void
    {
        $this->sales();
        $this->actingAs(Seller::findOrFail(self::SHOP), 'seller');

        $this->assertSame([1001], $this->orders(app(VendorTransactionReport::class)->order_transaction_table_data_filter($this->asks('100'))));
    }

    public function test_a_search_of_the_operator_finds_what_was_typed_and_keeps_the_filters(): void
    {
        $this->sales();
        $report = app(AdminTransactionReport::class);

        $this->assertSame([1002], $this->orders($report->order_transaction_table_data_filter($this->asks('1002'))));
        $this->assertSame([1001], $this->orders($report->order_transaction_table_data_filter($this->asks('100', ['seller_id' => self::SHOP]))));
    }

    public function test_no_condition_that_is_added_only_sometimes_opens_the_list_with_an_or(): void
    {
        $found = [];
        foreach (['app', 'Modules'] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($folder), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || !str_contains($source = file_get_contents($file->getPathname()), 'orWhere')) {
                    continue;
                }
                $open = $this->opensWithAnOr($source);
                if ($open > 0) {
                    $found[substr($file->getPathname(), strlen(base_path()) + 1)] = $open;
                }
            }
        }
        ksort($found);

        $this->assertSame(self::HELD_BY_THE_GROUP_AROUND_IT, $found, 'Put the conditions of the search into where(function ($query) { ... }).');
    }

    /** How many `when(..., function (...) { ... })` of a source say `->orWhere...(` in their own body and not in brackets inside it. */
    private function opensWithAnOr(string $source): int
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $count = 0;
        foreach ($tokens as $at => $token) {
            if ($token->text !== 'when' || ($tokens[$at + 1]->text ?? '') !== '(') {
                continue;
            }
            [$depth, $isInTheBody, $says] = [0, false, false];
            for ($next = $at + 1; isset($tokens[$next]); $next++) {
                $text = $tokens[$next]->text;
                if ($text === '{' && $depth === 1) {
                    $isInTheBody = true;
                }
                $says = $says || ($isInTheBody && $depth === 1 && str_starts_with($text, 'orWhere'));
                $depth += (int) in_array($text, ['(', '['], true) - (int) in_array($text, [')', ']'], true);
                if ($depth === 0) {
                    break;
                }
            }
            $count += (int) $says;
        }

        return $count;
    }

    /** @return list<int> */
    private function orders(Builder $transactions): array
    {
        return $transactions->without(['seller.shop', 'customer', 'order.deliveryMan', 'order', 'orderDetails'])->orderBy('order_id')->pluck('order_id')->map(intval(...))->all();
    }

    private function asks(string $search, array $also = []): Request
    {
        return Request::create('/', 'GET', ['search' => $search, 'date_type' => 'this_year'] + $also);
    }

    private function sales(): void
    {
        $this->freezeTime();
        foreach (['orders', 'order_transactions', 'sellers'] as $table) {
            Schema::dropIfExists($table);
            $this->beforeApplicationDestroyed(static fn () => Schema::dropIfExists($table));
        }
        Schema::create('orders', static fn (Blueprint $table) => $table->id());
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => self::SHOP]);
        foreach ([1001 => self::SHOP, 1002 => self::ANOTHER_SHOP] as $order => $shop) {
            DB::table('orders')->insert(['id' => $order]);
            DB::table('order_transactions')->insert(['order_id' => $order, 'seller_id' => $shop, 'seller_is' => 'seller', 'status' => 'disburse', 'transaction_id' => "T{$order}", 'created_at' => now()]);
        }
    }
}
