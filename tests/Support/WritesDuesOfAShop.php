<?php

namespace Tests\Support;

use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;

/** What a shop owes its sellers and creators, and money put into a wallet, as the shop writes them. */
trait WritesDuesOfAShop
{
    /** @var list<string> */
    private array $migrationsOfDues = [
        '2027_05_07_100000_draw_settlements_on_a_calendar_and_invoice_the_commission.php',
        '2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php',
    ];

    protected function buildTheBooksOfDues(): void
    {
        foreach ($this->migrationsOfDues as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
    }

    protected function look(int $times = 1): void
    {
        for ($time = 0; $time < $times; $time++) {
            $this->artisan('odoo:note-money')->assertSuccessful();
            app(TellingRun::class)->run();
            $this->travel(11)->minutes();
        }
    }

    protected function commissionInvoice(string $net, string $tax): void
    {
        DB::table('legal_entity_commission_invoices')->insert([
            'series_key' => 'S', 'number' => 1, 'settlement_id' => 3, 'settlement_reference' => 'SET-3', 'seller_id' => 8, 'seller_is' => 'seller', 'legal_entity_id' => 1, 'formatted' => 'S-C000001',
            'currency' => 'SAR', 'charged' => 0, 'given_back' => 0, 'net_amount' => $net, 'tax_percent' => 10, 'tax_amount' => $tax, 'total_amount' => (float) $net + (float) $tax,
            'issuer' => '{}', 'recipient' => '{}', 'allocated_at' => now(),
        ]);
    }

    protected function statement(string $toPay, string $status, int $company = 1, string $paidOn = ''): void
    {
        DB::table('profile_statements')->insert([
            'reference' => 'CR-1', 'profile_id' => 9, 'legal_entity_id' => $company, 'currency' => 'SAR', 'after_entry_id' => 0, 'until_entry_id' => 1, 'to_pay' => $toPay, 'status' => $status,
            'approved_at' => now(), 'paid_on' => $status === 'paid' ? ($paidOn ?: now()->toDateString()) : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function payout(int $id, string $amount, string $status = 'paid'): void
    {
        // The ledger believes the label of a payout where the seller has sold in that money.
        DB::table('order_item_commissions')->insert(['seller_id' => 8, 'seller_is' => 'seller', 'currency' => 'SAR']);
        DB::table('vendor_ledger_entries')->insert([
            'id' => $id, 'seller_id' => 8, 'seller_is' => 'seller', 'entry_type' => 'payout', 'debit' => $amount, 'credit' => 0, 'status' => $status, 'currency' => 'SAR', 'legal_entity_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function topUp(string $amount, int $customer = 5): void
    {
        DB::table('payment_requests')->insert(['id' => 'top-1', 'payment_amount' => $amount, 'currency_code' => 'SAR', 'payment_method' => 'myfatoorah', 'is_paid' => 1]);
        DB::table('wallet_transactions')->insert(['id' => 40, 'user_id' => $customer, 'transaction_type' => 'add_fund', 'credit' => $amount, 'admin_bonus' => 10, 'legal_entity_id' => 1, 'storefront_country' => 'SA']);
        DB::table('wallet_top_ups')->insert(['payment_request_id' => 'top-1', 'user_id' => $customer, 'wallet_transaction_id' => 40, 'created_at' => now()]);
    }

    /** @param list<array{0: string, 1: string, 2: string}> $rows word, credit, debit */
    protected function settlementOfASeller(array $rows): void
    {
        DB::table('order_item_commissions')->insert(['seller_id' => 8, 'seller_is' => 'seller', 'currency' => 'SAR']);
        DB::table('vendor_settlements')->insert([
            'id' => 3, 'reference' => 'SET-3', 'seller_id' => 8, 'seller_is' => 'seller', 'currency' => 'SAR', 'legal_entity_id' => 1, 'status' => 'approved', 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($rows as [$word, $credit, $debit]) {
            DB::table('vendor_ledger_entries')->insert([
                'seller_id' => 8, 'seller_is' => 'seller', 'entry_type' => $word, 'credit' => $credit, 'debit' => $debit, 'status' => 'available', 'currency' => 'SAR', 'settlement_id' => 3, 'legal_entity_id' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
