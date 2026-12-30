<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Checks\CheckRunner;
use App\Services\Monitoring\Checks\InstallationCheck;
use App\Services\Monitoring\InstallationReading;
use App\Services\Security\PublishedKeys;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Passport;
use League\OAuth2\Server\ResourceServer;
use ReflectionClassConstant;
use RuntimeException;
use Tests\TestCase;

/** A shop on a key everybody has, in another mode than live, or without its worker and its clock is told so in red and in plain words, and no key is ever part of what is told. */
class TheMonitoringSaysHowTheServerIsSetUpTest extends TestCase
{
    private string $keys;

    private string $filesOfPassport;

    protected function setUp(): void
    {
        parent::setUp();
        session(['local' => 'en']);
        $this->keys = sys_get_temp_dir() . '/keys-of-a-shop-' . bin2hex(random_bytes(4));
        File::makeDirectory($this->keys);
        $this->filesOfPassport = (string) Passport::$keyPath;
        Passport::loadKeysFrom($this->keys);
        config(['app.key' => 'base64:' . base64_encode(random_bytes(32)), 'app.mode' => 'live', 'app.debug' => false, 'app.url' => 'https://shop.example', 'passport.private_key' => null, 'passport.public_key' => null, 'queue.default' => 'sync']);
    }

    protected function tearDown(): void
    {
        Passport::$keyPath = $this->filesOfPassport ?: null;
        File::deleteDirectory($this->keys);
        parent::tearDown();
    }

    public function test_the_key_of_the_example_file_is_known_as_the_public_one(): void
    {
        preg_match('/^APP_KEY=(\S+)/m', (string) file_get_contents(base_path('.env.example')), $published);
        if (($published[1] ?? '') !== '') {
            config(['app.key' => $published[1]]);
            $this->assertSame(PublishedKeys::PUBLISHED, PublishedKeys::appKey());
            $this->assertSame('failing', app(InstallationCheck::class)->run()->status);
        }

        config(['app.key' => '']);
        $this->assertSame(PublishedKeys::MISSING, PublishedKeys::appKey());
    }

    /** The documents of the repository are not on the server, so what has to be done is said where it is missing. */
    public function test_what_has_to_be_done_is_said_and_no_document_is_named(): void
    {
        config(['app.key' => '', 'monitoring.backup.directory' => null]);
        Http::fake(['*' => Http::response('APP_KEY=', 200)]);

        $points = collect(app(InstallationReading::class)->whole())->keyBy('key');

        $this->assertStringContainsString('APP_KEY', $points['key_of_the_shop']['step']);
        $this->assertStringContainsString('PASSPORT_PRIVATE_KEY', $points['signing_key_of_the_apps']['step']);
        foreach (['app/Services/Monitoring/InstallationReading.php', 'app/Services/Monitoring/Panels/DeploymentsPanel.php', 'resources/views/admin-views/monitoring/sections/backups.blade.php'] as $file) {
            $this->assertStringNotContainsString('.md', File::get(base_path($file)), $file);
        }
    }

    public function test_the_signing_pair_is_judged_by_its_modulus_wherever_it_comes_from(): void
    {
        $this->assertSame(PublishedKeys::MISSING, PublishedKeys::signingKey());

        [$private, $public] = $this->pair();
        file_put_contents($this->keys . '/oauth-private.key', $private);
        file_put_contents($this->keys . '/oauth-public.key', $public);
        $this->assertSame([PublishedKeys::OWN, false], [PublishedKeys::signingKey(), PublishedKeys::signingKeyStandsInTheConfiguration()]);

        file_put_contents($this->keys . '/oauth-public.key', $this->pair()[1]);
        $this->assertSame(PublishedKeys::BROKEN, PublishedKeys::signingKey());

        config(['passport.private_key' => str_replace("\n", '\\n', $private), 'passport.public_key' => $public]);
        $this->assertSame([PublishedKeys::OWN, true], [PublishedKeys::signingKey(), PublishedKeys::signingKeyStandsInTheConfiguration()]);
    }

    /** Where a shop still tracks the pair, the fingerprint has to be that one's: read from the public half only. */
    public function test_a_tracked_signing_key_is_a_known_one(): void
    {
        $tracked = storage_path('oauth-public.key');
        $known = (new ReflectionClassConstant(PublishedKeys::class, 'SIGNING_KEYS'))->getValue();
        $this->assertNotSame([], $known);

        exec('git -C ' . escapeshellarg(base_path()) . ' ls-files storage/oauth-public.key 2>/dev/null', $found);
        if ($found !== []) {
            $this->assertContains(hash('sha256', openssl_pkey_get_details(openssl_pkey_get_public(file_get_contents($tracked)))['rsa']['n']), $known);
        }
    }

    public function test_the_mode_and_the_error_pages_are_dangers_and_a_shop_in_order_has_none(): void
    {
        [$private, $public] = $this->pair();
        config(['passport.private_key' => $private, 'passport.public_key' => $public]);
        $this->assertSame([], app(InstallationReading::class)->dangers());
        $this->assertSame('ok', app(InstallationCheck::class)->run()->status);

        config(['app.mode' => 'dev', 'app.debug' => true]);
        $this->assertSame(['mode_of_the_shop', 'error_pages'], array_column(app(InstallationReading::class)->dangers(), 'key'));
        $this->assertSame('failing', app(InstallationCheck::class)->run()->status);
        $this->assertContains('installation', app(CheckRunner::class)->keys());
    }

    public function test_without_a_queue_the_owner_hears_that_customers_wait(): void
    {
        $said = collect(app(InstallationReading::class)->atOnce())->pluck('says', 'key');

        $this->assertSame('E-mails and messages are sent while the customer waits for the page, because no queue is set', $said['waiting_tasks']);
        $this->assertArrayHasKey('planned_tasks', $said->all());
    }

    public function test_a_database_and_a_cache_that_do_not_answer_are_the_first_things_said(): void
    {
        config(['database.connections.away' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'never-said-aloud'], 'cache.stores.away' => ['driver' => 'database', 'table' => 'cache', 'connection' => 'away']]);
        $this->assertSame([['the_database', 'good'], ['the_store_of_the_cache', 'good']], $this->firstTwo());

        $before = [config('database.default'), config('cache.default')];
        config(['database.default' => 'away', 'cache.default' => 'away']);
        try {
            $this->assertSame([['the_database', 'bad'], ['the_store_of_the_cache', 'bad']], $this->firstTwo());
            $this->assertSame(1, Artisan::call('shop:status', ['--offline' => true, '--lang' => 'en']));
            $this->assertStringContainsString('The database does not answer, so the shop is down', $said = Artisan::output());
            $this->assertStringNotContainsString('never-said-aloud', $said);
        } finally {
            config(['database.default' => $before[0], 'cache.default' => $before[1]]);
        }
    }

    public function test_the_modules_are_read_without_the_cache_and_its_failure_stands_in_the_log(): void
    {
        $asked = getModuleAssetsProcessingDirectory();
        Cache::shouldReceive('rememberForever')->andThrow(new RuntimeException('the store is away'));
        Log::shouldReceive('error')->once()->withArgs(fn (string $said): bool => str_contains($said, 'the store is away'));

        $this->assertSame([$asked, $asked], [getModuleAssetsProcessingDirectory(), getModuleAssetsProcessingDirectory()]);
    }

    /** What nobody wrote again since a change is still locked with the old key, so the steps never take it away. */
    public function test_the_steps_for_another_key_leave_the_old_value_in_its_place(): void
    {
        $steps = (string) file_get_contents(base_path('docs/operations/keys.md'));

        $this->assertStringContainsString('Leave `APP_PREVIOUS_KEYS` where it is, for good', $steps);
        $this->assertDoesNotMatchRegularExpression('/(take|remove|delete)[^.]*APP_PREVIOUS_KEYS/i', $steps);
        $this->assertArrayHasKey('previous_keys', config('app'));
    }

    public function test_the_command_tells_the_owner_in_both_languages_and_no_secret(): void
    {
        [$private, $public] = $this->pair();
        config(['passport.private_key' => $private, 'passport.public_key' => $public, 'database.connections.mysql.password' => 'never-said-aloud']);
        Http::fake(['shop.example/.env' => Http::response('', 200), 'shop.example' => Http::response('page', 200, ['Content-Encoding' => 'gzip']), 'shop.example/*' => Http::response('', 403)]);

        $this->assertSame(1, Artisan::call('shop:status', ['--lang' => 'en']));
        $english = Artisan::output();
        Artisan::call('shop:status', ['--lang' => 'ar']);
        $arabic = Artisan::output();

        $this->assertStringContainsString('The pages are sent compressed', $english);
        $this->assertStringContainsString('hands out files nobody should get: .env', $english);
        $this->assertStringContainsString('The shop runs live', $english);
        $this->assertStringContainsString('المتجر يعمل في الوضع الحقيقي', $arabic);
        foreach ([config('app.key'), 'never-said-aloud', substr($private, 100, 40), 'PRIVATE KEY', 'BEGIN'] as $secret) {
            $this->assertStringNotContainsString($secret, $english . $arabic);
        }
        Http::assertNotSent(fn ($request): bool => $request->method() !== 'HEAD' && !in_array($request->url(), ['https://shop.example', 'https://shop.example/'], true));
    }

    public function test_a_pair_the_owner_wrote_into_the_configuration_is_the_one_passport_takes(): void
    {
        [$private, $public] = $this->pair();
        config(['passport.private_key' => str_replace("\n", '\\n', $private), 'passport.public_key' => str_replace("\n", '\\n', $public)]);

        $this->assertSame(PublishedKeys::OWN, PublishedKeys::signingKey());
        $this->assertNotNull($this->app->make(ResourceServer::class));
        $this->assertSame([], File::files($this->keys));
    }

    /** @return list<array{0: string, 1: string}> */
    private function firstTwo(): array
    {
        return array_map(static fn (array $point): array => [$point['key'], $point['state']], array_slice(app(InstallationReading::class)->atOnce(), 0, 2));
    }

    /** @return array{0: string, 1: string} */
    private function pair(): array
    {
        $pair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($pair, $private);

        return [$private, openssl_pkey_get_details($pair)['key']];
    }
}
