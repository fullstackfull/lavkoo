<?php

namespace Tests\Feature\Support;

use App\Models\SupportTicket;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Support\TicketsInNumbers;
use App\Services\Support\WhatWasSaid;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The page of a ticket: its messages by day and by turn, an answer that comes back into it, and the figures beside its list. */
class ATicketIsAnsweredWhereItIsReadTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const TICKET = 10;

    private const OF_KUWAIT = 20;

    private const STAFF = 71;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildTickets();
        $this->insertStaffEmployee(self::STAFF, ['people']);
        $this->signInAsStaff(self::STAFF);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_ticket_convs');

        parent::tearDown();
    }

    public function test_an_answer_comes_back_into_the_page_and_opens_a_closed_ticket_again(): void
    {
        DB::table('support_tickets')->update(['status' => 'close']);

        $answer = $this->post(route('admin.support-ticket.replay', self::TICKET), $this->anAnswer('We send a new one.'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame('open', $answer->json('state'));
        $this->assertStringContainsString('We send a new one.', $answer->json('chattingMessages'));
        $this->assertStringContainsString('It is broken.', $answer->json('chattingMessages'), 'The question stands above its answer.');
        $this->assertSame('open', DB::table('support_tickets')->where('id', self::TICKET)->value('status'));
    }

    public function test_what_somebody_wrote_is_text(): void
    {
        $answer = $this->post(route('admin.support-ticket.replay', self::TICKET), $this->anAnswer('<b onclick="x">bold</b>'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertStringNotContainsString('<b onclick', $answer->json('chattingMessages'));
    }

    public function test_an_empty_answer_and_one_that_is_too_long_are_refused_in_words(): void
    {
        foreach (['', str_repeat('a', 190)] as $words) {
            $this->post(route('admin.support-ticket.replay', self::TICKET), $this->anAnswer($words), ['X-Requested-With' => 'XMLHttpRequest'])->assertUnprocessable()->assertJsonStructure(['message']);
        }

        $this->assertSame(0, DB::table('support_ticket_convs')->count());
    }

    public function test_without_a_script_the_page_is_opened_again(): void
    {
        $this->from(route('admin.support-ticket.singleTicket', self::TICKET))->post(route('admin.support-ticket.replay', self::TICKET), $this->anAnswer('Here it is.'))
            ->assertRedirect(route('admin.support-ticket.singleTicket', self::TICKET));

        $this->assertSame('Here it is.', DB::table('support_ticket_convs')->value('admin_message'));
    }

    public function test_messages_stand_by_day_and_by_turn(): void
    {
        foreach ([[null, 'And the box too.', '2026-12-01 10:04:00'], [1, 'We look at it.', '2026-12-01 10:06:00'], [1, 'It comes tomorrow.', '2026-12-01 15:00:00'], [null, 'Thank you.', '2026-12-02 09:00:00'], [null, '', '2026-12-02 09:01:00']] as [$admin, $words, $at]) {
            DB::table('support_ticket_convs')->insert(['support_ticket_id' => self::TICKET, 'admin_id' => $admin, $admin ? 'admin_message' : 'customer_message' => $words, 'created_at' => $at]);
        }

        $days = WhatWasSaid::inTicket(ticket: SupportTicket::query()->findOrFail(self::TICKET));

        $this->assertSame(['2026-12-01', '2026-12-02'], array_map(static fn (array $day): string => $day['day']->toDateString(), $days));
        $this->assertSame(
            [[['It is broken.', 'And the box too.'], ['We look at it.'], ['It comes tomorrow.']], [['Thank you.']]],
            array_map(static fn (array $day): array => array_map(static fn (array $turn): array => array_column($turn['said'], 'text'), $day['turns']), $days),
        );
        $this->assertSame([false, true, true], array_column($days[0]['turns'], 'isOurs'));
    }

    public function test_the_figures_of_one_choice_hold_to_the_other_and_to_the_markets_of_the_employee(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA', 'gcc.storefronts.countries.KW.active' => true]);
        app(StorefrontMarketRows::class)->forget();

        $this->assertSame(['all' => 2, 'open' => 2, 'close' => 0], TicketsInNumbers::beside(state: null, urgency: null)['states']);
        $this->assertSame(['all' => 1, 'open' => 1, 'close' => 0], TicketsInNumbers::beside(state: 'close', urgency: 'urgent')['states']);
        $this->assertSame(0, TicketsInNumbers::beside(state: 'close', urgency: 'urgent')['urgencies']['all']);

        request()->attributes->set('staff_country_scope', ['KW']);
        $this->assertSame(['all' => 1, 'urgent' => 0, 'high' => 0, 'medium' => 0, 'low' => 1], TicketsInNumbers::beside(state: null, urgency: null)['urgencies']);
        request()->attributes->remove('staff_country_scope');
    }

    /** @return array<string, mixed> */
    private function anAnswer(string $words): array
    {
        return ['id' => self::TICKET, 'adminId' => 1, 'replay' => $words];
    }

    private function buildTickets(): void
    {
        Schema::dropIfExists('support_tickets');
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            foreach (['subject', 'type', 'priority', 'description', 'reply', 'attachment', 'status'] as $column) {
                $table->text($column)->nullable();
            }
            $table->char('storefront_country', 2)->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('support_ticket_convs');
        Schema::create('support_ticket_convs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('support_ticket_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            foreach (['customer_message', 'admin_message', 'attachment'] as $column) {
                $table->text($column)->nullable();
            }
            $table->timestamps();
        });

        foreach ([[self::TICKET, 'Urgent', null], [self::OF_KUWAIT, 'Low', 'KW']] as [$id, $priority, $market]) {
            DB::table('support_tickets')->insert(['id' => $id, 'customer_id' => null, 'subject' => "Ticket $id", 'description' => 'It is broken.', 'priority' => $priority, 'status' => 'open', 'storefront_country' => $market, 'created_at' => '2026-12-01 10:00:00']);
        }
    }
}
