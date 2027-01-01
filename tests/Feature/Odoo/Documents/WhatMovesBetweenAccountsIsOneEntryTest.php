<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentState;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Services\Odoo\Documents\Choices\DocumentChoices;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Entries\Accounts;
use App\Services\Odoo\Documents\Entries\MarketOfACurrency;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\Support\WritesDuesOfAShop;
use Tests\Support\WritesEntriesOfAShop;
use Tests\TestCase;

class WhatMovesBetweenAccountsIsOneEntryTest extends TestCase
{
    use BuildsOdooDocuments;
    use WritesDuesOfAShop;
    use WritesEntriesOfAShop;

    private const ENTRIES = [
        DocumentWrites::CREATE_RIDER_CASH, DocumentWrites::POST_RIDER_CASH, DocumentWrites::CREATE_RIDER_EARNING, DocumentWrites::POST_RIDER_EARNING,
        DocumentWrites::CREATE_GIFT, DocumentWrites::POST_GIFT, DocumentWrites::CREATE_POINTS, DocumentWrites::POST_POINTS,
    ];

    /** @var array<string, int> made-up numbers of accounts */
    private array $number = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->buildTheBooksOfDues();
        $this->marketsSellIn(['SA' => 'SAR', 'KW' => 'KWD']);
        $this->setting(OdooDomain::Payments, DocumentChoices::ENTRY_JOURNAL, 40);
        foreach (Accounts::ALL as $place => $account) {
            $this->setting(OdooDomain::Payments, "account.{$account}", $this->number[$account] = 500 + $place);
        }
    }

    public function test_with_every_switch_off_nothing_is_sent_and_nothing_is_written_down(): void
    {
        $this->everythingHappens();

        $this->look();

        $this->assertSame([], $this->odoo->calls === [] ? [] : $this->odoo->writes());
        $this->assertSame(0, OdooDocument::query()->count());
    }

    public function test_cash_a_rider_hands_over_moves_from_the_rider_to_the_box_once(): void
    {
        $this->open(...self::ENTRIES);
        $this->byARider(id: 1, type: 'cash_in_hand', amount: '310.5');
        $this->byARider(id: 2, type: 'cash_in_hand', amount: '99', as: ['user_type' => 'seller']);
        $this->odoo->nextWrites = ['lost_after', 'lost_after'];

        $this->look(times: 10);

        $entry = $this->theOnly('account.move', 'entry');
        $this->assertSame(['posted', 40, '310.5'], [$entry['state'], $entry['journal_id'], (string) $entry['amount_total']]);
        $this->assertMoved(from: Accounts::RIDER_CASH, to: Accounts::CASH_BOX, amount: '310.5', entry: $entry);
        $this->assertSame(['account.move.create', 'account.move.action_post'], $this->odoo->writes());
    }

    public function test_what_nobody_chose_waits_and_goes_on_by_itself_once_it_is_chosen(): void
    {
        $this->open(...self::ENTRIES);
        $this->everythingHappens();
        $this->setting(OdooDomain::Payments, 'account.' . Accounts::CASH_BOX, null);

        $this->look();

        $this->assertSame([], $this->odoo->writes());
        $this->assertEqualsCanonicalizing(
            ['riders', 'riders', 'gifts', 'points', 'points', 'points', Accounts::CASH_BOX],
            OdooDocument::query()->whereIn('reason', [DocumentWaits::CHOICE_NOT_MADE, DocumentWaits::ACCOUNT_NOT_SET])->pluck('reason_about')->all(),
        );

        $this->choose(points: DocumentChoices::WHEN_EARNED, gifts: DocumentChoices::MARKETING, riders: DocumentChoices::SERVICE);
        $this->setting(OdooDomain::Payments, DocumentChoices::POINT_WORTH, '0.05');
        $this->setting(OdooDomain::Payments, 'account.' . Accounts::CASH_BOX, 500);
        $this->travel(1)->days();
        $this->look(times: 2);

        $this->assertSame([], OdooDocument::query()->whereNotNull('reason')->pluck('reason')->all());
        $this->assertCount(7, $this->odoo->records['account.move']);
    }

    public function test_riders_are_a_service_with_a_cost_and_a_payout_or_a_wage_that_is_booked_elsewhere(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(riders: DocumentChoices::SERVICE);
        $this->byARider(id: 1, type: 'deliveryman_charge', amount: '15');
        $this->paidToARider(id: 3, amount: '12.25');
        $this->paidToARider(id: 4, amount: '50', approved: 0);

        $this->look();

        $this->assertMoved(from: Accounts::OWED_TO_RIDERS, to: Accounts::RIDER_COST, amount: '15');
        $this->assertMoved(from: Accounts::RIDER_BANK, to: Accounts::OWED_TO_RIDERS, amount: '12.25');
        $this->assertCount(2, $this->odoo->records['account.move']);

        $this->choose(riders: DocumentChoices::WAGE);
        $this->byARider(id: 5, type: 'deliveryman_charge', amount: '20');
        $this->look();
        $this->assertCount(2, $this->odoo->records['account.move']);
    }

    public function test_the_rider_of_a_seller_is_paid_by_the_seller(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(riders: DocumentChoices::SERVICE);
        $this->byARider(id: 1, type: 'deliveryman_charge', amount: '15', shopOfTheRider: 8);
        $this->paidToARider(id: 3, amount: '12');

        $this->look();

        $this->assertSame(0, OdooDocument::query()->count());
    }

    public function test_a_gift_is_a_cost_or_a_discount_and_a_credit_by_hand_is_neither(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(gifts: DocumentChoices::MARKETING);
        $this->inAWallet(id: 1, as: ['credit' => 200, 'admin_bonus' => 10]);
        $this->inAWallet(id: 2, as: ['credit' => 25, 'transaction_type' => 'add_fund_by_admin']);
        $this->inAWallet(id: 3, as: ['credit' => 30, 'transaction_type' => 'add_fund_by_admin']);
        DB::table('referral_reward_grants')->insert(['id' => 1, 'wallet_transaction_id' => 3, 'created_at' => now()]);

        $this->look();

        $this->assertMoved(from: Accounts::WALLETS, to: Accounts::MARKETING_COST, amount: '10');
        $this->assertMoved(from: Accounts::WALLETS, to: Accounts::MARKETING_COST, amount: '30');
        $this->assertCount(2, $this->odoo->records['account.move']);

        $this->choose(gifts: DocumentChoices::DISCOUNT);
        $this->inAWallet(id: 4, as: ['credit' => 100, 'admin_bonus' => 7]);
        $this->look();
        $this->assertMoved(from: Accounts::WALLETS, to: Accounts::DISCOUNTS_GIVEN, amount: '7');
    }

    public function test_points_are_owed_when_they_are_earned_at_what_one_is_worth(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(points: DocumentChoices::WHEN_EARNED);
        $this->setting(OdooDomain::Payments, DocumentChoices::POINT_WORTH, '0.05');
        $this->points(id: 1, earned: 110);
        $this->points(id: 2, takenBack: 33);
        $this->inAWallet(id: 1, as: ['credit' => '2.5', 'transaction_type' => 'loyalty_point']);

        $this->look();

        $this->assertMoved(from: Accounts::POINTS_OWED, to: Accounts::DISCOUNTS_GIVEN, amount: '5.5');
        $this->assertMoved(from: Accounts::DISCOUNTS_GIVEN, to: Accounts::POINTS_OWED, amount: '1.65');
        $this->assertMoved(from: Accounts::WALLETS, to: Accounts::POINTS_OWED, amount: '2.5');
    }

    public function test_points_are_a_discount_when_they_are_used_and_nothing_before(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(points: DocumentChoices::WHEN_USED);
        $this->points(id: 1, earned: 110);
        $this->inAWallet(id: 1, as: ['credit' => '2.5', 'transaction_type' => 'loyalty_point']);

        $this->look();

        $this->assertMoved(from: Accounts::WALLETS, to: Accounts::DISCOUNTS_GIVEN, amount: '2.5', entry: $this->theOnly('account.move', 'entry'));
    }

    public function test_three_decimals_are_kept(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(points: DocumentChoices::WHEN_EARNED);
        $this->setting(OdooDomain::Payments, DocumentChoices::POINT_WORTH, '0.005');
        $this->odoo->decimals = 3;
        $this->points(id: 1, earned: 247, as: ['storefront_country' => 'KW']);
        $this->setScopeTo('KW');

        $this->look();

        $entry = $this->theOnly('account.move', 'entry');
        $this->assertSame(2, $entry['currency_id']);
        $this->assertMoved(from: Accounts::POINTS_OWED, to: Accounts::DISCOUNTS_GIVEN, amount: '1.235', entry: $entry);
    }

    public function test_a_row_of_another_company_or_of_no_known_country_moves_nothing_here(): void
    {
        $this->open(...self::ENTRIES);
        $this->choose(gifts: DocumentChoices::MARKETING);
        $this->inAWallet(id: 1, as: ['admin_bonus' => 10, 'legal_entity_id' => 2]);
        $this->byARider(id: 1, type: 'cash_in_hand', amount: '50', as: ['currency_code' => 'KWD']);

        $this->look();

        $this->assertSame([], $this->odoo->calls === [] ? [] : $this->odoo->writes());
    }

    public function test_a_currency_names_a_country_only_where_one_country_sells_in_it(): void
    {
        $this->assertSame('KW', app(MarketOfACurrency::class)->of('KWD'));
        $this->assertNull(app(MarketOfACurrency::class)->of('USD'));

        $this->marketsSellIn(['SA' => 'SAR', 'AE' => 'SAR']);
        $this->assertNull(app(MarketOfACurrency::class)->of('SAR'));
    }

    private function everythingHappens(): void
    {
        $this->byARider(id: 1, type: 'cash_in_hand', amount: '310.5');
        $this->byARider(id: 2, type: 'deliveryman_charge', amount: '15');
        $this->paidToARider(id: 3, amount: '12');
        $this->inAWallet(id: 1, as: ['credit' => 200, 'admin_bonus' => 10]);
        $this->inAWallet(id: 2, as: ['credit' => '2.5', 'transaction_type' => 'loyalty_point']);
        $this->points(id: 1, earned: 110);
        $this->points(id: 2, takenBack: 33);
    }

    private function choose(string ...$answers): void
    {
        foreach ($answers as $question => $answer) {
            $this->setting(DocumentChoices::DOMAIN_OF[$question], $question, $answer);
        }
    }

    private function setScopeTo(string $country): void
    {
        DB::table('odoo_scopes')->where('id', $this->scope->id)->update(['storefront_country' => $country]);
    }

    /** One entry of these two lines and no other. @param ?array<string, mixed> $entry */
    private function assertMoved(string $from, string $to, string $amount, ?array $entry = null): void
    {
        $lines = static fn (array $entry): array => array_map(static fn (array $line): array => [$line[2]['account_id'], (float) $line[2]['amount_currency']], $entry['line_ids']);
        $expected = [[$this->number[$to], (float) $amount], [$this->number[$from], -(float) $amount]];
        $found = array_filter($entry === null ? $this->odoo->records['account.move'] : [$entry], static fn (array $one): bool => $lines($one) === $expected);

        $this->assertCount(1, $found, json_encode(array_map($lines, $this->odoo->records['account.move'] ?? [])));
        $this->assertSame('posted', reset($found)['state']);
    }
}
