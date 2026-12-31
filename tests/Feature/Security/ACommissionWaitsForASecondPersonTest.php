<?php

namespace Tests\Feature\Security;

use App\Services\Approvals\GuardedAction;
use App\Services\Marketplace\CommissionEngine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/** What the marketplace takes of a sale is what its sellers are paid, so an owner may ask that two people agree to every change of it. */
class ACommissionWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const RULES = '/admin/marketplace/commission-rules';

    private const RULE = ['label' => 'Everything', 'scope_type' => CommissionEngine::SCOPE_GLOBAL, 'rate_type' => CommissionEngine::RATE_PERCENTAGE, 'priority' => 10, 'is_active' => 1];

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        $this->buildAuditLogTable();
        Schema::dropIfExists('commission_rules');
        (require database_path('installation-tables/2026_08_09_400001_create_commission_rules_table.php'))->up();
        Schema::create('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->decimal('sales_commission_percentage', 8, 2)->nullable();
            $table->string('f_name');
            $table->string('l_name');
            $table->softDeletes();
            $table->timestamps();
        });
        DB::table('sellers')->insert(['id' => 1, 'f_name' => 'The', 'l_name' => 'shop']);
        foreach (array_diff(['image', 'image_storage_type'], Schema::getColumnListing('shops')) as $column) {
            Schema::table('shops', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        $this->undoTheChange();
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->withTheRate(rate: 5, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->withTheRate(rate: 1, typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->theRate() === 5.0;
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->theRate() === 1.0;
    }

    protected function undoTheChange(): void
    {
        DB::table('commission_rules')->updateOrInsert(['id' => 1], ['percentage' => 10] + self::RULE);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets('second_approver_for_commission_rates', 1);
    }

    protected function theOneWhoAsks(): int
    {
        return $this->asker;
    }

    protected function theSecondPerson(): int
    {
        return self::FIRST_ADMIN;
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>, 4: string|null}> how, where, what its form sends, what the second person reads and of whom */
    public static function everyWayToChangeWhatIsTaken(): array
    {
        return [
            'another rule' => [
                'post', self::RULES, ['percentage' => 3] + self::RULE,
                ['is_active' => true, 'label' => 'Everything', 'scope_type' => 'global', 'rate_type' => 'percentage', 'percentage' => '3', 'priority' => '10'], null,
            ],
            'a rule that is switched off' => ['post', self::RULES . '/1/toggle', ['is_active' => 0], ['is_active' => false], 'Everything · 10%'],
            'a rule that is deleted' => ['delete', self::RULES . '/1', [], [], 'Everything · 10%'],
            'the own rate of a seller' => [
                'post', '/admin/vendors/sales-commission-update/1', ['commission_status' => 1, 'commission' => 2], ['its_own_commission' => true, 'commission' => '2'], 'The shop',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $read
     */
    #[DataProvider('everyWayToChangeWhatIsTaken')]
    public function test_every_change_of_what_is_taken_waits(string $how, string $address, array $fields, array $read, ?string $about): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $before = $this->whatIsTaken();

        $this->signedInAs($this->asker)->{$how}($address, $fields + $this->theProofAndTheReason());
        $this->assertSame($before, $this->whatIsTaken(), 'the first attempt changes nothing');
        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::CommissionRate->workflow(), $request->workflow);
        $this->assertEquals($read, $request->payload['shown'] ?? []);
        $this->assertSame($about, $request->payload['about'] ?? null);

        $this->approvedBy(self::FIRST_ADMIN);
        $this->signedInAs($this->asker)->{$how}($address, $fields + $this->theirPassword());
        $this->assertNotSame($before, $this->whatIsTaken(), 'what was approved is done when it is asked for again');
    }

    public function test_the_settings_of_a_seller_are_no_way_around_it(): void
    {
        $this->theShopAsksASecondPerson();
        $before = $this->whatIsTaken();

        $this->signedInAs($this->asker)->post('/admin/vendors/update_setting/1', ['commission_status' => 1, 'commission' => 2]);

        $this->assertSame($before, $this->whatIsTaken());
    }

    /** @param array<string, string> $typed */
    private function withTheRate(int $rate, array $typed): string
    {
        return $this->toldBy($this->signedInAs($this->asker)->put(self::RULES . '/1', ['percentage' => $rate] + self::RULE + $typed));
    }

    private function theRate(): float
    {
        return (float) DB::table('commission_rules')->where('id', 1)->value('percentage');
    }

    private function whatIsTaken(): string
    {
        return DB::table('commission_rules')->orderBy('id')->get(['id', 'percentage', 'is_active'])->toJson() . DB::table('sellers')->orderBy('id')->pluck('sales_commission_percentage')->toJson();
    }
}
