<?php

namespace Tests\Feature\Settings;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\SalesChannels\Exceptions\ChannelRateLimitedException;
use App\Services\SalesChannels\Support\ChannelOperations;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsOdooWorld;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\TestCase;

/** How long Odoo is waited for, how often it is asked again and how often it may be asked: each figure once one way and once the other. A stand-in answers for Odoo. */
class TheFiguresOfTheOdooConnectionAreHeardTest extends TestCase
{
    use BuildsOdooWorld;
    use BuildsSalesChannelSchema;

    /** @var list<array<string, mixed>> */
    private array $asked = [];

    private SalesChannelAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSalesChannelSchema();
        Http::preventStrayRequests();
        Sleep::fake();
        Cache::flush();
        ChannelOperations::flush();
        $this->travelTo(CarbonImmutable::parse('2026-11-16 09:00:00 UTC'));
        config(['odoo.enabled' => true]);
        $this->account = $this->odooConnection();
    }

    #[DataProvider('waits')]
    public function test_odoo_is_waited_for_as_long_as_the_configuration_says(string $setting): void
    {
        $this->odooAnswers(status: 200);
        foreach ([7, 21] as $seconds) {
            config(["odoo.$setting" => $seconds]);
            $this->ask();
        }

        $this->assertSame([7, 21], array_map(static fn (array $options): int => (int) $options[$setting], $this->asked));
    }

    public static function waits(): array
    {
        return ['for the line' => ['connect_timeout'], 'for the answer' => ['timeout']];
    }

    public function test_a_question_that_failed_is_asked_again_as_often_as_the_configuration_says(): void
    {
        $this->odooAnswers(status: 503);
        config(['odoo.retries' => 0]);
        $this->ask();
        $once = count($this->asked);
        config(['odoo.retries' => 2]);
        $this->ask();

        $this->assertSame([1, 3], [$once, count($this->asked) - $once]);
    }

    public function test_odoo_is_asked_no_more_often_than_the_configuration_says(): void
    {
        $this->odooAnswers(status: 200);
        $askedBeforeTheStop = function (int $most, int $seconds): int {
            Cache::flush();
            $this->asked = [];
            config(['odoo.rate_limits.default' => ['max' => $most, 'per_seconds' => $seconds]]);
            for ($minute = 0; $minute < 4; $minute++) {
                try {
                    $this->ask();
                } catch (ChannelRateLimitedException) {
                    break;
                }
                $this->travel(1)->minutes();
            }
            $this->travelTo(CarbonImmutable::parse('2026-11-16 09:00:00 UTC'));

            return count($this->asked);
        };

        $this->assertSame([2, 3], [$askedBeforeTheStop(2, 3600), $askedBeforeTheStop(3, 3600)], 'two an hour and three an hour');
        $this->assertSame(4, $askedBeforeTheStop(2, 60), 'two a minute');
    }

    private function ask(): void
    {
        app(OdooClient::class)->searchRead($this->account, 'account.account', [], ['id']);
    }

    private function odooAnswers(int $status): void
    {
        Http::fake(function (Request $request, array $options) use ($status): mixed {
            $this->asked[] = $options;

            return Http::response($status === 200 ? $this->odooXml([['id' => 4]]) : '', $status);
        });
    }
}
