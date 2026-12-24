<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontDefault;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TellsHowACriticalChangeWaits;

/**
 * G-14, the store switch of ONE country: a storefront is made ready, opened, stopped and opened again, and the platform's default is moved, by
 * somebody who types why; and, by the shop's policy, only once a second person who may do the same for that country has agreed.
 *
 * The change of the storyline stops Kuwait. The reason these steps have always asked for is the reason the second person reads: nobody types
 * the same words twice.
 */
class AStorefrontStepWaitsForASecondPersonTest extends AdminStorefrontScreenTestCase
{
    use TellsHowACriticalChangeWaits;

    private const POLICY = 'second_approver_for_store_switches';

    private const GIVING_THE_DEFAULT_BACK = 'default.withdraw';

    private int $colleague;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheApprovalTables();
        $this->colleague = (int) DB::table('admins')->insertGetId([
            'name' => 'Another lifecycle admin', 'email' => 'lifecycle2@example.test', 'admin_role_id' => 11,
        ]);
        $this->meetThePrerequisitesOf('KW');
        $this->kuwaitIsBroughtTo(StorefrontLifecycle::ACTIVE);
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->theStopButtonSends(mode: StorefrontLifecycle::BROWSE_ONLY, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->theStopButtonSends(mode: StorefrontLifecycle::MAINTENANCE, typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->kuwait()['state'] === StorefrontLifecycle::PAUSED && $this->kuwait()['mode'] === StorefrontLifecycle::BROWSE_ONLY;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->kuwait()['mode'] === StorefrontLifecycle::MAINTENANCE;
    }

    protected function undoTheChange(): void
    {
        app(StorefrontLifecycle::class)->resume(country: 'KW', by: 'The head of the market', reason: self::WHY);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return self::LIFECYCLE_ADMIN;
    }

    protected function theSecondPerson(): int
    {
        return $this->colleague;
    }

    protected function whatItAlwaysAsked(): array
    {
        return $this->theProof();
    }

    protected function theProof(): array
    {
        return ['reason' => self::WHY];
    }

    protected function theProofAndTheReason(): array
    {
        return $this->theProof();
    }

    protected function theProofWithoutAReason(): array
    {
        return [];
    }

    /** @return array<string, array{0: string, 1: string, 2: ?string}> the step, the state it starts from, and the market its request belongs to */
    public static function everyOtherStep(): array
    {
        return [
            'ready' => ['ready', StorefrontLifecycle::DRAFT, 'KW'],
            'opened' => ['activate', StorefrontLifecycle::READY, 'KW'],
            'opened again' => ['resume', StorefrontLifecycle::PAUSED, 'KW'],
            // These two move what a visitor who named no country is served, which is every market's business and no single one's.
            'made the default' => ['default.change', StorefrontLifecycle::ACTIVE, null],
            'the default given back' => [self::GIVING_THE_DEFAULT_BACK, StorefrontLifecycle::ACTIVE, null],
        ];
    }

    #[DataProvider('everyOtherStep')]
    public function test_every_other_step_waits_in_the_name_of_its_market_and_is_taken_once_somebody_agreed(string $step, string $from, ?string $market): void
    {
        $this->kuwaitIsBroughtTo($from);
        if ($step === self::GIVING_THE_DEFAULT_BACK) {
            app(StorefrontDefault::class)->change(country: 'KW', by: 'The head of the market', reason: self::WHY);
        }
        $this->theShopAsksASecondPerson();
        $before = $this->theStorefrontsAsTheyAre();
        $take = fn () => $this->signedInAs(self::MASTER)
            ->post(route('admin.storefronts.' . $step, $step === self::GIVING_THE_DEFAULT_BACK ? [] : 'KW'), ['reason' => self::WHY, 'reference' => 'Minutes of the launch meeting']);

        $take();
        $this->assertSame($before, $this->theStorefrontsAsTheyAre(), 'the first attempt changes nothing');
        $this->assertSame($market, $this->theLastRequest()?->country);

        $second = $this->anotherMasterHere();
        $this->approvedBy($second);
        $this->assertSame($before, $this->theStorefrontsAsTheyAre());

        $take();
        $this->assertNotSame($before, $this->theStorefrontsAsTheyAre(), 'and what was approved is done when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** A step the lifecycle itself refuses is refused as it always was: a second person agrees to a change, and makes none possible. */
    public function test_an_approval_does_not_let_through_what_the_lifecycle_refuses(): void
    {
        $this->theShopAsksASecondPerson();
        $stopTheDefault = fn () => $this->signedInAs(self::MASTER)
            ->post(route('admin.storefronts.pause', 'SA'), ['mode' => StorefrontLifecycle::MAINTENANCE] + $this->theProof());

        $stopTheDefault();
        $this->approvedBy($this->anotherMasterHere());
        $stopTheDefault();

        $this->assertSame(StorefrontLifecycle::ACTIVE, app(StorefrontLifecycle::class)->statusOf('SA')['state']);
        $this->assertToastContains('would strand its own visitors');
    }

    private function theStopButtonSends(string $mode, array $typed): string
    {
        return $this->toldBy($this->signedInAs(self::LIFECYCLE_ADMIN)->post(route('admin.storefronts.pause', 'KW'), ['mode' => $mode] + $typed));
    }

    private function anotherMasterHere(): int
    {
        return (int) DB::table('admins')->insertGetId(['name' => 'Another master', 'email' => 'master2@example.test', 'admin_role_id' => 1]);
    }

    /** @return array<string, mixed> */
    private function kuwait(): array
    {
        return app(StorefrontLifecycle::class)->statusOf('KW');
    }

    /** Through the service, as the screens take it there, from wherever it is. */
    private function kuwaitIsBroughtTo(string $state): void
    {
        DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->delete();
        clearWebConfigCacheKeys();
        $lifecycle = app(StorefrontLifecycle::class);
        $steps = [
            StorefrontLifecycle::READY => fn () => $lifecycle->markReady(country: 'KW', by: 'The head of the market', reason: self::WHY),
            StorefrontLifecycle::ACTIVE => fn () => $lifecycle->activate(country: 'KW', by: 'The head of the market', reference: 'Minutes of the launch meeting', reason: self::WHY),
            StorefrontLifecycle::PAUSED => fn () => $lifecycle->pause(country: 'KW', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the market', reason: self::WHY),
        ];

        foreach (array_slice($steps, 0, $state === StorefrontLifecycle::DRAFT ? 0 : 1 + array_search($state, array_keys($steps), true)) as $step) {
            $step();
        }
    }

    /** @return array<string, string> */
    private function theStorefrontsAsTheyAre(): array
    {
        return DB::table('business_settings')->where('type', 'like', 'storefront_%')->orderBy('type')->pluck('value', 'type')->all();
    }
}
