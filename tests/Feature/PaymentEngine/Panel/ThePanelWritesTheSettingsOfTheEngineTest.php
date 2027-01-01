<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\PaymentChannel;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\SettingsContent;
use App\Services\Payments\Panel\SettingsMovedOn;
use App\Services\Payments\Panel\SettingsRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Payments\BuildsPaymentEngineWorld;
use Tests\Support\Payments\FakeConnector;
use Tests\TestCase;

/** What the panel publishes is what the engine chooses by, on the tables the migrations make. */
class ThePanelWritesTheSettingsOfTheEngineTest extends TestCase
{
    use BuildsPaymentEngineWorld;

    private const GATEWAY = FakeConnector::KEY;

    private PaymentGatewayAccount $account;

    private int $seller;

    private string $migration = '2027_08_02_100000_create_the_drafts_of_the_payment_settings.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildThePaymentEngineWorld();
        (require database_path("migrations/$this->migration"))->up();
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function ($table): void {
                $table->id();
                $table->string('name');
            });
        }
        $company = $this->aCompanyIn('AE');
        $this->seller = (int) $company->id;
        $this->account = $this->aMerchant(company: $company);
    }

    protected function tearDown(): void
    {
        (require database_path("migrations/$this->migration"))->down();
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    public function test_one_account_serves_three_markets_with_another_place_in_each(): void
    {
        $this->publish($this->content(
            ties: ['AE' => ['AED', []], 'SA' => ['SAR', []], 'KW' => ['KWD', ['min' => '0.250', 'max' => '400.125']]],
            offers: [
                self::GATEWAY . '|*|*|*' => ['environment' => 'test', 'name_ar' => 'بطاقة', 'name_en' => 'Card'],
                self::GATEWAY . '|AE|*|*' => ['position' => 2],
                self::GATEWAY . '|SA|*|*' => ['position' => 3, 'name_ar' => 'مدى'],
                self::GATEWAY . '|KW|*|*' => ['position' => 1, 'is_default' => true],
            ],
        ));

        foreach (['AE' => ['AED', 2, 'بطاقة'], 'SA' => ['SAR', 3, 'مدى'], 'KW' => ['KWD', 1, 'بطاقة']] as $market => [$currency, $position, $arabic]) {
            $decision = $this->decide($this->aContext(market: $market, company: $this->seller, currency: $currency, amount: '100'));
            $this->assertSame([self::GATEWAY], $this->offered($decision), $market . ' ' . json_encode($this->reasons($decision)));
            $offer = $decision->offers[0];
            $this->assertSame([$this->account->id, $market === 'KW'], [$offer->accountId, $offer->isDefault], $market);
            $row = PaymentGatewayOffer::query()->where('market', $market)->firstOrFail();
            $this->assertSame([$position, $arabic, 'Card', 'test'], [$row->position, $offer->names['ar'], $offer->names['en'], $row->environment], $market);
        }

        $small = $this->aContext(market: 'KW', company: $this->seller, currency: 'KWD', amount: '0.249');
        $this->assertSame([], $this->offered($this->decide($small)));
        $this->assertSame([self::GATEWAY], $this->offered($this->decide($this->aContext(market: 'KW', company: $this->seller, currency: 'KWD', amount: '400.125'))));
    }

    public function test_what_is_read_back_is_published_again_without_a_change(): void
    {
        $first = $this->publish($this->content(
            ties: ['AE' => ['AED', ['from' => '2027-01-01', 'until' => '2099-12-31']], 'KW' => ['KWD', []]],
            offers: [self::GATEWAY . '|AE|*|android' => ['on' => false], self::GATEWAY . '|KW|*|*' => ['position' => 1, 'is_default' => true]],
        ));
        $document = PaymentSettingsVersion::query()->where('number', 1)->value('document');
        $second = $this->publish($this->settings()->inForce()->content, basedOn: 1);

        $this->assertTrue($first->content->equals($second->content));
        $this->assertEquals($document, PaymentSettingsVersion::query()->where('number', 2)->value('document'));
        $this->assertSame(['2027-01-01', '2099-12-31'], [$second->content->assignments[$this->key('AE', 'AED')]['from'], $second->content->assignments[$this->key('AE', 'AED')]['until']]);
        $this->assertSame([], $this->offered($this->decide($this->aContext(market: 'AE', company: $this->seller, currency: 'AED', channel: PaymentChannel::ANDROID))));
    }

    public function test_a_word_changed_for_every_market_later_reaches_each_of_them(): void
    {
        $this->publish($this->content(ties: ['AE' => ['AED', []], 'SA' => ['SAR', []]], offers: [
            self::GATEWAY . '|*|*|*' => ['environment' => 'test', 'name_en' => 'Card', 'is_default' => true],
            self::GATEWAY . '|SA|*|*' => ['name_ar' => 'مدى', 'is_default' => false],
        ]));
        $read = $this->settings()->inForce()->content->toArray();
        $this->assertArrayNotHasKey(self::GATEWAY . '|AE|*|*', $read['offers'], 'it says nothing of its own');
        $this->assertFalse($read['offers'][self::GATEWAY . '|SA|*|*']['is_default']);

        $read['offers'][self::GATEWAY . '|*|*|*'] = ['environment' => 'live', 'name_en' => 'Pay by card'] + $read['offers'][self::GATEWAY . '|*|*|*'];
        $this->publish(SettingsContent::fromArray($read), basedOn: 1);

        $rows = PaymentGatewayOffer::query()->where('market', '!=', '')->get()->keyBy('market');
        $this->assertSame(['live', 'live', 'Pay by card'], [$rows['AE']->environment, $rows['SA']->environment, $rows['SA']->names['en']]);
        $this->assertSame([true, false], [(bool) $rows['AE']->is_default, (bool) $rows['SA']->is_default]);
    }

    public function test_what_another_part_wrote_on_an_assignment_outlives_a_publishing(): void
    {
        $content = $this->content(ties: ['AE' => ['AED', []]]);
        $this->publish($content);
        DB::table('payment_account_assignments')->update(['settlement_currency' => 'USD', 'contract_reference' => 'C-7']);
        $this->publish($this->content(ties: ['AE' => ['AED', ['max' => '90']]]), basedOn: 1);

        $row = DB::table('payment_account_assignments')->where('is_on', true)->first();
        $this->assertSame(['USD', 'C-7'], [$row->settlement_currency, $row->contract_reference]);
    }

    public function test_asking_what_would_be_leaves_nothing_behind(): void
    {
        $this->publish($this->content(ties: ['AE' => ['AED', []]]));
        $context = $this->aContext(market: 'AE', company: $this->seller, currency: 'AED');
        $before = [DB::table('payment_account_assignments')->get()->all(), DB::table('payment_gateway_offers')->get()->all(), $this->account->refresh()->status];

        $without = $this->settings()->decideEach(content: $this->content(ties: ['AE' => ['AED', []]], isOn: false), contexts: [$context, $context]);

        $this->assertSame([[], []], array_map($this->offered(...), $without));
        $this->assertEquals($before, [DB::table('payment_account_assignments')->get()->all(), DB::table('payment_gateway_offers')->get()->all(), $this->account->refresh()->status]);
        $this->assertSame([self::GATEWAY], $this->offered($this->decide($context)));
    }

    public function test_of_two_who_drew_up_from_one_version_the_second_is_told(): void
    {
        $this->publish($this->content(ties: ['AE' => ['AED', []]]));
        $this->publish($this->content(ties: ['AE' => ['AED', ['max' => '90']]]), basedOn: 1);

        $this->expectException(SettingsMovedOn::class);
        $this->publish($this->content(ties: ['AE' => ['AED', ['max' => '80']]]), basedOn: 1);
    }

    public function test_an_account_is_stopped_and_an_older_version_still_says_how_it_stood(): void
    {
        $this->publish($this->content(ties: ['AE' => ['AED', []]]));
        $this->publish($this->content(ties: ['AE' => ['AED', []]], isOn: false), basedOn: 1);

        $this->assertFalse((bool) $this->account->refresh()->status);
        $this->assertSame([true, false], [
            $this->settings()->version(version: 1)->content->accounts[$this->account->id]['on'],
            $this->settings()->version(version: 2)->content->accounts[$this->account->id]['on'],
        ]);
        $this->assertSame([], $this->offered($this->decide($this->aContext(market: 'AE', company: $this->seller, currency: 'AED'))));
    }

    public function test_a_refusal_names_its_row_and_a_stop_of_the_account_goes_through_all_the_same(): void
    {
        $this->connectors(new FakeConnector(['tellsOurReference' => false]));
        $this->publish($this->content(ties: ['AE' => ['AED', []]]));
        PaymentGatewayAccount::query()->update(['is_shared_outside' => true]);

        $refusals = $this->settings()->refusalsOf(content: $this->settings()->inForce()->content);
        $this->assertSame([$this->key('AE', 'AED'), 'a_shared_account_needs_a_gateway_that_tells_whose_payment_it_is'], [$refusals[0]->key, $refusals[0]->words]);

        try {
            $this->publish($this->content(ties: ['AE' => ['AED', ['max' => '90']]]), basedOn: 1);
            $this->fail('what is refused was published');
        } catch (SettingsRefused $refused) {
            $this->assertSame($this->key('AE', 'AED'), $refused->refusals[0]->key);
        }

        $this->publish($this->content(ties: ['AE' => ['AED', []]], isOn: false), basedOn: 1);
        $this->assertFalse((bool) $this->account->refresh()->status);
        $this->assertSame([1, false], [$this->settings()->inForce()->version, $this->settings()->version(version: 1)->content->accounts[$this->account->id]['on']]);
    }

    public function test_new_keys_wait_for_a_check_and_no_card_holds_one(): void
    {
        $accounts = $this->app->make(MerchantAccounts::class);
        $card = $accounts->write(id: $this->account->id, label: 'Gulf', isSharedOutside: false, secrets: [FakeConnector::SECRET => 'another-made-up-key'], adminId: 1);

        $this->assertSame(['Gulf', false, [FakeConnector::SECRET]], [$card->label, $card->isVerified, $card->keysHeld]);
        $this->assertStringNotContainsString('made-up-key', serialize($card));
        $this->assertTrue($accounts->confirm(id: $this->account->id, adminId: 1)->isVerified);
    }

    private function publish(SettingsContent $content, int $basedOn = 0): mixed
    {
        return $this->settings()->publish(content: $content, basedOn: $basedOn, adminId: 1);
    }

    private function settings(): PaymentSettings
    {
        return $this->app->make(PaymentSettings::class);
    }

    private function key(string $market, string $currency): string
    {
        return implode('|', [$this->account->id, $market, $this->seller, $currency]);
    }

    /** @param array<string, array{string, array<string, mixed>}> $ties by market @param array<string, array<string, mixed>> $offers */
    private function content(array $ties, array $offers = [], bool $isOn = true): SettingsContent
    {
        $assignments = [];
        foreach ($ties as $market => [$currency, $more]) {
            $assignments[$this->key($market, $currency)] = $more + ['on' => true, 'priority' => 100, 'channels' => array_column(PaymentChannel::cases(), 'value'), 'methods' => ['card']];
        }

        return SettingsContent::fromArray(['accounts' => [$this->account->id => ['on' => $isOn]], 'assignments' => $assignments, 'offers' => $offers]);
    }
}
