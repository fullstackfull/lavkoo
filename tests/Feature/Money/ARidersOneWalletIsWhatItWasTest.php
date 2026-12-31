<?php

namespace Tests\Feature\Money;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsARidersMoneyWorld;
use Tests\TestCase;

/**
 * Until an operator turns `gcc.couriers.cash_is_kept_per_currency` on, and on an installation whose migration has not run whatever the setting says, a rider
 * has the one wallet they always had: the same rows, answers, screens, files and pushes, asked of the database in the same statements.
 *
 * The record it is compared with, `tests/Fixtures/a-riders-one-wallet.json`, was written by this same day of work on the commit before a rider's money could be
 * kept apart. It is a record and not a wish: it holds the one wallet's sum of two currencies, which is what the setting exists to end.
 *
 * One statement of it was written again since: an order its cancellation has paid back is not reopened (e:331), so moving an order asks first whether
 * it is such a one, and says so in the update as well. Every row, answer, file and push of the day is still the one recorded then.
 *
 * The seven screens were written again when the panels were laid out anew. Before that they were read beside the old ones: every word, amount, address
 * and field of each is on it as often as it was, and each amount stands beside its own name. Where the name stood under an amount, it leads it now.
 *
 * Two lines were written again on 2026-12-26 (F-045): the box of a withdrawal takes the smallest coin of the money, and the hand-over to the platform asks for
 * the default currency once more, because its decimals are read from the currency. No amount, row, answer, file or push moved.
 *
 * Seven headings of the two files were written again the same day, in plainer words. Every figure under them is still the one recorded then.
 *
 * The seven screens were written once more on 2026-12-28, when the pages of the riders were composed anew: beside the old ones no amount is gone, only the old headings,
 * the empty window of the overview and the numbers of the rows, and the filter asks for the state an order really has, `canceled`.
 * After a second look the same day two headings read otherwise and a rider without a bank has no dashes for one; no amount, row, answer, file or push moved.
 * The three screens of the shop were written again the same day, when its own pages about a rider were composed anew. One amount of them reads otherwise: the overview
 * wrote SR0.00 as what the rider may take out, because the page asked for a name the controller does not send; it writes the SR3.75 of the page of the earnings now.
 * Two of them once more: the pay slip names what waits and what is held back too, so that its lines add up to its sum, and the cash is counted beside its currency.
 *
 * The heads of the two files were written again on 2026-12-28, when every sheet took one head: a name and its figure stand with a colon between them. No figure moved.
 *
 * Two reads were written into the delivery of an order on 2026-12-31: whoever moves an order now tells the statistics and the own system of the seller, and each of
 * the two reads the order it is told of. No amount, row, answer, screen, file or push moved.
 */
class ARidersOneWalletIsWhatItWasTest extends TestCase
{
    use BuildsARidersMoneyWorld;
    use DatabaseTransactions;

    private const RECORD = 'tests/Fixtures/a-riders-one-wallet.json';

    /** The step of the most requests: six answers, or seven screens. */
    private const REQUESTS_OF_A_STEP = 7;

    private const A_LOOK_UP = '/sqlite_master|information_schema|pragma_/i';

    /** @var list<string> */
    private array $statements = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-01 10:00:00');
        $this->buildARidersMoneyWorld();
    }

    protected function tearDown(): void
    {
        $this->tearDownARidersMoneyWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: bool, 1: bool, 2: bool}> whether the migration has run, whether the setting is on, and whether a request may ask the schema for it */
    public static function installations(): array
    {
        return [
            'as it ships' => [true, false, false],
            'before the migration' => [false, false, false],
            'the setting turned on before the migration' => [false, true, true],
        ];
    }

    #[DataProvider('installations')]
    public function test_a_day_of_a_rider_is_what_it_was(bool $isMigrated, bool $isOn, bool $mayAskTheSchema): void
    {
        if ($isMigrated) {
            $this->runTheRidersMoneyMigration();
        }
        config(['gcc.couriers.cash_is_kept_per_currency' => $isOn]);

        $day = $this->aDayOfTheRider();
        $record = json_decode((string) file_get_contents(base_path(self::RECORD)), true);

        foreach ($record['steps'] as $step => $statements) {
            $this->assertSame($statements, $day['steps'][$step], 'the statements of: ' . $step);
            // Only an operator who turns the setting on before the migration pays for the question whether it has run: once in a request, and nothing else.
            $this->assertLessThanOrEqual($mayAskTheSchema ? self::REQUESTS_OF_A_STEP : 0, $day['look-ups'][$step], 'the look-ups of the schema in: ' . $step);
        }
        foreach (['rows', 'answers', 'screens', 'files', 'pushes'] as $part) {
            $this->assertSame($record[$part], $day[$part], $part);
        }
        $this->assertFalse(Schema::hasTable('deliveryman_balances') && DB::table('deliveryman_balances')->exists(), 'and no balance is opened beside the wallet');
    }

    /** @return array<string, mixed> everything a day of work of one rider writes, answers, shows, sends and asks */
    private function aDayOfTheRider(): array
    {
        DB::listen(function (QueryExecuted $query): void {
            $this->statements[] = $this->saidAlikeOnEveryEngine($query->sql);
        });

        $steps = $lookUps = $answers = [];
        $step = function (string $name, callable $work) use (&$steps, &$lookUps): mixed {
            $this->statements = [];
            $result = $work();
            // What the schema holds is asked by many hands and remembered by the process, so it is left out of the record, and ours are counted.
            $steps[$name] = array_values(preg_grep(self::A_LOOK_UP, $this->statements, PREG_GREP_INVERT));
            $lookUps[$name] = count(preg_grep('/deliveryman_balances|delivery_man_transactions|withdraw_requests/', preg_grep(self::A_LOOK_UP, $this->statements)));

            return $result;
        };

        $step('the Saudi order is delivered', fn () => $this->deliver(self::SAUDI_ORDER));
        $step('the Kuwaiti order is delivered', fn () => $this->deliver(self::KUWAITI_ORDER));
        // The seller app's push of a hand-over goes out through an older helper that no fake can answer, so here the rider has no phone while the shop collects.
        DB::table('delivery_men')->update(['fcm_token' => null]);
        $answers['a hand-over'] = $step('a hand-over in the app of the shop', fn () => $this->handOver('40'))->json();
        $answers['more than is held'] = $step('more than is held', fn () => $this->handOver('400'))->json();
        DB::table('delivery_men')->update(['fcm_token' => 'phone-of-the-rider']);
        $step('a hand-over to the platform', fn () => $this->handOverAtTheAdminPanel('30'));
        $step('a hand-over at the panel of the shop', fn () => $this->handOverAtTheVendorPanel('30'));
        $answers['asking to be paid'] = $step('asking to be paid', fn () => $this->askToBePaid('5'))->json();
        $answers['asking for too much'] = $step('asking for too much', fn () => $this->askToBePaid('500'))->json();
        $step('being paid', fn () => $this->decide(requestId: 1, approved: 1));
        $step('asking again', fn () => $this->askToBePaid('2'));

        foreach ($step('the answers of the apps', fn () => $this->theAnswersOfTheTwoApps()) as $uri => $answer) {
            $answers[$uri] = $answer->json();
        }
        $answers['the withdrawals'] = $this->riderApi('get', 'withdraw-list-by-approved?type=pending&limit=10&offset=1')->json();
        $screens = $step('the screens', fn () => $this->theScreensOfThePanels(withdrawalId: 2));
        $files = $step('the files', fn () => $this->theTwoFiles());

        return $this->readAlikeOnEveryEngine([
            'steps' => $steps,
            'look-ups' => $lookUps,
            'rows' => collect(['deliveryman_wallets', 'delivery_man_transactions', 'withdraw_requests'])
                ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn (object $row): array => $this->withoutItsCurrency((array) $row))->all()])
                ->all(),
            'answers' => $answers,
            'screens' => $screens,
            'files' => $files,
            'pushes' => array_map(static fn ($push): array => $push->data()['message'], $this->pushesSent()),
        ]);
    }

    /**
     * The one column a row has gained is empty, which is looked at before it is left out of the comparison.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withoutItsCurrency(array $row): array
    {
        $this->assertNull($row['currency_code'] ?? null, 'a row names no currency while a rider has one wallet');

        return array_diff_key($row, ['currency_code' => true]);
    }

    /** One engine quotes with a backtick, names the table of a column an update stamps, and says that it locks; the other does none of it. */
    private function saidAlikeOnEveryEngine(string $sql): string
    {
        $sql = str_replace(['`', ' for update'], ['"', ''], $sql);

        return str_starts_with($sql, 'update ') ? (string) preg_replace('/"\w+"\.(?=")/', '', $sql) : $sql;
    }

    /** One engine answers a decimal as a number and another as twenty digits; both are the same amount, and are compared as one. */
    private function readAlikeOnEveryEngine(array $day): array
    {
        array_walk_recursive($day, static function (mixed &$value): void {
            if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value) && !str_starts_with($value, '+'))) {
                $value = rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
            }
        });

        // A reference is drawn at random for each row, and a style is addressed with the time its file was last written.
        $said = (string) preg_replace('/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}/', 'a reference', (string) json_encode($day));

        return json_decode((string) preg_replace('/(?<=\.css|\.js)\?v=\d+/', '', $said), true);
    }
}
