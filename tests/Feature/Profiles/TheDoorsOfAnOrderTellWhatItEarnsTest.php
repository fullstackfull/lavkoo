<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\ProfileCommissionLine;
use App\Models\Profile\ProfileCommissionMovement;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Services\Profiles\Commission\CommissionRound;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\ReadsEveryRowOfTheBooks;

/** A sale placed in the app, edited by its seller, delivered and sent back, through the real routes: what somebody earns follows, and the books of the shop and the seller are the same rows. */
class TheDoorsOfAnOrderTellWhatItEarnsTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;
    use ReadsEveryRowOfTheBooks;

    private const TABLES = [
        'profile_statements', 'profile_ledger_entries', 'profile_commission_movements', 'profile_commission_lines', 'profile_commission_rules', 'profile_order_credits', 'profile_coupons', 'profile_links',
        'profile_change_requests', 'profile_members', 'profile_collection_products', 'profile_collections', 'profile_names', 'profile_setting_revisions', 'profile_setting_sheets', 'profile_addresses',
        'profile_type_links', 'public_profiles', 'profile_types',
    ];

    private const MIGRATIONS = [
        '2027_03_02_101500_create_order_item_commission_edits_table', '2027_03_02_101600_add_commission_given_back_to_refund_transactions_table',
        '2027_05_01_100100_create_the_public_profiles', '2027_05_01_100200_create_the_settings_and_names_of_the_profiles', '2027_05_01_100300_create_what_a_profile_recommends',
        '2027_05_02_100000_let_a_person_look_after_their_own_page', '2027_05_03_100000_give_people_links_and_the_credit_for_an_order', '2027_05_04_100000_give_people_a_commission_and_books_of_their_own',
    ];

    private const CREDITED = ['system.on' => true, 'links.on' => true];

    /** A question of the test and not of the shop. */
    private bool $looksItself = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheWorldOfASellersSale();
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->string('category_id')->nullable());
        }
        foreach (array_diff(['sub_category_id', 'sub_sub_category_id', 'brand_id'], Schema::getColumnListing('products')) as $column) {
            Schema::table('products', static fn (Blueprint $table) => $table->unsignedBigInteger($column)->nullable());
        }
        $this->createTheLedgerOfTheCustomersWallet();
        $this->dropTheTables();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        config([TheLedgerFollowsAnEdit::SETTING => true, 'gcc.refunds.the_shop_gets_the_commission_back' => true, 'analytics.privacy.require_consent' => true]);
    }

    protected function tearDown(): void
    {
        $this->dropTheTables();
        app(ProfileSettings::class)->forget();
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_the_books_are_the_same_rows_whether_it_is_off_on_trial_real_or_broken(): void
    {
        $trial = ['commission.trial' => '2026-12-01 00:00:00'];
        $books = $asked = [];
        foreach ([
            'nobody' => [], 'off' => self::CREDITED, 'trial' => self::CREDITED + $trial, 'real' => self::CREDITED + $trial + ['commission.real' => '2026-12-02 00:00:00'],
            'broken' => self::CREDITED + $trial,
        ] as $stage => $says) {
            // Each stage in a world of its own. The first as well: a real engine may still hold what another test left, such as the hour of its shop.
            $this->looksItself = true;
            $this->tearDown();
            $this->setUp();
            $this->shopSays($says);
            $this->somebodyIsFollowed();
            $stage === 'broken' && Schema::rename('profile_commission_movements', 'profile_commission_movements_away');
            $asked[$stage] = [];
            $this->looksItself = false;
            DB::listen(function ($query) use (&$asked, $stage): void {
                $this->looksItself || preg_match('/profile_commission|profile_ledger|profile_statement/', $query->sql) === 1 && $asked[$stage][] = $query->sql;
            });

            $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: 2.15, tax: self::VAT);
            $this->assertSame($says === [] ? 0 : 1, DB::table('profile_order_credits')->count(), $stage);
            $earned = [$this->earned()];
            $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
            $earned[] = $this->earned();
            $this->deliverTheOrder($order);
            $this->returnTheGoodsOf($order);
            $earned[] = $this->earned();

            $books[$stage] = $this->everyRowOfTheBooks();
            $isOn = in_array($stage, ['trial', 'real'], true);
            $this->assertSame($isOn ? [9.84, 19.68, 0.0] : [null, null, null], $earned, $stage);
            $isOn && $this->assertSame([$stage === 'trial', 'reversed'], [ProfileCommissionLine::query()->sole()->is_trial, ProfileCommissionLine::query()->sole()->status]);
            $isOn && $this->assertSame(['written', 'edit', 'refund'], ProfileCommissionMovement::query()->orderBy('id')->pluck('kind')->all());
            if ($stage === 'broken') {
                $this->assertSame(0, DB::table('profile_commission_lines')->count(), 'a line is not left without its movement');
                Schema::rename('profile_commission_movements_away', 'profile_commission_movements');
                app(CommissionRound::class)->run();
                $this->assertSame([19.68, 0.0], [(float) DB::table('profile_commission_lines')->value('amount'), $this->earned()], 'the night writes what the doors could not');
            }
        }

        foreach ($books as $stage => $rows) {
            $this->assertSame($books['nobody'], $rows, $stage);
        }
        $this->assertSame([[], []], [$asked['nobody'], $asked['off']]);
        $this->assertNotSame([], $asked['trial']);
    }

    private function earned(): ?float
    {
        $this->looksItself = true;
        $left = ProfileCommissionLine::query()->first()?->left();
        $this->looksItself = false;

        return $left;
    }

    private function somebodyIsFollowed(): void
    {
        $noor = PublicProfile::query()->create(['uuid' => '6f0f0a52-8f0c-4a55-9d0c-0d8a4e3b1c11', 'type_id' => ProfileType::query()->where('key', 'influencer')->value('id'), 'slug' => 'noor', 'name' => 'Noor', 'status' => PublicProfile::ACTIVE]);
        $link = ProfileLink::query()->create(['profile_id' => $noor->id, 'campaign_id' => 1, 'code' => 'noor1', 'opens' => ProfileLink::PAGE, 'opens_id' => 0, 'is_active' => true]);
        DB::table('profile_commission_rules')->insert(['id' => 1, 'root_id' => 1, 'scope' => 'shop', 'kind' => 'percent', 'percent' => 10, 'base' => 'paid_goods', 'approved_at' => '2026-12-01 00:00:00']);
        $header = static fn (string $name): string => 'HTTP_' . strtoupper(strtr($name, '-', '_'));
        $this->withServerVariables([$header(OpenedLink::HEADER) => OpenedLink::word($link), $header(PrivacyGate::APP_HEADER) => PrivacyGate::ACCEPTED]);
    }

    /** @param array<string, mixed> $values */
    private function shopSays(array $values): void
    {
        ProfileSettingSheet::query()->updateOrCreate(['scope' => 'store', 'scope_id' => 0, 'storefront_country' => ''], ['live' => $values]);
        app(ProfileSettings::class)->forget();
    }

    private function dropTheTables(): void
    {
        Schema::dropIfExists('profile_commission_movements_away');
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
}
