<?php

namespace Tests\Feature\Security;

use App\Exceptions\AuditLineNotWrittenException;
use App\Models\Admin;
use App\Models\Builders\AuditedBuilder;
use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Models\Coupon;
use App\Services\AuditLogger;
use App\Services\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Every change an administrator makes to an audited record leaves a line, and the change and the line are ONE action (G-14, G-15).
 *
 * ## What this found: the subjects the trail claims and did not cover
 *
 * `AuditTrail::SUBJECTS` names thirteen records worth a line, and `AuditTrailObserver` watches their model events. The repositories do not
 * write them that way. `CouponRepository::update()` is `where('id', $id)->update([...])` and `::delete()` is `where($params)->delete()`,
 * which instantiate no model, so `updated` and `deleted` never fire -- and those two are what the admin coupon screen calls for an edit,
 * a status switch, a bulk switch and a delete. **A coupon could be rewritten, switched off or deleted from the panel with the trail saying
 * nothing at all.** The same shape covers `WithdrawalMethodRepository::update()` and `::delete()`,
 * `DealOfTheDayRepository`, `MostDemandedRepository`, `StockClearanceSetupRepository`, every `delete()` among them, and
 * `AdminRepository::delete()` -- a panel ACCOUNT removed. `AdminRole` and the two settings models already carried `AuditedBuilder` for
 * exactly this reason, one model at a time; {@see RecordsEveryChangeAsOneAction} gives it to every subject on that list, and the census
 * below requires it of a subject added tomorrow.
 *
 * ## And the second half of the criterion: the line cannot be lost
 *
 * `AuditLogger::record()` swallows a failure on purpose, so a change whose line could not be written went through anyway. Laravel fires
 * `updated` after the row is written and outside any transaction, so an observer cannot make the two inseparable; the trait wraps the SAVE,
 * where the transaction can still be opened, and `AuditedBuilder` wraps each mass statement. Both go through
 * `SensitiveAdminAction`, so both are off until `gcc.staff.sensitive_actions.recorded` is on, and both are driven here in either state.
 *
 * **Only an administrator's change is fail-closed.** A coupon is also loaded and saved on a customer's own path, and refusing a CHECKOUT
 * because the trail could not be written would turn a logging problem into lost sales. The last two cases pin both sides of that.
 */
class AnAdministratorsChangeIsOneActionWithItsLineTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The coupon the admin screens own: added by the platform, borne by the platform. */
    private const PLATFORM_COUPON = 'PLATFORM';

    private const DECIDING_ADMIN = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        // The admin panel's own guards are not what this measures, and two of the cases below have to run with no panel account
        // signed in at all.
        $this->withoutMiddleware();
        $this->buildTheTrail();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /** The trail in the shape the platform has it, and then the migration that teaches it which market a line concerns. */
    private function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
    }

    private function theLineIsRequired(): void
    {
        config()->set('gcc.staff.sensitive_actions.recorded', true);
    }

    private function theTrailIsGone(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();
    }

    private function signInAsTheDecidingAdmin(): void
    {
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->timestamps();
            });
        }

        DB::table('admins')->updateOrInsert(['id' => self::DECIDING_ADMIN], ['name' => 'The promotions desk', 'email' => 'promos@example.test']);

        $this->actingAs(Admin::query()->findOrFail(self::DECIDING_ADMIN), 'admin');
    }

    /** @return list<array<string, mixed>> */
    private function linesFor(string $action): array
    {
        return DB::table('audit_logs')->where('action', $action)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    private function platformCouponStillThere(): bool
    {
        return DB::table('coupons')->where('code', self::PLATFORM_COUPON)->exists();
    }

    public function test_a_coupon_deleted_from_the_panel_leaves_a_line_saying_which_coupon_it_was(): void
    {
        $this->delete('/admin/coupon/delete/' . $this->couponId(self::PLATFORM_COUPON))->assertRedirect();

        $this->assertFalse($this->platformCouponStillThere(), 'the coupon is gone');

        $lines = $this->linesFor('promotion.coupon_deleted');
        $this->assertCount(1, $lines, 'and the trail says so, which it did not before: the repository deletes with a mass statement');
        $this->assertStringContainsString(self::PLATFORM_COUPON, (string) $lines[0]['before'], 'the line carries the coupon it removed');
    }

    public function test_a_coupon_switched_off_from_the_panel_leaves_a_line_with_the_status_on_both_sides(): void
    {
        $this->postJson('/admin/coupon/bulk-status', ['ids' => [$this->couponId(self::PLATFORM_COUPON)], 'status' => 0])->assertOk();

        $lines = $this->linesFor('promotion.coupon_updated');
        $this->assertCount(1, $lines);
        $this->assertSame(1, (int) json_decode((string) $lines[0]['before'], true)['status'], 'it was on');
        $this->assertSame(0, (int) json_decode((string) $lines[0]['after'], true)['status'], 'and it is off');
    }

    public function test_the_line_names_the_administrator_who_decided(): void
    {
        $this->signInAsTheDecidingAdmin();

        $this->postJson('/admin/coupon/bulk-status', ['ids' => [$this->couponId(self::PLATFORM_COUPON)], 'status' => 0])->assertOk();

        $line = $this->linesFor('promotion.coupon_updated')[0];
        $this->assertSame('admin', $line['actor_type']);
        $this->assertSame(self::DECIDING_ADMIN, (int) $line['actor_id']);
        $this->assertSame('The promotions desk', $line['actor_name']);
    }

    /** As it ships: the trail is a note, and a change whose note could not be taken still happens. */
    public function test_with_the_switch_off_a_delete_whose_line_cannot_be_written_still_happens(): void
    {
        $this->signInAsTheDecidingAdmin();
        $this->assertFalse(config('gcc.staff.sensitive_actions.recorded'), 'this is how it ships');
        $this->theTrailIsGone();

        try {
            $this->delete('/admin/coupon/delete/' . $this->couponId(self::PLATFORM_COUPON))->assertRedirect();

            $this->assertFalse($this->platformCouponStillThere());
        } finally {
            $this->buildTheTrail();
        }
    }

    public function test_with_the_switch_on_a_delete_is_taken_back_when_its_line_cannot_be_written(): void
    {
        $this->signInAsTheDecidingAdmin();
        $this->theLineIsRequired();
        $this->withoutExceptionHandling();
        $this->theTrailIsGone();

        try {
            $refused = null;

            try {
                $this->delete('/admin/coupon/delete/' . $this->couponId(self::PLATFORM_COUPON));
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the delete is refused rather than made untraceably');
            $this->assertStringContainsString('promotion.coupon_deleted', $refused->getMessage());
            $this->assertTrue($this->platformCouponStillThere(), 'and the coupon is still there');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * One change, ONE line.
     *
     * A model saving itself issues its statement through the audited builder as well -- `Model::performUpdate()` is
     * `$this->newModelQuery()->where($key, ...)->update($dirty)` -- so the builder had to be taught not to record what the observer is
     * already recording, or every save of an audited record would put two lines in the trail for one change. (`AdminRole` carried both
     * before this slice, so this was reachable then too.)
     */
    public function test_an_administrators_save_leaves_one_line_and_not_two(): void
    {
        $this->signInAsTheDecidingAdmin();

        $coupon = Coupon::query()->where('code', self::PLATFORM_COUPON)->firstOrFail();
        $coupon->title = 'Priced for the sale';
        $coupon->save();

        $this->assertCount(1, $this->linesFor('promotion.coupon_updated'));
    }

    /** The model path, which the observer watches and which no transaction wrapped: an administrator saving the record itself. */
    public function test_with_the_switch_on_an_administrators_save_is_taken_back_when_its_line_cannot_be_written(): void
    {
        $this->signInAsTheDecidingAdmin();
        $this->theLineIsRequired();
        $this->theTrailIsGone();

        try {
            $coupon = Coupon::query()->where('code', self::PLATFORM_COUPON)->firstOrFail();
            $coupon->title = 'A title nobody will be able to account for';

            $refused = null;

            try {
                $coupon->save();
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused);
            $this->assertStringContainsString('promotion.coupon_updated', $refused->getMessage());
            $this->assertNotSame(
                'A title nobody will be able to account for',
                DB::table('coupons')->where('code', self::PLATFORM_COUPON)->value('title'),
                'the change is taken back with the line',
            );
        } finally {
            $this->buildTheTrail();
        }
    }

    /** The model's own delete, which the observer watches and which the screens that remove a found record take. */
    public function test_with_the_switch_on_an_administrators_model_delete_is_taken_back_when_its_line_cannot_be_written(): void
    {
        $this->signInAsTheDecidingAdmin();
        $this->theLineIsRequired();
        $this->theTrailIsGone();

        try {
            $coupon = Coupon::query()->where('code', self::PLATFORM_COUPON)->firstOrFail();

            $refused = null;

            try {
                $coupon->delete();
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused);
            $this->assertStringContainsString('promotion.coupon_deleted', $refused->getMessage());
            $this->assertTrue($this->platformCouponStillThere(), 'and the coupon is still there');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * And the same save with NO panel account signed in stands, under the same settings.
     *
     * This is the customer's own path -- a coupon loaded and saved while an order is placed -- and a checkout refused because the trail
     * could not be written would be a logging problem turned into lost sales. Nobody asks "who decided this" about a counter the shop
     * moved itself.
     */
    public function test_a_change_with_no_panel_account_signed_in_is_not_refused(): void
    {
        $this->theLineIsRequired();
        $this->theTrailIsGone();

        try {
            $coupon = Coupon::query()->where('code', self::PLATFORM_COUPON)->firstOrFail();
            $coupon->limit = 3;
            $coupon->save();

            // And the mass statement, which is the other path and carries the same condition.
            Coupon::query()->where('code', self::PLATFORM_COUPON)->update(['title' => 'Priced for the sale']);

            $this->assertSame(3, (int) DB::table('coupons')->where('code', self::PLATFORM_COUPON)->value('limit'));
            $this->assertSame('Priced for the sale', DB::table('coupons')->where('code', self::PLATFORM_COUPON)->value('title'));
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * The census that makes the two halves hold for the SAME set: a subject added to `AuditTrail::SUBJECTS` and to nothing else would
     * otherwise be recorded on one path or on neither, which is the state this slice found.
     */
    public function test_every_audited_subject_records_on_both_paths(): void
    {
        $subjects = array_keys((new \ReflectionClass(AuditTrail::class))->getConstant('SUBJECTS') ?: []);
        $this->assertGreaterThanOrEqual(13, count($subjects), 'the trail still names the subjects this census is about');

        foreach ($subjects as $subject) {
            $this->assertContains(
                RecordsEveryChangeAsOneAction::class,
                class_uses_recursive($subject),
                $subject . ' is audited, so its mass statements have to be recorded and its save has to carry its line',
            );
            $this->assertInstanceOf(AuditedBuilder::class, (new $subject())->newQuery(), $subject . ' must query through the audited builder');
        }
    }
}
