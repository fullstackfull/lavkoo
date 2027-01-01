<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Models\PaymentSettingsDraft;
use App\Services\Payments\Panel\CopyOfAMarket;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\GatewayEdits;
use App\Services\Payments\Panel\OrderOfTheGateways;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Payments\Panel\SettingsMovedOn;
use App\Services\Payments\Panel\SettingsNeedAYes;
use App\Services\Payments\Panel\SettingsNotAllowed;
use App\Services\Payments\Panel\SettingsRefused;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\BuildsThePaymentPanel;
use Tests\TestCase;

class TheSettingsAreWrittenOnADeskAndPublishedWholeTest extends TestCase
{
    use BuildsThePaymentPanel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThePaymentPanel();
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_a_draft_changes_nothing_until_it_is_published(): void
    {
        $before = $this->settings->inForce();
        $draft = $this->desk()->write($this->limit('4000'));

        $this->assertSame($before, $this->settings->inForce());
        $this->assertCount(1, $draft->changes);
        $this->assertSame(['max', '5000', '4000', ['AE']], [$draft->changes[0]->field, $draft->changes[0]->from, $draft->changes[0]->to, $draft->changes[0]->markets]);

        $published = $this->desk()->publish(seen: $draft->fingerprint(), evenWithoutAWay: false, words: 'less at once');

        $this->assertSame([2, '4000'], [$published->version, $this->settings->inForce()->content->assignments['1|AE|1|AED']['max']]);
        $this->assertFalse($this->desk()->draft()->isBegun);
    }

    public function test_the_same_words_said_ten_times_are_one_draft_and_what_is_in_force_already_is_none(): void
    {
        foreach (range(1, 10) as $time) {
            $this->desk()->write($this->limit('4000'));
        }
        $this->assertSame(1, PaymentSettingsDraft::query()->count());

        $this->desk()->write($this->limit('5000.00'));
        $this->assertSame(0, PaymentSettingsDraft::query()->count(), 'the limit is what it was, so there is nothing to publish');
    }

    public function test_somebody_who_published_meanwhile_is_not_written_over(): void
    {
        $draft = $this->desk()->write($this->limit('4000'));
        $theirs = $this->settings->inForce()->content->with(section: 'assignments', key: '1|SA|2|SAR', row: ['max' => '900'])->with(section: 'assignments', key: '1|AE|1|AED', row: ['min' => '5']);
        $this->settings->publish(content: $theirs, basedOn: 1, adminId: 1);

        $this->assertTrue($this->desk()->draft()->isOvertaken());
        $this->assertThrows(fn (): PublishedSettings => $this->desk()->publish(seen: $draft->fingerprint(), evenWithoutAWay: false, words: null), SettingsMovedOn::class);
        $this->assertSame(2, $this->settings->inForce()->version);

        $this->assertSame([], $this->desk()->bringOver());
        $over = $this->desk()->draft();
        $this->desk()->publish(seen: $over->fingerprint(), evenWithoutAWay: false, words: null);

        $now = $this->settings->inForce()->content->assignments;
        $this->assertSame(['5', '4000', '900'], [$now['1|AE|1|AED']['min'], $now['1|AE|1|AED']['max'], $now['1|SA|2|SAR']['max']]);
    }

    public function test_what_both_changed_is_told_and_stays_as_it_is_in_force(): void
    {
        $this->desk()->write($this->limit('4000'));
        $this->settings->publish(content: $this->limit('3000')($this->settings->inForce()->content), basedOn: 1, adminId: 1);

        $this->assertSame([['section' => 'assignments', 'key' => '1|AE|1|AED', 'field' => 'max', 'theirs' => '3000', 'mine' => '4000']], $this->desk()->bringOver());
        $this->assertFalse($this->desk()->draft()->isBegun, 'nothing of the draft is left');
    }

    public function test_only_what_was_looked_at_is_published(): void
    {
        $seen = $this->desk()->write($this->limit('4000'))->fingerprint();
        $this->desk()->write($this->limit('1'));

        $this->assertThrows(fn (): PublishedSettings => $this->desk()->publish(seen: $seen, evenWithoutAWay: false, words: null), SettingsNeedAYes::class);
        $this->assertSame(1, $this->settings->inForce()->version);
    }

    public function test_the_last_way_to_pay_goes_only_when_somebody_says_that_it_is_meant(): void
    {
        $stop = fn (SettingsContent $content): SettingsContent => app(GatewayEdits::class)->stoppedInMarket(content: $content, account: $this->accounts->find(1), market: 'KW');

        try {
            $this->desk()->publishOnly(edit: $stop, seenVersion: 1, evenWithoutAWay: false, words: null);
            $this->fail('Kuwait was left without a way to pay and nobody was asked');
        } catch (SettingsNeedAYes $unanswered) {
            $this->assertSame(['KW'], array_values(array_unique(array_column($unanswered->withoutAWay, 'market'))));
        }

        $this->desk()->publishOnly(edit: $stop, seenVersion: 1, evenWithoutAWay: true, words: 'stopped');
        $now = $this->settings->inForce()->content;
        $this->assertSame([false, true, true], [$now->assignments['1|KW|3|KWD']['on'], $now->assignments['1|AE|1|AED']['on'], $now->accounts['1']['on']]);
    }

    public function test_an_account_stopped_everywhere_is_stopped_in_each_market_it_serves(): void
    {
        $this->desk()->publishOnly(
            edit: fn (SettingsContent $content): SettingsContent => app(GatewayEdits::class)->stoppedEverywhere(content: $content, account: $this->accounts->find(1)),
            seenVersion: 1, evenWithoutAWay: true, words: null,
        );

        $line = DB::table('audit_logs')->where('action', 'payments.settings_published')->first();
        $this->assertFalse($this->settings->inForce()->content->accounts['1']['on']);
        $this->assertSame(['AE', 'KW', 'SA'], array_values(json_decode($line->context ?? '{}', true)['markets'] ?? []));
    }

    public function test_a_row_the_engine_refuses_is_not_put_in_force(): void
    {
        $gateway = (new \Tests\Support\Payments\ConnectorsInMemory())->describe('paymob_accept');
        $draft = $this->desk()->write(fn (SettingsContent $content): SettingsContent => app(GatewayEdits::class)->markets(content: $content, gateway: $gateway, chosen: [2 => ['AE', 'KW']]));

        $this->assertThrows(fn (): PublishedSettings => $this->desk()->publish(seen: $draft->fingerprint(), evenWithoutAWay: true, words: null), SettingsRefused::class);
        $this->assertSame(1, $this->settings->inForce()->version);
    }

    public function test_an_employee_of_one_market_changes_that_market_and_nothing_it_shares(): void
    {
        $this->signInAsStaff(adminId: self::NOUR);
        $kuwait = static fn (SettingsContent $content): SettingsContent => $content->with(section: 'assignments', key: '1|KW|3|KWD', row: ['max' => '300.125']);

        $this->assertSame('300.125', $this->desk()->write($kuwait)->content->assignments['1|KW|3|KWD']['max']);
        $this->assertRefused($this->limit('1'));
        $this->assertRefused(static fn (SettingsContent $content): SettingsContent => $content->with(section: 'accounts', key: '1', row: ['on' => false]));
        $this->assertRefused(static fn (SettingsContent $content): SettingsContent => $content->with(section: 'offers', key: 'ziina|*|*|*', row: ['on' => false]));
        $this->assertRefused(static fn (SettingsContent $content): SettingsContent => $content->with(section: 'assignments', key: '2|KW|3|KWD', row: ['on' => true]), 'an account they are not shown');
    }

    public function test_a_permission_taken_away_after_the_draft_was_kept_stops_its_publishing(): void
    {
        $seen = $this->desk()->write($this->limit('4000'))->fingerprint();
        DB::table('admin_roles')->where('id', self::LAYLA)->update(['module_access' => json_encode(['payments_order_and_switch'])]);
        $this->signInAsStaff(adminId: self::LAYLA);

        $this->assertThrows(fn (): PublishedSettings => $this->desk()->publish(seen: $seen, evenWithoutAWay: false, words: null), SettingsNotAllowed::class);
        $this->assertSame(1, $this->settings->inForce()->version);
    }

    public function test_going_back_gives_an_employee_of_one_market_only_that_market_back(): void
    {
        $changed = $this->limit('1')($this->settings->inForce()->content)->with(section: 'assignments', key: '1|KW|3|KWD', row: ['max' => '9']);
        $this->settings->publish(content: $changed, basedOn: 1, adminId: 1);
        $this->signInAsStaff(adminId: self::NOUR);

        $back = $this->desk()->backTo(version: 1)->content->assignments;

        $this->assertSame(['400.5', '1'], [$back['1|KW|3|KWD']['max'], $back['1|AE|1|AED']['max']]);
        $this->assertNull($this->desk()->backTo(version: 99));
    }

    public function test_a_copy_carries_the_order_and_no_account(): void
    {
        $content = $this->settings->inForce()->content->with(section: 'offers', key: 'ziina|AE|AED|*', row: ['position' => 5]);
        $made = app(CopyOfAMarket::class)->made(content: $content, from: 'AE', to: 'KW');

        $this->assertSame(['ziina', 2, true], [$made->offers['ziina|KW|*|*']['gateway'], $made->offers['ziina|KW|*|*']['position'], $made->offers['paymob_accept|KW|*|*']['is_default']]);
        $this->assertSame(5, $made->offers['ziina|KW|KWD|*']['position'], 'a rule for dirhams is one for dinars there');
        $this->assertSame([$content->assignments, $content->accounts], [$made->assignments, $made->accounts]);
    }

    public function test_a_narrower_rule_wins_and_a_hiding_one_beats_them_all(): void
    {
        $order = new OrderOfTheGateways();
        $content = $this->settings->inForce()->content;
        $keys = static fn (?string $channel, SettingsContent $of): array => array_column($order->read(content: $of, gateways: ['ziina', 'paymob_accept', 'cash_on_delivery'], market: 'AE', channel: $channel), 'gateway');

        $this->assertSame(['paymob_accept', 'ziina', 'cash_on_delivery'], $keys(null, $content));
        $this->assertSame('ziina', $order->read(content: $content->with(section: 'offers', key: 'paymob_accept|AE|*|android', row: ['position' => 2]), gateways: ['paymob_accept', 'ziina'], market: 'AE', channel: 'android')[0]->gateway);

        $hidden = $content->with(section: 'offers', key: 'ziina|*|*|*', row: ['on' => false])->with(section: 'offers', key: 'ziina|AE|*|*', row: ['on' => true]);
        $this->assertFalse($order->read(content: $hidden, gateways: ['ziina'], market: 'AE')[0]->isOn);

        $same = $order->write(content: $content, rows: ['ziina' => ['position' => 1, 'on' => null]], default: null, market: 'AE', channel: 'android');
        $this->assertSame(1, $same->offers['ziina|AE|*|android']['position']);
        $asWider = $order->write(content: $content, rows: ['ziina' => ['position' => 2, 'on' => null]], default: null, market: 'AE', channel: 'android');
        $this->assertArrayNotHasKey('ziina|AE|*|android', $asWider->offers, 'a row that says what the wider one says is no row');
    }

    /** @return callable(SettingsContent): SettingsContent */
    private function limit(string $most): callable
    {
        return static fn (SettingsContent $content): SettingsContent => $content->with(section: 'assignments', key: '1|AE|1|AED', row: ['max' => $most]);
    }

    private function assertRefused(callable $edit, string $why = ''): void
    {
        $before = $this->desk()->draft()->content;
        $this->assertThrows(fn () => $this->desk()->write($edit), SettingsNotAllowed::class);
        $this->assertTrue($before->equals($this->desk()->draft()->content), $why);
    }

    /** A new one each time, as every request has. */
    private function desk(): SettingsDesk
    {
        return app(SettingsDesk::class);
    }
}
