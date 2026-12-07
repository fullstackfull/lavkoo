<?php

namespace Tests\Feature\Notifications;

use App\Models\NotificationMessage;
use App\Traits\InstallationTrail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * What a fresh installation holds in `notification_messages` once `InstallationTrail::notification_message_import()` has run.
 *
 * The defect it names: the CUSTOMER loop wrote its rows with `updateOrInsert(['user_type' => 'customer'], ...)`, matching on the user type
 * alone, so the first key was inserted and each of the twelve after it UPDATED that one row's `key`. An installation therefore ended with a
 * single customer row carrying whichever key came last, and the other twelve messages -- every order-status message a customer is sent --
 * did not exist at all until somebody opened the admin's push screen, which writes a row for each key it offers. The seller and
 * delivery-man loops beside it always used `insert` and were right; the customer loop now does the same.
 *
 * This runs only at installation, so no running installation is touched by the repair, Saudi production included.
 */
class TheInstallerSeedsOneRowPerMessageTest extends TestCase
{
    use InstallationTrail;

    /** What the three lists of the installer hold, counted: a loop that overwrites its own row shows up here as 1. */
    private const ROWS_PER_USER_TYPE = ['customer' => 13, 'seller' => 12, 'delivery_man' => 12];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('notification_messages');
        Schema::create('notification_messages', static function (Blueprint $table): void {
            $table->id();
            $table->string('user_type')->nullable();
            $table->string('key')->nullable();
            $table->text('message')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('notification_messages');

        parent::tearDown();
    }

    /** @return array<string, array{string, int}> */
    public static function theUserTypesTheInstallerSeeds(): array
    {
        $cases = [];
        foreach (self::ROWS_PER_USER_TYPE as $userType => $rows) {
            $cases[$userType] = [$userType, $rows];
        }

        return $cases;
    }

    #[DataProvider('theUserTypesTheInstallerSeeds')]
    public function test_every_message_of_a_user_type_gets_a_row_of_its_own(string $userType, int $rows): void
    {
        self::notification_message_import();

        $keys = NotificationMessage::query()->where('user_type', $userType)->pluck('key');

        $this->assertCount($rows, $keys, "one row per message of a {$userType}");
        $this->assertSame($keys->unique()->values()->all(), $keys->values()->all(), 'and no key twice');
    }

    public function test_each_seeded_message_is_switched_on_and_carries_words_naming_itself(): void
    {
        self::notification_message_import();

        foreach (NotificationMessage::all() as $message) {
            $this->assertSame(1, (int) $message->status, "{$message->user_type} [{$message->key}] is switched on, as the column's default is");
            $this->assertStringContainsString(str_replace('_', ' ', (string) $message->key), (string) $message->message);
        }
    }

    /** The key owner-decisions item 18 is about, which the vendor's screen offers and this list did not seed. */
    public function test_the_due_payment_message_of_a_vendor_is_seeded(): void
    {
        self::notification_message_import();

        $this->assertTrue(
            NotificationMessage::query()->where(['user_type' => 'seller', 'key' => 'order_edit_due_payment_message'])->exists(),
        );
    }

    public function test_running_the_import_again_adds_nothing(): void
    {
        self::notification_message_import();
        $afterTheFirstRun = NotificationMessage::query()->orderBy('id')->get(['user_type', 'key'])->toArray();

        self::notification_message_import();

        $this->assertSame($afterTheFirstRun, NotificationMessage::query()->orderBy('id')->get(['user_type', 'key'])->toArray());
    }

    /** A row an operator has already edited is left exactly as it is: the import adds what is missing and writes over nothing. */
    public function test_a_message_an_operator_has_edited_is_not_overwritten(): void
    {
        DB::table('notification_messages')->insert([
            'user_type' => 'customer', 'key' => 'order_pending_message', 'message' => 'The words the operator chose',
            'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        self::notification_message_import();

        $edited = NotificationMessage::query()->where(['user_type' => 'customer', 'key' => 'order_pending_message'])->get();

        $this->assertCount(1, $edited, 'and no second row for the same message');
        $this->assertSame('The words the operator chose', $edited[0]->message);
        $this->assertSame(0, (int) $edited[0]->status);
    }
}
