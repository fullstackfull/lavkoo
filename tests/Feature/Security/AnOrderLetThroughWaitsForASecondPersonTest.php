<?php

namespace Tests\Feature\Security;

use App\Models\ChannelAttentionReview;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\SecondApprover;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use App\Services\Storefront\StorefrontLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\BuildsStorefrontDecisionTables;
use Tests\Support\CreatesChannelAccounts;
use Tests\Support\CreatesChannelRecords;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * l:333, "stock release ... needs dual approval": a marketplace order that waits because its market had stopped, let through by a person.
 *
 * The screen has always asked why in a field of its own, so that note is the reason the second person reads and it is asked for once.
 * The other place goods are let go from is the page of a shipment ({@see AShipmentSentByHandWaitsForASecondPersonTest}).
 */
class AnOrderLetThroughWaitsForASecondPersonTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use BuildsStorefrontDecisionTables;
    use CreatesChannelAccounts;
    use CreatesChannelRecords;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_stock_releases';

    private int $asker;

    private ExternalOrderMapping $order;

    private ExternalOrderMapping $otherOrder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        $this->letTheAdministratorsIn();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: StorefrontLifecycle::settingName(country: ''));
        config([
            'gcc.storefronts.enabled' => true,
            OrderPlacedAfterTheStop::SETTING => OrderPlacedAfterTheStop::HELD_FOR_A_PERSON,
            'sales_channels.managed_dispatch_enabled' => true,
            'sales_channels.buyer_data_transfer_enabled' => true,
        ]);
        $account = $this->trendyolAccount();
        $account->forceFill([
            'settings' => ['shipment_creation' => 'app'] + (array) $account->settings,
            'capability_approvals' => ['buyer_data_transfer' => ['by' => 1, 'reason' => 'owner approved']] + (array) $account->capability_approvals,
        ])->save();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00'));
        app(StorefrontLifecycle::class)
            ->pause(country: 'SA', mode: StorefrontLifecycle::BROWSE_ONLY, by: 'The head of the operations team', reason: 'Decision of the meeting');
        $this->travelTo(CarbonImmutable::parse('2026-11-20 14:35:00'));
        $this->order = $this->boughtLate(account: $account, number: 'BOUGHT-LATE-1');
        $this->otherOrder = $this->boughtLate(account: $account, number: 'BOUGHT-LATE-2');
        $this->asker = $this->anotherMaster();
    }

    /** @return array<string, string> */
    protected function whatItAlwaysAsked(): array
    {
        return ['note' => self::WHY];
    }

    /** @return array<string, string> */
    protected function theProof(): array
    {
        return $this->theirPassword() + $this->whatItAlwaysAsked();
    }

    /** @return array<string, string> */
    protected function theProofAndTheReason(): array
    {
        return $this->theProof();
    }

    /** @return array<string, string> */
    protected function theProofWithoutAReason(): array
    {
        return $this->theirPassword();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->letThrough(order: $this->order, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->letThrough(order: $this->otherOrder, typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->wasLetThrough(order: $this->order);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->wasLetThrough(order: $this->otherOrder);
    }

    protected function undoTheChange(): void
    {
        DB::table('channel_attention_reviews')->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets(self::POLICY, 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    public function test_the_second_person_reads_which_order_of_which_market_and_the_note_of_whoever_asked(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProof());

        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::StockRelease->workflow(), $request->workflow);
        $this->assertSame(['BOUGHT-LATE-1', 'SA', self::WHY], [$request->payload['about'], $request->country, $request->request_note]);
        $this->assertArrayNotHasKey('fields', $request->payload, 'the note is the reason, and not one more thing that changes');
    }

    /** What a person records about a row they looked at moves no goods, so it asks nothing it did not ask before. */
    public function test_the_other_steps_of_the_same_address_ask_for_neither(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();

        $statements = $this->statementsOf(fn () => $this->signedInAs($this->asker)->post($this->address(order: $this->order, step: 'review'), ['note' => self::WHY]));

        $this->assertNoApprovalWasRead(statements: $statements);
        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_the_form_asks_for_the_password_and_not_for_a_second_reason(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();

        $page = (string) $this->signedInAs($this->asker)->get(route('admin.sales-channels.attention'))->assertOk()->getContent();

        $this->assertStringContainsString('id="release-' . OrderPlacedAfterTheStop::ATTENTION_SOURCE . '-' . $this->order->id, $page);
        $this->assertStringNotContainsString('name="' . SecondApprover::REASON_FIELD . '"', $page);
    }

    private function boughtLate(SalesChannelAccount $account, string $number): ExternalOrderMapping
    {
        return $this->channelOrder($account, ['external_order_id' => $number, 'purchased_at' => CarbonImmutable::parse('2026-11-20 14:30:00')]);
    }

    /** @param array<string, string> $typed */
    private function letThrough(ExternalOrderMapping $order, array $typed): string
    {
        return $this->toldBy($this->signedInAs($this->asker)->post($this->address(order: $order, step: 'release'), $typed));
    }

    private function address(ExternalOrderMapping $order, string $step): string
    {
        return route('admin.sales-channels.attention.act', ['source' => OrderPlacedAfterTheStop::ATTENTION_SOURCE, 'id' => $order->id, 'action' => $step]);
    }

    private function wasLetThrough(ExternalOrderMapping $order): bool
    {
        return ChannelAttentionReview::query()->where('source_row_id', $order->id)->exists();
    }
}
