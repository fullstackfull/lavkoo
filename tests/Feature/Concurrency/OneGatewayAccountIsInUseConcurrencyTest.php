<?php

namespace Tests\Feature\Concurrency;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\GatewayAccountSecrets;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * D2-07: one market and gateway never has two accounts in use, whatever two operators do at the same moment.
 *
 * Both have read the account before either of them writes. One of the two changes is made whole and the other is refused whole.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nothing to race.
 */
class OneGatewayAccountIsInUseConcurrencyTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;
    use RestoresLanguageFiles;

    private const OLD = 'the-old-merchants-key';

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two writers cannot race.');
        }

        $this->rememberLanguageFiles();
        $this->buildWalletTopUpWorld();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropTheCompanyAndAccountTables();
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    public function test_two_operators_who_replace_the_merchant_at_once_replace_it_once(): void
    {
        $old = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => self::OLD, 'public_key' => 'p', 'integration_id' => '1', 'hmac' => 'h']);

        [$made, $refused] = $this->bothChangeTheAccount(replaces: true);

        $this->assertStringContainsString('The merchant of this account was replaced', $refused['refused']);
        $accounts = PaymentGatewayAccount::query()->orderBy('id')->get();
        $this->assertSame(
            [[(int) $old->id, false, null], [$made['account'], true, true]],
            $accounts->map(static fn (PaymentGatewayAccount $account): array => [(int) $account->id, $account->status, $account->in_use])->all(),
        );
        $this->assertSame(hash('sha256', self::OLD), $this->digestHeldBy($accounts[0]), 'the old merchant kept its own key');
        $this->assertSame(hash('sha256', "key-of-operator-{$made['operator']}"), $this->digestHeldBy($accounts[1]));
    }

    public function test_two_operators_who_open_the_first_account_at_once_open_one(): void
    {
        [$made, $refused] = $this->bothChangeTheAccount(replaces: false);

        $this->assertStringContainsString('KW already has a test account for paymob_accept', $refused['refused']);
        $this->assertSame([$made['account']], DB::table('payment_gateway_accounts')->where('in_use', 1)->pluck('id')->map(intval(...))->all());
        $this->assertSame(1, DB::table('payment_gateway_accounts')->count());
    }

    /** @return array{array{account: int, refused: null, operator: int}, array{account: null, refused: string, operator: int}} the change that was made and the one that was not */
    private function bothChangeTheAccount(bool $replaces): array
    {
        $reports = ConcurrentRunner::run('gateway_accounts.change', array_map(static fn (int $operator): array => [
            'config' => ['gcc.storefronts' => config('gcc.storefronts')],
            'country' => 'KW',
            'gateway' => self::PAYMOB,
            'environment' => 'test',
            'secrets' => ['secret_key' => "key-of-operator-{$operator}", 'public_key' => 'p', 'integration_id' => '2', 'hmac' => 'h2'],
            'replaces' => $replaces,
        ], [0, 1]));

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }

        $results = collect($reports)->map(static fn (array $report, int $operator): array => $report['result'] + ['operator' => $operator]);
        [$made, $refused] = $results->partition(static fn (array $result): bool => $result['refused'] === null);
        $this->assertSame([1, 1], [$made->count(), $refused->count()], 'one of the two changes is made');

        return [$made->first(), $refused->first()];
    }

    private function digestHeldBy(PaymentGatewayAccount $account): string
    {
        return hash('sha256', (string) app(GatewayAccountSecrets::class)->read(account: $account, name: 'secret_key'));
    }
}
