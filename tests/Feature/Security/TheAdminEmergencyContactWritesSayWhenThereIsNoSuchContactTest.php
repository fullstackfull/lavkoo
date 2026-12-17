<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The emergency-contact writes of the admin panel (/admin/delivery-man/emergency-contact/*), through the real `admin` guard and the real middleware
 * of the group, against contacts of three owners: the platform's own (`user_id` 0, which is the only kind its list shows), and two sellers'.
 *
 * The contact a delivery man's emergency screen holds is one row of `emergency_contacts`, and the only thing that says whose it is, is `user_id`: 0
 * for the platform's own, the seller's id for a seller's. The admin screen's list reads `['user_id' => 0]`; two of its four writes read nothing of
 * the kind, and the other two read it and then report success whatever came of it:
 *
 *   getUpdateView  looked the row up by id ALONE, so the edit form opened a seller's contact and filled in that seller's name and telephone number;
 *                  an id with no row behind it left `$emergencyContact` null and the partial indexes it (`$emergencyContact['id']`), which under
 *                  Laravel's error handler is a warning raised as an ErrorException -- a 500 on a number that is merely not there.
 *   update         wrote by id alone, through `update($id, $data)`, which does `find($id)` first: a posted id belonging to a seller rewrote that
 *                  seller's contact from the operator's screen, and an id no row matched wrote nothing and was still answered
 *                  `emergency_contact_updated_successfully`.
 *   delete         was already scoped (`['user_id' => 0, 'id' => ...]`), and `delete()` answers with the number of rows it removed; the caller threw
 *                  that away and said `emergency_contact_deleted_successfully` either way.
 *   updateStatus   was already scoped the same way, and this repository's `updateWhere()` cannot answer honestly -- it runs the UPDATE and returns a
 *                  hard-coded `true` -- so the switch reported `contact_status_changed_successfully` for a seller's contact it never touched.
 *
 * The vendor twin (Vendor\DeliveryMan\EmergencyContactController) reads the row first through `getOwnEmergencyContact()` and refuses: 404 from the
 * edit form, `access_Denied` from the save, and the answer of the repository from the delete. That is where the shape of this fix comes from, and
 * `access_Denied` is the word, which has text in all seven locales. The twin's own `emergency_contact_delete_failed` and `contact_status_change_failed`
 * have text in none of the seven, so they are not borrowed here.
 *
 * The refusal of the switch is 200 with `fail` 1 and not a 404, because that is the contract all 33 of the panel's `.no-reload-form` forms share:
 * when they were written, their shared handler had a `success` callback and nothing else, so a non-2xx answer showed the operator nothing at all.
 * The 200 stays, and the handler is the half that changed. It now reads `fail`, so this refusal is a warning toast where it used to be a green
 * success, and a 4xx says something; `tests/Unit/Ci/EveryPanelFormHandlerReadsTheAnswerItShowsTest` keeps it reading the answer. The handler that
 * had always read `fail` -- `.contact_status_form`, in this screen's own public/assets/back-end/js/admin/emergency-contact.js -- was bound to a
 * class no admin view carries, which is why the key reached nothing; it is gone, and the vendor's own copy of it, which its list does carry, stays.
 *
 * Measured and left alone: the admin's success sentence asks for `emergency_contact_updated_successfully`, which has text in none of the seven
 * locales, while the vendor's `emergency_contact_update_successfully` has it in all seven -- so an Arabic operator reads the humanised English key.
 * Repointing it would cost an English reader a capital and a letter ("Emergency contact update successfully"), which makes it a wording decision for
 * the owner rather than a free move, and it is tabulated as one.
 */
class TheAdminEmergencyContactWritesSayWhenThereIsNoSuchContactTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The platform's own contacts: `user_id` 0, the only rows this screen lists. */
    private const PLATFORMS_FIRST = 1;
    private const PLATFORMS_SECOND = 2;

    /** A contact of seller 1 and one of seller 2: rows this screen never lists, and now never writes either. */
    private const SELLER_ONES = 3;
    private const SELLER_TWOS = 4;

    private const NO_SUCH_CONTACT = 987654;

    private const RENAMED = 'Renamed from the operators screen';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();

        Schema::create('emergency_contacts', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('name');
            $table->string('country_code', 20)->nullable();
            $table->string('phone', 25);
            $table->boolean('status');
            $table->timestamps();
        });

        $this->insertContact(id: self::PLATFORMS_FIRST, userId: 0, name: 'Platform first', phone: '0550000001');
        $this->insertContact(id: self::PLATFORMS_SECOND, userId: 0, name: 'Platform second', phone: '0550000002', status: 0);
        $this->insertContact(id: self::SELLER_ONES, userId: 1, name: 'Seller one contact', phone: '0550000003');
        $this->insertContact(id: self::SELLER_TWOS, userId: 2, name: 'Seller two contact', phone: '0550000004', status: 0);

        // The request middleware of the shell needs the installation database, which this test does not build; the guards under test do not.
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class,
            MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class,
        ]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{int}> the contacts an operator reaches by id that this screen does not own */
    public static function contactsThatAreNotThePlatforms(): array
    {
        return [
            'a contact of seller one' => [self::SELLER_ONES],
            'a contact of seller two' => [self::SELLER_TWOS],
        ];
    }

    /** @return array<string, array{int}> every id this screen must refuse: a seller's, and one with no row at all */
    public static function contactsNoWriteOfThisScreenMayTouch(): array
    {
        return self::contactsThatAreNotThePlatforms() + ['no such contact' => [self::NO_SUCH_CONTACT]];
    }

    // ---- the edit form ----

    #[DataProvider('contactsThatAreNotThePlatforms')]
    public function test_the_edit_form_refuses_a_contact_that_is_not_the_platforms(int $contactId): void
    {
        [$name, , $phone] = $this->contactRow($contactId);

        $response = $this->getJson(route('admin.delivery-man.emergency-contact.update', ['id' => $contactId]));

        $response->assertNotFound();
        $this->assertStringNotContainsString(strtolower($name), strtolower((string) $response->getContent()));
        $this->assertStringNotContainsString($phone, (string) $response->getContent());
    }

    public function test_the_edit_form_refuses_a_contact_that_is_not_there(): void
    {
        $this->getJson(route('admin.delivery-man.emergency-contact.update', ['id' => self::NO_SUCH_CONTACT]))->assertNotFound();
    }

    public function test_the_edit_form_still_opens_the_platforms_own_contact(): void
    {
        $view = $this->getJson(route('admin.delivery-man.emergency-contact.update', ['id' => self::PLATFORMS_FIRST]))->assertOk()->json('view');

        $this->assertStringContainsString('Platform first', $view);
        $this->assertStringContainsString('0550000001', $view);
    }

    // ---- the save ----

    #[DataProvider('contactsNoWriteOfThisScreenMayTouch')]
    public function test_a_save_leaves_a_contact_this_screen_does_not_own_exactly_as_it_was(int $contactId): void
    {
        $before = $this->storedContacts();

        $this->save($contactId)->assertRedirect();

        $this->assertSame($before, $this->storedContacts());
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
    }

    public function test_a_save_still_rewrites_the_platforms_own_contact(): void
    {
        $this->save(self::PLATFORMS_FIRST)->assertRedirect();

        $this->assertSame([self::RENAMED, '+966', '0559999999'], array_slice($this->contactRow(self::PLATFORMS_FIRST), 0, 3));
        $this->assertContains('success', $this->toastTypes());
    }

    // ---- the status switch ----

    #[DataProvider('contactsNoWriteOfThisScreenMayTouch')]
    public function test_the_switch_leaves_a_contact_this_screen_does_not_own_exactly_as_it_was(int $contactId): void
    {
        $before = $this->storedContacts();

        $response = $this->switchOn($contactId);

        $response->assertOk()->assertJson(['fail' => 1]);
        $this->assertSame($before, $this->storedContacts());
    }

    public function test_the_switch_still_flips_the_platforms_own_contact(): void
    {
        $this->switchOff(self::PLATFORMS_FIRST)->assertOk();
        $this->assertSame('0', $this->contactRow(self::PLATFORMS_FIRST)[3]);

        $this->switchOn(self::PLATFORMS_FIRST)->assertOk();
        $this->assertSame('1', $this->contactRow(self::PLATFORMS_FIRST)[3]);
    }

    public function test_the_switch_answers_the_platforms_own_contact_without_the_failure_mark(): void
    {
        $this->switchOn(self::PLATFORMS_SECOND)->assertOk()->assertJsonMissing(['fail' => 1]);
    }

    // ---- the delete ----

    #[DataProvider('contactsNoWriteOfThisScreenMayTouch')]
    public function test_the_delete_leaves_a_contact_this_screen_does_not_own_where_it_is(int $contactId): void
    {
        $before = $this->storedContacts();

        $this->remove($contactId)->assertRedirect();

        $this->assertSame($before, $this->storedContacts());
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
    }

    public function test_the_delete_still_removes_the_platforms_own_contact(): void
    {
        $this->remove(self::PLATFORMS_FIRST)->assertRedirect();

        $this->assertFalse(DB::table('emergency_contacts')->where('id', self::PLATFORMS_FIRST)->exists());
        $this->assertContains('success', $this->toastTypes());
    }

    // ---- whose contacts the duplicate-telephone check reads ----

    public function test_the_duplicate_check_reads_the_contacts_this_screen_owns(): void
    {
        $this->add(phone: '0550000001')->assertRedirect()->assertSessionHasErrors('phone');

        $this->assertSame(4, DB::table('emergency_contacts')->count());
    }

    public function test_the_duplicate_check_does_not_read_a_sellers_contacts(): void
    {
        $this->add(phone: '0550000003')->assertRedirect();

        $this->assertSame(5, DB::table('emergency_contacts')->count());
        $this->assertSame(0, (int) DB::table('emergency_contacts')->where('phone', '0550000003')->where('name', 'Added from the operators screen')->value('user_id'));
    }

    private function save(int $contactId): TestResponse
    {
        return $this->from(route('admin.delivery-man.emergency-contact.index'))
            ->post(route('admin.delivery-man.emergency-contact.update', ['id' => $contactId]), [
                'name' => self::RENAMED, 'country_code' => '+966', 'phone' => '0559999999',
            ]);
    }

    private function add(string $phone): TestResponse
    {
        return $this->from(route('admin.delivery-man.emergency-contact.index'))
            ->post(route('admin.delivery-man.emergency-contact.add'), [
                'name' => 'Added from the operators screen', 'country_code' => '+966', 'phone' => $phone,
            ]);
    }

    private function switchOn(int $contactId): TestResponse
    {
        return $this->flip(contactId: $contactId, status: 1);
    }

    private function switchOff(int $contactId): TestResponse
    {
        return $this->flip(contactId: $contactId, status: 0);
    }

    private function flip(int $contactId, int $status): TestResponse
    {
        return $this->from(route('admin.delivery-man.emergency-contact.index'))
            ->postJson(route('admin.delivery-man.emergency-contact.ajax-status-change'), ['id' => $contactId, 'status' => $status]);
    }

    private function remove(int $contactId): TestResponse
    {
        return $this->from(route('admin.delivery-man.emergency-contact.index'))
            ->delete(route('admin.delivery-man.emergency-contact.destroy'), ['id' => $contactId]);
    }

    private function insertContact(int $id, int $userId, string $name, string $phone, int $status = 1): void
    {
        DB::table('emergency_contacts')->insert([
            'id' => $id, 'user_id' => $userId, 'name' => $name, 'country_code' => '+966', 'phone' => $phone, 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<string> the name, country code, telephone number and switch of one contact */
    private function contactRow(int $contactId): array
    {
        $contact = DB::table('emergency_contacts')->where('id', $contactId)->first();

        return [$contact->name, $contact->country_code, $contact->phone, (string) $contact->status];
    }

    /** @return array<int, array<string, mixed>> every contact row as stored, by id: what a refused request must leave exactly as it found it */
    private function storedContacts(): array
    {
        return DB::table('emergency_contacts')->orderBy('id')->get()
            ->mapWithKeys(static fn (object $row): array => [$row->id => (array) $row])->all();
    }

    /** @return list<string> the kinds of toast the handled request queued */
    private function toastTypes(): array
    {
        return array_column(array: session(key: 'laravel-toaster-magic::messages', default: []), column_key: 'type');
    }
}
