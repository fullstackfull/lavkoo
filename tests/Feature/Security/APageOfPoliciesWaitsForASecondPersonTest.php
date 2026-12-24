<?php

namespace Tests\Feature\Security;

use App\Services\Approvals\GuardedAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * l:333, "legal policy publication ... needs dual approval": the pages of terms, privacy and returns that every store shares.
 *
 * The legal text of one country's store always needed somebody other than its author (`StorefrontLegalPublisher`). These older pages are published by
 * the one form that writes them, so saving is publishing, and the policy stands at that form.
 */
class APageOfPoliciesWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_legal_pages';

    private const PAGES = '/admin/pages-and-media/';

    private const TEXT_BEFORE = '<p>Goods may be returned within seven days.</p>';

    private const NEW_TEXT = '<p>Goods may be returned within three days.</p>';

    private const SOME_OTHER_TEXT = '<p>Goods may not be returned.</p>';

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        $this->buildAuditLogTable();
        Schema::dropIfExists('business_pages');
        (require database_path('migrations/2025_03_08_201607_create_business_pages_table.php'))->up();
        $this->undoTheChange();
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->toldBy($this->sent(address: 'update', fields: self::thePage(text: self::NEW_TEXT), typed: $typed));
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->toldBy($this->sent(address: 'update', fields: self::thePage(text: self::SOME_OTHER_TEXT), typed: $typed));
    }

    protected function theChangeIsMade(): bool
    {
        return DB::table('business_pages')->value('description') === self::NEW_TEXT;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return DB::table('business_pages')->value('description') === self::SOME_OTHER_TEXT;
    }

    protected function undoTheChange(): void
    {
        DB::table('business_pages')->updateOrInsert(['id' => 1], ['title' => 'Return policy', 'slug' => 'return-policy', 'description' => self::TEXT_BEFORE, 'status' => 1]);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}> the address, what its form sends, and what the second person reads of it */
    public static function everyWayToChangeWhatCustomersAreTold(): array
    {
        return [
            'another page' => [
                'add', ['title' => 'Warranty', 'description' => self::NEW_TEXT, 'status' => 1],
                ['customers_can_read_the_page' => true, 'title' => 'Warranty', 'description' => self::NEW_TEXT],
            ],
            'other words on a page, which also hides it' => [
                'update', array_diff_key(self::thePage(text: self::NEW_TEXT), ['status' => 1]),
                ['customers_can_read_the_page' => false, 'title' => 'Return policy', 'description' => self::NEW_TEXT],
            ],
            'a page that is hidden' => ['update-status', ['id' => 1], ['customers_can_read_the_page' => false]],
            'a page that is taken away' => ['delete', ['slug' => 'return-policy'], []],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $read
     */
    #[DataProvider('everyWayToChangeWhatCustomersAreTold')]
    public function test_every_change_of_what_customers_are_told_waits(string $address, array $fields, array $read): void
    {
        $this->askForThePasswordAgain();
        $before = $this->thePages();

        $this->sent(address: $address, fields: $fields, typed: []);
        $this->assertSame($before, $this->thePages(), 'without the password nothing changes');

        $this->theShopAsksASecondPerson();
        $this->sent(address: $address, fields: $fields, typed: $this->theProofAndTheReason());
        $this->assertSame($before, $this->thePages(), 'nor does the first attempt change anything');
        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::LegalPage->workflow(), $request->workflow);
        $this->assertSame($read, $request->payload['shown'] ?? []);
        $this->assertSame($address === 'add' ? null : 'Return policy', $request->payload['about'] ?? null);

        $this->approvedBy(self::FIRST_ADMIN);
        $this->sent(address: $address, fields: $fields, typed: $this->theirPassword());
        $this->assertNotSame($before, $this->thePages(), 'what was approved is done when it is asked for again');
        $this->assertNotNull($request->fresh()->used_at);
    }

    /** What they agree to is the text, so the text is there whole, whatever tags it carries, and none of them is a tag of the inbox. */
    public function test_a_long_arabic_text_is_read_whole_in_the_inbox(): void
    {
        $text = '<p>' . str_repeat('يحق للعميل إرجاع المنتج خلال سبعة أيام. ', 600) . '<a href="https://elsewhere.example.test">الشروط</a></p>';
        $this->theShopAsksASecondPerson();

        $this->sent(address: 'update', fields: self::thePage(text: $text), typed: $this->theirReason());

        $this->assertSame($text, $this->theLastRequest()->payload['shown']['description']);
        $this->assertLessThan(65535, strlen((string) DB::table('approval_requests')->value('payload')), 'what the column of an installation holds');
        $page = (string) $this->signedInAs(self::FIRST_ADMIN)->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();
        $this->assertStringContainsString(e($text), $page);
        $this->assertStringNotContainsString($text, $page);
    }

    public function test_a_text_longer_than_a_request_holds_is_refused_and_not_cut(): void
    {
        $this->theShopAsksASecondPerson();

        $told = $this->toldBy($this->sent(address: 'update', fields: self::thePage(text: str_repeat('نص ', 15000)), typed: $this->theirReason()));

        $this->assertStringContainsString(translate('this_change_holds_more_than_a_second_person_can_be_shown_so_nothing_has_changed'), $told);
        $this->assertSame(0, $this->howManyRequests());
        $this->assertSame(self::TEXT_BEFORE, DB::table('business_pages')->value('description'));
    }

    /** @return array<string, mixed> */
    private static function thePage(string $text): array
    {
        return ['id' => 1, 'slug' => 'return-policy', 'title' => 'Return policy', 'description' => $text, 'status' => 1];
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $typed
     */
    private function sent(string $address, array $fields, array $typed): TestResponse
    {
        return $this->signedInAs($this->asker)->post(self::PAGES . $address, $fields + $typed);
    }

    private function thePages(): string
    {
        return DB::table('business_pages')->orderBy('id')->get(['id', 'title', 'slug', 'description', 'status'])->toJson();
    }
}
