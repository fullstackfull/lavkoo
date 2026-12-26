<?php

namespace Tests\Feature\StaffScope;

use App\Models\SupportTicket;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A ticket keeps the market it was written in, and an employee of another market neither lists it nor opens, answers or closes it by its number. */
class ASupportTicketIsReadInItsMarketOnlyTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const KUWAITI = 10;

    private const SAUDI = 20;

    private const NO_MARKET = 30;

    private const STAFF = 71;

    private const BOUND = 'staff_country_scope';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildTickets();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA', 'gcc.storefronts.countries.KW.active' => true]);
        app(StorefrontMarketRows::class)->forget();
        $this->insertStaffEmployee(self::STAFF, ['people']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('support_ticket_convs');

        parent::tearDown();
    }

    public function test_an_employee_of_kuwait_changes_the_kuwaiti_ticket_alone(): void
    {
        $this->giveCountries(self::STAFF, ['KW']);
        $this->signInAsStaff(self::STAFF);

        $this->postJson(route('admin.support-ticket.status'), ['id' => self::KUWAITI])->assertOk();
        $this->postJson(route('admin.support-ticket.status'), ['id' => self::SAUDI])->assertNotFound();
        $this->get(route('admin.support-ticket.singleTicket', self::SAUDI))->assertNotFound();
        $this->postJson(route('admin.support-ticket.replay', self::NO_MARKET), ['id' => self::NO_MARKET, 'replay' => 'An answer'])->assertNotFound();
        $this->postJson(route('admin.support-ticket.replay', self::KUWAITI), ['id' => self::SAUDI, 'replay' => 'An answer'])->assertNotFound();

        $this->assertSame([self::KUWAITI => 'close', self::SAUDI => 'open', self::NO_MARKET => 'open'], DB::table('support_tickets')->pluck('status', 'id')->all());
        $this->assertSame(0, DB::table('support_ticket_convs')->count());
    }

    public function test_the_list_holds_the_tickets_of_the_employees_markets(): void
    {
        request()->attributes->set(self::BOUND, ['KW']);
        $this->assertSame([self::KUWAITI], SupportTicket::query()->pluck('id')->all());

        request()->attributes->set(self::BOUND, ['SA']);
        $this->assertSame([self::SAUDI, self::NO_MARKET], SupportTicket::query()->orderBy('id')->pluck('id')->all());

        request()->attributes->remove(self::BOUND);
        $this->assertSame(3, SupportTicket::query()->count());
    }

    public function test_a_new_ticket_keeps_the_market_it_is_written_in(): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: 'KW'));

        $ticket = CustomerManager::create_support_ticket([
            'customer_id' => 1, 'subject' => 'A question', 'type' => 'Other', 'priority' => 'low', 'description' => 'Where is it?', 'attachment' => [], 'status' => 'pending',
        ]);

        $this->assertSame('KW', DB::table('support_tickets')->where('id', $ticket->id)->value('storefront_country'));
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
            $table->timestamps();
        });

        foreach ([self::KUWAITI => 'KW', self::SAUDI => 'SA', self::NO_MARKET => null] as $id => $market) {
            DB::table('support_tickets')->insert(['id' => $id, 'customer_id' => 1, 'subject' => "Ticket $id", 'status' => 'open', 'storefront_country' => $market]);
        }
    }
}
