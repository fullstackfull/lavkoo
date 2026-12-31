<?php

namespace Tests\Feature\Support;

use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A customer takes a ticket away in the app as on the website: their own, with everything in it, and nobody else's. */
class ACustomerDeletesATicketInTheAppTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->openTheWholeShop();
        foreach (['of-the-ticket.webp', 'of-the-answer.webp'] as $file) {
            Storage::disk('public')->put('support-ticket/' . $file, 'x');
        }
        DB::table('support_tickets')->where('id', WholeShop::CUSTOMER_ID)->update(['attachment' => json_encode([['file_name' => 'of-the-ticket.webp', 'storage' => 'public']])]);
        DB::table('support_ticket_convs')->where('support_ticket_id', WholeShop::CUSTOMER_ID)->update(['attachment' => json_encode(['of-the-answer.webp'])]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_their_own_goes_with_its_answers_and_its_files(): void
    {
        $this->signIn();

        $this->deleteJson('/api/v1/customer/support-ticket/delete/' . WholeShop::CUSTOMER_ID)->assertOk();

        $this->assertTheTicketIsGone();
    }

    public function test_that_of_another_customer_stays(): void
    {
        $this->signIn();

        $this->deleteJson('/api/v1/customer/support-ticket/delete/' . WholeShop::STRANGER_ID)->assertNotFound();

        $this->assertTrue(DB::table('support_tickets')->where('id', WholeShop::STRANGER_ID)->exists());
        $this->assertTrue(DB::table('support_ticket_convs')->where('support_ticket_id', WholeShop::STRANGER_ID)->exists());
    }

    public function test_the_website_deletes_the_same_way(): void
    {
        $this->signIn();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->post(route('support-ticket.delete', WholeShop::STRANGER_ID))->assertRedirect();
        $this->assertTrue(DB::table('support_tickets')->where('id', WholeShop::STRANGER_ID)->exists());

        $this->post(route('support-ticket.delete', WholeShop::CUSTOMER_ID))->assertRedirect();
        $this->assertTheTicketIsGone();
    }

    private function assertTheTicketIsGone(): void
    {
        $this->assertFalse(DB::table('support_tickets')->where('id', WholeShop::CUSTOMER_ID)->exists());
        $this->assertFalse(DB::table('support_ticket_convs')->where('support_ticket_id', WholeShop::CUSTOMER_ID)->exists());
        Storage::disk('public')->assertMissing(['support-ticket/of-the-ticket.webp', 'support-ticket/of-the-answer.webp']);
    }
}
