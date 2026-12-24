<?php

namespace Tests\Feature\Security;

use App\Services\Approvals\GuardedAction;
use CreateOfflinePaymentMethodsTable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\TestCase;

/**
 * l:333, "settlement destination ... needs dual approval": the account a customer is told to transfer the money of an order to.
 *
 * An offline payment method is that account, written by hand: whoever changes its number sends every transfer after it somewhere else. The change of
 * the storyline is another number on the same method; adding one, removing one and switching one on or off are driven through the same steps below.
 */
class ATransferAccountChangeWaitsForASecondPersonTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsFulfillmentSchema;
    use TellsHowACriticalChangeWaits;

    private const FIRST_ADMIN = 1;

    private const POLICY = 'second_approver_for_settlement_destinations';

    private const METHODS = '/admin/third-party/offline-payment-method/';

    private const NUMBER_BEFORE = 'SA00-BEFORE';

    private const NEW_NUMBER = 'SA00-AFTER';

    private const SOME_OTHER_NUMBER = 'SA00-ELSEWHERE';

    private int $asker;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openThePanel();
        $this->buildAuditLogTable();
        class_exists(CreateOfflinePaymentMethodsTable::class, false) || require_once database_path('migrations/2023_08_03_105256_create_offline_payment_methods_table.php');
        (new CreateOfflinePaymentMethodsTable())->up();
        $this->undoTheChange();
        $this->asker = $this->anotherMaster();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->toldBy($this->sent(address: 'update/1', fields: self::anAccount(number: self::NEW_NUMBER), typed: $typed));
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->toldBy($this->sent(address: 'update/1', fields: self::anAccount(number: self::SOME_OTHER_NUMBER), typed: $typed));
    }

    protected function theChangeIsMade(): bool
    {
        return str_contains($this->theMethods(), self::NEW_NUMBER);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return str_contains($this->theMethods(), self::SOME_OTHER_NUMBER);
    }

    protected function undoTheChange(): void
    {
        DB::table('offline_payment_methods')->updateOrInsert(['id' => 1], [
            'method_name' => 'Transfer to our bank', 'status' => 1, 'method_informations' => json_encode([]),
            'method_fields' => json_encode([['input_name' => 'iban', 'input_data' => self::NUMBER_BEFORE]]),
        ]);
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

    /** @return array<string, array{0: string, 1: array<string, mixed>}> the address, and what its form sends */
    public static function everyWayToChangeWhereTheMoneyGoes(): array
    {
        return [
            'another account' => ['add', self::anAccount(number: self::NEW_NUMBER)],
            'another number on an account' => ['update/1', self::anAccount(number: self::NEW_NUMBER)],
            'an account that is no longer offered' => ['update-status', ['id' => 1]],
            'an account that is taken away' => ['delete', ['id' => 1]],
        ];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('everyWayToChangeWhereTheMoneyGoes')]
    public function test_every_change_of_where_the_money_goes_waits(string $address, array $fields): void
    {
        $this->askForThePasswordAgain();
        $before = $this->theMethods();

        $this->sent(address: $address, fields: $fields, typed: [])->assertForbidden()->assertJsonPath('code', 'step_up_required');
        $this->assertSame($before, $this->theMethods(), 'without the password nothing changes');

        $this->theShopAsksASecondPerson();
        $this->sent(address: $address, fields: $fields, typed: $this->theProofAndTheReason())->assertForbidden()->assertJsonPath('code', 'second_approver_required');
        $this->assertSame($before, $this->theMethods(), 'nor does the first attempt change anything');

        $this->approvedBy(self::FIRST_ADMIN);
        $this->sent(address: $address, fields: $fields, typed: $this->theirPassword());
        $this->assertNotSame($before, $this->theMethods(), 'what was approved is done when it is asked for again');
        $this->assertNotNull($this->theLastRequest()->used_at);
    }

    /** What they agree to is the number and the name it stands beside, so both are read, line by line. */
    public function test_the_second_person_reads_the_account_and_every_line_of_it(): void
    {
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theirReason());

        $request = $this->theLastRequest();
        $this->assertSame(GuardedAction::SettlementDestination->workflow(), $request->workflow);
        $this->assertSame('Transfer to our bank', $request->payload['about']);
        $this->assertSame('bank name: Our bank, holder: Our bank, iban: ' . self::NEW_NUMBER, $request->payload['shown']['input_data']);
        $page = (string) $this->signedInAs(self::FIRST_ADMIN)->get(route('admin.marketplace.approvals.index'))->assertOk()->getContent();
        $this->assertStringContainsString('iban: ' . self::NEW_NUMBER, $page);
        $this->assertStringContainsString(translate('panel_settlement_destination'), $page);
    }

    public function test_a_form_its_own_rules_refuse_asks_nobody(): void
    {
        $this->theShopAsksASecondPerson();

        $this->sent(address: 'update/1', fields: ['input_data' => ['']] + self::anAccount(number: self::NEW_NUMBER), typed: $this->theirReason())->assertUnprocessable();

        $this->assertSame(0, $this->howManyRequests());
    }

    /** The switch stores what was sent and not the opposite of what is stored: the second person agreed to "off", whatever it is by then. */
    public function test_the_switch_does_what_was_agreed_to_and_not_the_opposite_of_what_it_finds(): void
    {
        DB::table('offline_payment_methods')->update(['status' => 0]);

        $this->sent(address: 'update-status', fields: ['id' => 1], typed: [])->assertOk();
        $this->assertSame(0, (int) DB::table('offline_payment_methods')->value('status'), 'off stays off');

        $this->sent(address: 'update-status', fields: ['id' => 1, 'status' => 1], typed: [])->assertOk();
        $this->assertSame(1, (int) DB::table('offline_payment_methods')->value('status'));
    }

    /** @return array<string, mixed> */
    private static function anAccount(string $number): array
    {
        return [
            'method_name' => 'Transfer to our bank', 'input_name' => ['bank name', 'holder', 'iban'], 'input_data' => ['Our bank', 'Our bank', $number],
            'customer_input' => ['Your name'], 'customer_placeholder' => ['As the bank knows it'], 'is_required' => [1],
        ];
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, string> $typed
     */
    private function sent(string $address, array $fields, array $typed): TestResponse
    {
        return $this->signedInAs($this->asker)->post(self::METHODS . $address, $fields + $typed, ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    }

    private function theMethods(): string
    {
        return DB::table('offline_payment_methods')->orderBy('id')->get(['id', 'method_name', 'method_fields', 'status'])->toJson();
    }
}
