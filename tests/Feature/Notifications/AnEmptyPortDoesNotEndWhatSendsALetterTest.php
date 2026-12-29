<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Providers\MailConfigServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The mail settings of the panel may be saved without a port. The mailer took the empty word for one and could not even be built, which nobody who sends a letter after the act looks for: the points
 * of a customer were turned into money, and what they saw was an error.
 */
class AnEmptyPortDoesNotEndWhatSendsALetterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Cache::flush();
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    /** @return array<string, array{string|int|null, int}> what the panel holds, and the port the letter goes to: the mailer's own where none is said */
    public static function ports(): array
    {
        return ['empty' => ['', 465], 'not said' => [null, 465], 'as the panel saves it' => ['587', 587], 'a number' => [2525, 2525]];
    }

    #[DataProvider('ports')]
    public function test_the_mailer_is_built_whatever_was_saved_as_its_port(string|int|null $saved, int $port): void
    {
        DB::table('business_settings')->insert(['type' => 'mail_config', 'value' => json_encode([
            'status' => 1, 'name' => 'A shop', 'host' => '127.0.0.1', 'driver' => 'smtp', 'port' => $saved, 'username' => null, 'email_id' => 'shop@world.test', 'encryption' => null, 'password' => null,
        ])]);

        (new MailConfigServiceProvider($this->app))->boot();
        Mail::purge(config('mail.driver'));

        self::assertSame($port, Mail::mailer(config('mail.driver'))->getSymfonyTransport()->getStream()->getPort());
    }
}
