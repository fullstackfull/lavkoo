<?php

namespace Tests\Feature\Security;

use App\Models\Setting;
use App\Repositories\SettingRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A gateway's or an SMS provider's credentials are ONE value -- an array -- and saving them must write that value (G-16).
 *
 * `SettingRepository::updateOrInsert()` and `updateWhere()` are the two writers of `addon_settings`, and both are handed
 * `live_values`/`test_values` as an array by the two admin screens that save credentials. Both go through the query BUILDER, which binds a
 * value as it is given: an array bound raw is refused -- "Array to string conversion" -- so the save could not complete at all, on any
 * engine, and an administrator pressing Save on the SMS or the gateway form got a 500 rather than a saved credential.
 *
 * This drives the repository with the shape the controllers really pass and reads the row back through the model, so the test fails if the
 * value is written as the word "Array", as a PHP-serialised string, or not at all.
 */
class CredentialBlobsAreWrittenTest extends TestCase
{
    private const CREDENTIALS = ['status' => 1, 'sid' => 'ACXX', 'token' => 's3cret', 'from' => '+966500000000'];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('addon_settings');

        parent::tearDown();
    }

    private function repository(): SettingRepository
    {
        return app(SettingRepository::class);
    }

    private function row(string $gateway): ?Setting
    {
        return Setting::query()->where('key_name', $gateway)->where('settings_type', 'sms_config')->first();
    }

    public function test_an_insert_writes_the_credential_blob_the_screen_submitted(): void
    {
        $this->repository()->updateOrInsert(
            params: ['key_name' => 'twilio', 'settings_type' => 'sms_config'],
            data: [
                'id' => Str::uuid()->toString(),
                'key_name' => 'twilio',
                'live_values' => self::CREDENTIALS,
                'test_values' => self::CREDENTIALS,
                'settings_type' => 'sms_config',
                'mode' => 'live',
                'is_active' => 1,
            ],
        );

        $row = $this->row('twilio');

        $this->assertNotNull($row, 'the save wrote no row at all, which is what an array bound raw does');
        $this->assertSame(self::CREDENTIALS, $row->live_values, 'the credential blob did not come back as it was submitted');
        $this->assertSame(self::CREDENTIALS, $row->test_values);
        $this->assertStringNotContainsString('Array', (string) DB::table('addon_settings')->where('key_name', 'twilio')->value('live_values'), 'the column holds the word Array, so the blob was stringified');
    }

    public function test_an_update_of_an_existing_row_writes_the_new_blob(): void
    {
        $this->repository()->updateOrInsert(
            params: ['key_name' => 'nexmo', 'settings_type' => 'sms_config'],
            data: [
                'id' => Str::uuid()->toString(),
                'key_name' => 'nexmo',
                'live_values' => self::CREDENTIALS,
                'test_values' => self::CREDENTIALS,
                'settings_type' => 'sms_config',
                'mode' => 'live',
                'is_active' => 1,
            ],
        );

        $turnedOff = self::CREDENTIALS + ['status' => 0];
        $turnedOff['status'] = 0;

        $this->repository()->updateWhere(
            params: ['key_name' => 'nexmo', 'settings_type' => 'sms_config'],
            data: ['live_values' => $turnedOff, 'test_values' => $turnedOff, 'is_active' => 0],
        );

        $row = $this->row('nexmo');

        $this->assertNotNull($row);
        $this->assertSame($turnedOff, $row->live_values, 'the second screen path -- turning another gateway off -- did not write its blob');
        $this->assertSame(0, (int) $row->is_active);
        $this->assertSame(1, Setting::query()->where('key_name', 'nexmo')->count(), 'the update made a second row instead of changing the one that existed');
    }

    public function test_a_value_that_is_already_text_is_written_unchanged(): void
    {
        $this->repository()->updateOrInsert(
            params: ['key_name' => 'manual', 'settings_type' => 'sms_config'],
            data: [
                'id' => Str::uuid()->toString(),
                'key_name' => 'manual',
                'live_values' => json_encode(self::CREDENTIALS),
                'test_values' => null,
                'settings_type' => 'sms_config',
                'mode' => 'test',
                'is_active' => 0,
            ],
        );

        $row = $this->row('manual');

        $this->assertNotNull($row);
        $this->assertSame(self::CREDENTIALS, $row->live_values, 'a caller that encoded the blob itself must not have it encoded twice');
        $this->assertNull($row->test_values, 'a null blob became something else');
    }
}
