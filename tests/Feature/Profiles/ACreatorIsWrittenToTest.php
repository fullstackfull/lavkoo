<?php

namespace Tests\Feature\Profiles;

use App\Jobs\WriteToACreator;
use App\Models\BusinessSetting;
use App\Models\Profile\ProfileChangeRequest;
use App\Models\Profile\ProfileLetter;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileMember;
use App\Models\Seller;
use App\Services\Notification\MessageLanguage;
use App\Services\Profiles\Commission\CommissionStatements;
use App\Services\Profiles\Members\MemberAccounts;
use App\Services\Profiles\Members\MemberApproval;
use App\Services\Profiles\Members\PageAsItWouldBe;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/** Whoever looks after a page is written to about it, only where the shop has that kind of letter on, once, and never with a figure so small that it names somebody. */
class ACreatorIsWrittenToTest extends CommissionTestCase
{
    use LetsAMemberIn;

    private const DOOR = ['door.on' => true, 'door.applications' => true, 'links.on' => true, 'links.seen' => true];

    private ProfileMember $member;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Bus::fake([WriteToACreator::class]);
        $this->turnOn(self::DOOR);
        $this->member = $this->letIn($this->noor);
    }

    protected function tearDown(): void
    {
        LocalisedSettings::forget();
        parent::tearDown();
    }

    private function ask(): ProfileChangeRequest
    {
        // Read back, as the page reads it: MySQL 8 keeps the words of a JSON column under keys in an order of its own.
        return ProfileChangeRequest::query()->updateOrCreate(
            ['profile_id' => $this->noor->id, 'seller_id' => $this->member->seller_id],
            ['state' => ProfileChangeRequest::WAITING, 'content' => ['networks' => [], 'words' => []], 'sent_at' => now()],
        )->refresh();
    }

    private function answer(bool $agrees): void
    {
        $request = $this->ask();
        $seen = app(PageAsItWouldBe::class)->mark($request);
        $agrees ? app(MemberApproval::class)->approve($request, $seen, self::ASKS) : app(MemberApproval::class)->sendBack($request, $seen, 'Use your own name', self::ASKS);
    }

    private function everythingHappens(): void
    {
        app(MemberAccounts::class)->stop($this->member);
        app(MemberAccounts::class)->letInAgain($this->member);
        $this->answer(true);
        $this->answer(false);
        $this->artisan('creators:write-figures')->assertSuccessful();
        $statements = app(CommissionStatements::class);
        $statement = $statements->draw($this->noor, 'SAR', 0, self::ASKS);
        $this->secondSays(true);
        $statements->writeThatItWasPaid($statement->fresh(), now(), 'By the bank, number 7', self::ASKS);
        $this->secondSays(true);
    }

    private function somethingIsOwed(): void
    {
        $this->real();
        $this->turnOn(self::DOOR);
        ProfileLink::query()->create(['profile_id' => $this->noor->id, 'campaign_id' => 900, 'code' => 'link', 'opens' => 'profile', 'is_active' => true]);
        [$order] = $this->theExample(['currency_rate' => 1]);
        $this->delivered($order);
        $this->approvedOf($order);
    }

    /** @return list<string> */
    private function subjects(): array
    {
        return Bus::dispatched(WriteToACreator::class)->map(static fn (WriteToACreator $letter): string => $letter->subject)->all();
    }

    public function test_as_shipped_nobody_is_written_to(): void
    {
        $this->somethingIsOwed();
        $this->everythingHappens();

        Bus::assertNotDispatched(WriteToACreator::class);
        $this->assertSame(0, ProfileLetter::query()->count());
    }

    public function test_each_kind_is_written_when_it_happens_to_the_person_alone(): void
    {
        $this->somethingIsOwed();
        $this->turnOn(self::DOOR + ['letters.accepted' => true, 'letters.stopped' => true, 'letters.approved' => true, 'letters.refused' => true, 'letters.figures' => true, 'letters.paid' => true]);
        $this->everythingHappens();

        $this->assertSame([
            translate('you_no_longer_look_after_the_page'), translate('you_look_after_your_own_page_now'), translate('your_changes_are_on_the_page'), translate('your_changes_came_back_to_you'),
            translate('what_your_links_and_coupons_brought'), translate('a_payment_to_you_was_recorded'),
        ], $this->subjects());
        $letters = Bus::dispatched(WriteToACreator::class);
        $this->assertSame(['noor@example.com'], $letters->pluck('address')->unique()->values()->all());
        $this->assertStringContainsString('Use your own name', $letters[3]->body);
        $this->assertStringContainsString(translate('orders') . ': ' . translate('fewer_than') . ' 5', $letters[4]->body);
        $this->assertStringContainsString('13.5', $letters[5]->body);
        $this->assertStringNotContainsString('Whoever Bought It', $letters->pluck('body')->implode(' '));
        $this->assertStringNotContainsString('By the bank', $letters[5]->body, 'the note is for the shop');
    }

    public function test_one_switch_turns_on_one_letter_and_a_run_that_is_repeated_writes_nothing(): void
    {
        $this->somethingIsOwed();
        $this->turnOn(self::DOOR + ['letters.figures' => true]);
        $this->everythingHappens();
        $this->artisan('creators:write-figures')->assertSuccessful();

        $this->assertSame([translate('what_your_links_and_coupons_brought')], $this->subjects());
    }

    public function test_an_application_that_is_accepted_is_told_in_the_language_of_the_person(): void
    {
        BusinessSetting::query()->where('type', 'language')->update(['value' => json_encode([['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true], ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false]])]);
        Cache::flush();
        $this->turnOn(self::DOOR + ['letters.accepted' => true]);
        $applicant = Seller::query()->create(['f_name' => 'Huda', 'l_name' => 'K', 'phone' => '+966500000077', 'email' => 'huda@example.com', 'password' => bcrypt('x'), 'status' => 'pending']);
        $applicant->forceFill(['app_language' => 'sa'])->save();
        app(MemberAccounts::class)->takeFromTheApplications($applicant, $this->published('influencer', ['slug' => 'huda', 'name' => 'Huda']), ['words']);

        Bus::assertDispatched(WriteToACreator::class, static fn (WriteToACreator $letter): bool => $letter->address === 'huda@example.com' && $letter->subject === (include base_path('resources/lang/sa/new-messages.php'))['you_look_after_your_own_page_now']);
    }

    public function test_nothing_leaves_while_the_shop_sends_no_mail(): void
    {
        (new WriteToACreator('noor@example.com', 'A subject', 'A body'))->handle(app(MessageLanguage::class));
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }
}
