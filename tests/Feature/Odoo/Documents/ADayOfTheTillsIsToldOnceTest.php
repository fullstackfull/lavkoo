<?php

namespace Tests\Feature\Odoo\Documents;

use App\Enums\Odoo\DocumentKind;
use App\Enums\Odoo\OdooDomain;
use App\Models\OdooDocument;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\DocumentWrites;
use App\Services\Odoo\Documents\Matching\TillDaysToMatch;
use App\Services\Odoo\Documents\Orders\OrdersOfAScope;
use App\Services\Odoo\Documents\Tills\RecordsTillDays;
use App\Services\Odoo\Documents\Tills\TicketsOfADay;
use App\Services\Odoo\Engine\TellingRun;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsOdooDocuments;
use Tests\TestCase;

class ADayOfTheTillsIsToldOnceTest extends TestCase
{
    use BuildsOdooDocuments;

    private const TILLS = [DocumentWrites::CREATE_TILL_INVOICE, DocumentWrites::POST_TILL_INVOICE, DocumentWrites::CREATE_PAYMENT, DocumentWrites::POST_PAYMENT, DocumentWrites::MATCH_PAYMENT];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildOdooDocuments();
        $this->taxedAt('10');
        $this->setting(OdooDomain::Invoicing, 'tills', OrdersOfAScope::BY_THE_SESSION);
        $this->setting(OdooDomain::Payments, 'journal.card', 26);
        $this->ticket(id: 101, net: 100, with: 'cash', at: '2026-06-15 09:00:00');
        $this->ticket(id: 102, net: 50, with: 'card', at: '2026-06-15 12:00:00');
        $this->ticket(id: 103, net: 30, with: 'cash', at: '2026-06-15 18:00:00');
        $this->travelTo('2026-06-15 20:00:00');
    }

    public function test_a_day_that_is_not_over_and_a_switch_that_is_off_send_nothing(): void
    {
        $this->look();
        $this->travelTo('2026-06-16 08:00:00');
        $this->look();

        $this->assertSame([], $this->odoo->writes());
        $this->assertSame(0, OdooDocument::query()->count());
    }

    public function test_the_tickets_of_a_day_are_one_invoice_and_one_payment_for_each_way(): void
    {
        $this->open(...self::TILLS, ...[DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE]);
        $this->travelTo('2026-06-16 08:00:00');
        $this->odoo->nextWrites = array_fill(0, 4, 'lost_after');

        $this->look(times: 10);

        $invoice = $this->theOnly('account.move');
        $this->assertSame(['posted', 60, '2026-06-15', '2026-06-15.SAR.1'], [$invoice['state'], $invoice['partner_id'], $invoice['invoice_date'], $invoice['invoice_origin']]);
        $this->assertMoney('198', $invoice['amount_total']);
        $this->assertMoney('18', $invoice['amount_tax']);
        $this->assertMoney('0', $invoice['amount_residual']);
        $this->assertSame([[25, 143.0], [26, 55.0]], collect($this->odoo->records['account.payment'])->map(static fn (array $one): array => [$one['journal_id'], (float) $one['amount']])->sort()->values()->all());
        $this->assertSame([101, 102, 103], OdooDocument::query()->where('kind', DocumentKind::TillTicket)->orderBy('order_id')->pluck('order_id')->all());
        $this->assertSame(0, OdooDocument::query()->whereNotNull('reason')->count());
    }

    public function test_the_same_day_and_currency_in_another_market_is_another_day(): void
    {
        $emirates = $this->openOdooScope(account: $this->account, companyId: 2, country: 'AE', legalEntityId: 2);
        $this->open(...self::TILLS);
        $this->setUpBooksOf($emirates);
        $this->travelTo('2026-06-16 08:00:00');
        $this->look();
        $this->ticket(id: 104, net: 10, with: 'cash', at: '2026-06-15 12:00:00');
        DB::table('orders')->where('id', 104)->update(['storefront_country' => 'AE', 'legal_entity_id' => 2]);
        $this->look();

        $days = OdooEvent::query()->where('name', RecordsTillDays::CLOSED)->orderBy('id')->get(['scope_id', 'state', 'reason']);
        $this->assertSame([[$this->scope->id, null], [$emirates->id, null]], $days->map(static fn (OdooEvent $day): array => [$day->scope_id, $day->reason])->all());
    }

    public function test_a_ticket_that_arrives_after_its_day_was_told_goes_into_a_next_part(): void
    {
        $this->open(...self::TILLS);
        $this->travelTo('2026-06-16 08:00:00');
        $this->look(times: 3);
        $this->ticket(id: 104, net: 10, with: 'cash', at: '2026-06-15 19:00:00');

        $this->look(times: 3);

        $this->assertSame(['2026-06-15.SAR.1' => 198.0, '2026-06-15.SAR.2' => 11.0], collect($this->odoo->records['account.move'])->where('move_type', 'out_invoice')
            ->mapWithKeys(static fn (array $move): array => [$move['invoice_origin'] => (float) $move['amount_total']])->all());
    }

    public function test_midnight_is_midnight_in_the_market(): void
    {
        config(['gcc.storefronts.countries.AE.timezone' => 'Asia/Dubai']);
        // By the clock of this server, in Dhaka: half past eleven in Riyadh and half past midnight in Dubai.
        $this->ticket(id: 105, net: 70, with: 'cash', at: '2026-06-16 02:30:00');
        $this->ticket(id: 106, net: 70, with: 'cash', at: '2026-06-16 02:30:00');
        DB::table('orders')->where('id', 106)->update(['storefront_country' => 'AE']);
        $days = app(TicketsOfADay::class);

        $this->assertSame([[101, 102, 103, 105], [], [106]], [
            $days->idsOf(country: 'SA', legalEntityId: 1, day: '2026-06-15', currency: 'SAR'),
            $days->idsOf(country: 'AE', legalEntityId: 1, day: '2026-06-15', currency: 'SAR'),
            $days->idsOf(country: 'AE', legalEntityId: 1, day: '2026-06-16', currency: 'SAR'),
        ]);
        $this->travelTo('2026-06-16 08:00:00');
        $this->assertSame(['SA 2026-06-15'], $days->closedSince(moment: now()->subDay())->map(static fn (object $of): string => "{$of->country} {$of->day}")->all());
    }

    public function test_goods_of_one_ticket_that_came_back_are_a_note_to_the_invoice_of_the_day(): void
    {
        $this->open(...self::TILLS, ...[DocumentWrites::CREATE_CREDIT_NOTE, DocumentWrites::POST_CREDIT_NOTE, DocumentWrites::CREATE_REFUND, DocumentWrites::POST_REFUND, DocumentWrites::MATCH_REFUND]);
        // Given back before the day was told: it waits, and goes on by itself.
        $this->givenBack(id: 7, order: 101, line: 1010, amount: '55', on: '2026-06-15 19:00:00');
        $this->tell(order: 101);
        $this->assertSame(DocumentWaits::INVOICE_NOT_POSTED, OdooDocument::query()->where('kind', DocumentKind::CreditNote)->sole()->reason);
        $this->travelTo('2026-06-16 08:00:00');

        $this->look(times: 4);

        $note = $this->theOnly('account.move', 'out_refund');
        $this->assertSame([$this->theOnly('account.move')['id'], 60, 'posted'], [$note['reversed_entry_id'], $note['partner_id'], $note['state']]);
        $this->assertMoney('55', $note['amount_total']);
        $this->assertMoney('5', $note['amount_tax']);
    }

    public function test_a_ticket_changed_after_it_was_given_its_place_stops_the_day(): void
    {
        $this->open(DocumentWrites::CREATE_TILL_INVOICE);
        $this->setting(OdooDomain::Invoicing, 'sale_journal', 0);
        $this->travelTo('2026-06-16 08:00:00');
        $this->look();
        $this->setting(OdooDomain::Invoicing, 'sale_journal', 7);
        DB::table('order_details')->where('order_id', 102)->update(['price' => 40, 'tax' => 4]);
        DB::table('orders')->where('id', 102)->update(['order_amount' => 44, 'total_tax_amount' => 4, 'updated_at' => now()]);

        $this->travel(1)->days();
        $this->look();

        $this->assertSame([], $this->odoo->writes());
        $day = OdooDocument::query()->where('kind', DocumentKind::TillSession)->sole();
        $this->assertSame([DocumentWaits::EDITED_AFTER_THE_INVOICE, '102'], [$day->reason, $day->reason_about]);
    }

    public function test_a_ticket_told_in_its_day_is_never_an_invoice_of_its_own(): void
    {
        $this->open(...self::TILLS, ...[DocumentWrites::CREATE_INVOICE, DocumentWrites::POST_INVOICE]);
        $this->travelTo('2026-06-16 08:00:00');
        $this->look(times: 3);
        $this->setting(OdooDomain::Invoicing, 'tills', 'ticket');

        $this->tell(order: 101);

        $this->assertMoney('198', $this->theOnly('account.move')['amount_total']);
        $this->assertCount(2, $this->odoo->records['account.payment']);
    }

    public function test_both_sides_of_a_day_are_given_to_match(): void
    {
        $this->open(...self::TILLS);
        $this->travelTo('2026-06-16 08:00:00');
        $this->look(times: 3);

        $rows = [...app(TillDaysToMatch::class)->rows($this->scope, new MatchingPeriod(from: '2026-06-01', until: '2026-06-30', timezone: 'Asia/Riyadh'))];

        $this->assertSame([['shop', 'till_day:2026-06-15.SAR.1', 198.0], ['odoo', 'till_day:2026-06-15.SAR.1', 198.0]], array_map(static fn (MatchingRow $row): array => [$row->side, $row->event, (float) $row->amount], $rows));
        $this->assertCount(2, [...app(TillDaysToMatch::class)->rowsOf($this->scope, new LocalRef(type: 'order', id: '102'))]);
    }

    private function ticket(int $id, int $net, string $with, string $at): void
    {
        $this->sold(lines: [['price' => $net, 'tax' => $net / 10, 'created_at' => $at]], id: $id, as: [
            'order_amount' => $net * 1.1, 'total_tax_amount' => $net / 10, 'order_type' => 'POS', 'payment_method' => $with, 'customer_id' => 0, 'created_at' => $at, 'updated_at' => now(),
        ]);
    }

    private function look(int $times = 1): void
    {
        for ($time = 0; $time < $times; $time++) {
            $this->artisan('odoo:note-money')->assertSuccessful();
            app(TellingRun::class)->run();
            $this->travel(11)->minutes();
        }
    }
}
