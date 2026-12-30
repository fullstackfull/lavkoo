<?php

namespace Tests\Feature\Security;

use App\Models\BusinessSetting;
use App\Services\Settings\StoredCredentials;
use App\Services\Settings\StoredKeyConversion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AI\app\Models\AISetting;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\UsesAnApplicationKeyOfItsOwn;
use Tests\TestCase;

/**
 * The keys of the mail, push, sign-in, map, storage and AI providers are stored encrypted from one step of the owner on, are read in both
 * forms, and go back in one step. No update does it.
 */
class TheKeysOfTheProvidersAreEncryptedInOneStepTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use UsesAnApplicationKeyOfItsOwn;

    private const SECRETS = ['mail-secret', 'google-secret', 'map-secret', 'ai-secret'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        $this->buildAuditLogTable();
        $this->useAnApplicationKeyOfItsOwn();
        Schema::dropIfExists('ai_settings');
        Schema::create('ai_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('ai_name');
            $table->text('api_key');
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
        });
        DB::table('ai_settings')->insert(['ai_name' => 'OpenAI', 'api_key' => 'ai-secret', 'status' => 1]);
        foreach ([
            'mail_config' => json_encode(['status' => 1, 'host' => 'mail.shop.test', 'password' => 'mail-secret']),
            'social_login' => json_encode([['login_medium' => 'google', 'client_id' => 'google-client', 'client_secret' => 'google-secret', 'status' => 1]]),
            'map_api_key_server' => 'map-secret',
            'recaptcha' => json_encode(['status' => 0, 'site_key' => '', 'secret_key' => '']),
            'company_name' => 'A shop',
        ] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ai_settings');

        parent::tearDown();
    }

    public function test_one_step_encrypts_every_key_and_everybody_reads_on(): void
    {
        $asItWas = $this->stored();

        $this->artisan('gcc:stored-keys encrypt')->expectsOutputToContain('Dry run: nothing was written. 4 place(s)')->assertSuccessful();
        $this->assertSame($asItWas, $this->stored());

        $command = $this->artisan('gcc:stored-keys encrypt --apply');
        array_map(static fn (string $secret) => $command->doesntExpectOutputToContain($secret), self::SECRETS);
        $command->assertSuccessful()->run();

        $this->assertNoSecretIsReadable();
        $this->assertStringContainsString('mail.shop.test', $this->rowOf('mail_config'), 'what is no key stays readable');
        $this->assertEverybodyReads(mail: 'mail-secret');

        $this->artisan('gcc:stored-keys decrypt --apply')->assertSuccessful();
        $this->assertSame($asItWas, $this->stored());
        $this->assertSame(['settings.stored_keys_encrypted', 'settings.stored_keys_decrypted'], DB::table('audit_logs')->where('action', 'like', 'settings.stored_keys%')->orderBy('id')->pluck('action')->all());
    }

    public function test_a_key_saved_after_the_step_is_encrypted_by_every_way_of_saving(): void
    {
        $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();

        BusinessSetting::query()->where(['type' => 'mail_config'])->update(['value' => json_encode(['status' => 1, 'host' => 'mail.shop.test', 'password' => 'new-secret'])]);
        BusinessSetting::query()->updateOrInsert(['type' => 'map_api_key_server'], ['value' => 'new-secret']);
        BusinessSetting::updateOrCreate(['type' => 'recaptcha'], ['value' => json_encode(['status' => 1, 'site_key' => 'site', 'secret_key' => 'new-secret'])]);
        BusinessSetting::query()->insert(['type' => 'apple_login', 'value' => json_encode([['client_secret' => 'new-secret']])]);
        AISetting::query()->first()->update(['api_key' => 'new-secret']);
        clearWebConfigCacheKeys();

        $this->assertStringNotContainsString('new-secret', json_encode($this->stored()));
        $this->assertSame('new-secret', getWebConfig('mail_config')['password']);
        $this->assertSame('new-secret', getWebConfig('map_api_key_server'));
        $this->assertSame('new-secret', getWebConfig('recaptcha')['secret_key']);
        $this->assertSame('new-secret', getWebConfig('apple_login')[0]['client_secret']);
        $this->assertSame('new-secret', AISetting::query()->first()->api_key);

        $row = BusinessSetting::query()->where('type', 'recaptcha')->first();
        $this->assertFalse($row->update(['value' => $row->value]) && $row->wasChanged('value'), 'the same key saved again is no change');
    }

    /** An update of the shop brings this code and touches no row; a shop may also hold both forms at once. */
    public function test_nothing_changes_until_the_owner_takes_the_step(): void
    {
        $asItWas = $this->stored();
        BusinessSetting::query()->where(['type' => 'map_api_key_server'])->update(['value' => 'map-secret']);
        AISetting::query()->first()->update(['api_key' => 'ai-secret']);

        $this->assertSame($asItWas, $this->stored());
        $this->assertEverybodyReads(mail: 'mail-secret');
        $this->assertSame(['plain' => 4, 'encrypted' => 0, 'unreadable' => 0, 'refusal' => null], app(StoredKeyConversion::class)->state());

        DB::table('business_settings')->where('type', 'mail_config')->update(['value' => app(StoredCredentials::class)->sealedText(text: $this->rowOf('mail_config'))]);
        clearWebConfigCacheKeys();
        $this->assertEverybodyReads(mail: 'mail-secret');
    }

    /** The older switch of the payment and SMS keys was set for those. It does not reach the others. */
    public function test_a_save_encrypts_nothing_without_the_step_even_where_the_older_switch_is_on(): void
    {
        config([StoredCredentials::SWITCH => true]);

        $this->saveTheMail(host: 'other.shop.test', password: 'mail-secret');
        AISetting::query()->first()->update(['status' => 0, 'api_key' => 'ai-secret']);

        $this->assertStringContainsString('mail-secret', $this->rowOf('mail_config'));
        $this->assertSame('ai-secret', DB::table('ai_settings')->value('api_key'));
    }

    public function test_a_save_that_does_not_change_the_key_leaves_it_as_it_lies(): void
    {
        $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();
        $sealed = json_decode($this->rowOf('mail_config'), true)['password'];

        foreach (['by the model', 'by the query'] as $number => $way) {
            $this->saveTheMail(host: "host-{$number}.shop.test", password: 'mail-secret', byTheModel: $way === 'by the model');

            $stored = json_decode($this->rowOf('mail_config'), true);
            $this->assertSame(["host-{$number}.shop.test", $sealed], [$stored['host'], $stored['password']], $way);
        }

        $this->saveTheMail(host: 'mail.shop.test', password: '');
        $this->assertSame('', json_decode($this->rowOf('mail_config'), true)['password'], 'the owner takes a key away by saving the field empty');
    }

    /** The form shows an empty field for a key this APP_KEY does not open. Saving the page is not a wish to lose it. */
    public function test_a_save_does_not_throw_away_a_key_that_cannot_be_opened(): void
    {
        $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();
        $sealed = json_decode($this->rowOf('mail_config'), true)['password'];
        $sealedAi = DB::table('ai_settings')->value('api_key');
        $this->useTheApplicationKey(key: 'base64:' . base64_encode(random_bytes(32)));

        $this->saveTheMail(host: 'other.shop.test', password: '');
        $this->saveTheMail(host: 'third.shop.test', password: '', byTheModel: false);
        AISetting::query()->first()->update(['status' => 0, 'api_key' => '']);

        $this->assertSame($sealed, json_decode($this->rowOf('mail_config'), true)['password']);
        $this->assertSame($sealedAi, DB::table('ai_settings')->value('api_key'));

        $this->saveTheMail(host: 'mail.shop.test', password: 'new-secret');
        $this->assertSame('new-secret', json_decode(BusinessSetting::query()->where('type', 'mail_config')->first()->value, true)['password']);
    }

    public function test_a_shop_on_the_example_key_is_refused_and_told(): void
    {
        preg_match('/^APP_KEY=(\S+)$/m', (string) file_get_contents(base_path('.env.example')), $published);
        $this->useTheApplicationKey(key: $published[1]);
        $asItWas = $this->stored();

        $this->artisan('gcc:stored-keys encrypt --apply')->expectsOutputToContain('Refusing to encrypt')->assertFailed();

        $this->assertSame($asItWas, $this->stored());
        $this->assertStringContainsString('APP_KEY', $this->plate());
    }

    public function test_after_a_change_of_the_app_key_a_key_is_empty_and_is_not_thrown_away(): void
    {
        $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();
        $this->useTheApplicationKey(key: 'base64:' . base64_encode(random_bytes(32)));
        clearWebConfigCacheKeys();
        $asItWas = $this->stored();

        $this->assertSame('', getWebConfig('mail_config')['password']);
        $this->artisan('gcc:stored-keys decrypt --apply')->expectsOutputToContain('does not open')->assertFailed();
        $this->assertSame(array_diff_key($asItWas, [StoredCredentials::TURNED_ON => true]), $this->stored());
        $this->assertSame(4, app(StoredKeyConversion::class)->state()['unreadable']);
    }

    public function test_the_page_says_how_the_keys_are_stored(): void
    {
        $this->assertStringContainsString('gcc:stored-keys encrypt', $this->plate());
        $this->artisan('gcc:stored-keys encrypt --apply')->assertSuccessful()->run();
        $this->assertStringNotContainsString('gcc:stored-keys encrypt', $this->plate());
        $this->assertMatchesRegularExpression('/id="stored_keys_encrypted" value="4"/', $this->plate());
    }

    private function saveTheMail(string $host, string $password, bool $byTheModel = true): void
    {
        $value = ['value' => json_encode(['status' => 1, 'host' => $host, 'password' => $password])];
        $row = BusinessSetting::query()->where(['type' => 'mail_config']);
        $byTheModel ? $row->first()->update($value) : $row->update($value);
    }

    private function plate(): string
    {
        return view('admin-views.system-setup.partials._how-the-keys-are-stored', ['storedKeys' => app(StoredKeyConversion::class)->state()])->render();
    }

    private function assertEverybodyReads(string $mail): void
    {
        clearWebConfigCacheKeys();
        $this->assertSame($mail, getWebConfig('mail_config')['password']);
        $this->assertSame('google-secret', getWebConfig('social_login')[0]['client_secret']);
        $this->assertSame('map-secret', getWebConfig('map_api_key_server'));
        $this->assertSame('map-secret', BusinessSetting::query()->where('type', 'map_api_key_server')->value('value'));
        $this->assertSame('ai-secret', AISetting::query()->first()->api_key);
        $this->assertSame('A shop', getWebConfig('company_name'));
    }

    private function assertNoSecretIsReadable(): void
    {
        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($this->stored()));
        }
    }

    private function rowOf(string $type): string
    {
        return DB::table('business_settings')->where('type', $type)->value('value');
    }

    /** @return array<string, string> */
    private function stored(): array
    {
        return DB::table('business_settings')->orderBy('type')->pluck('value', 'type')->all() + ['ai' => DB::table('ai_settings')->value('api_key')];
    }
}
