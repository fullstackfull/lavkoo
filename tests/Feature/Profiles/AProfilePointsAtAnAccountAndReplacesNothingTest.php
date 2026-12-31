<?php

namespace Tests\Feature\Profiles;

use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Services\Profiles\ProfileAddresses;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileRefusedException;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** A public profile is what a customer sees of somebody: it changes no account, shop or product, and its address stays its own. */
class AProfilePointsAtAnAccountAndReplacesNothingTest extends ProfilesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!Schema::hasTable('shop_followers')) {
            Schema::create('shop_followers', static function ($table): void {
                $table->id();
                $table->integer('shop_id');
                $table->integer('user_id');
            });
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('shop_followers');
        parent::tearDown();
    }

    public function test_the_dry_run_writes_nothing_and_the_write_gives_each_shop_one_profile(): void
    {
        DB::table('shops')->where('id', self::IN_HOUSE_SHOP)->update(['author_type' => 'admin', 'slug' => 'the-house']);
        DB::table('sellers')->where('id', self::OTHER_SELLER)->update(['status' => 'suspended']);
        $before = $this->whatSellsHere();

        $this->artisan('profiles:from-shops')->assertSuccessful()->expectsOutputToContain('2 would be made');
        $this->assertSame(0, PublicProfile::query()->count());

        $this->artisan('profiles:from-shops', ['--write' => true])->assertSuccessful();
        $this->artisan('profiles:from-shops', ['--write' => true])->assertSuccessful();

        $this->assertSame([[self::IN_HOUSE_SHOP, null, 'store'], [self::SELLERS_SHOP, self::SELLER, 'vendor']], PublicProfile::query()->with('type')->orderBy('shop_id')->get()
            ->map(fn (PublicProfile $profile): array => [$profile->shop_id, $profile->seller_id, $profile->type->key])->all());
        $this->assertNull(PublicProfile::query()->value('name'), 'the name is read from the shop');
        $this->assertSame($before, $this->whatSellsHere());
    }

    public function test_another_type_changes_what_somebody_is_called_and_nothing_else(): void
    {
        $profile = app(ProfileWriter::class)->create(type: $this->type('vendor'), values: [], shop: Shop::query()->findOrFail(self::SELLERS_SHOP));
        $before = $this->whatSellsHere();

        app(ProfileWriter::class)->changeType($profile, $this->type('influencer'));

        $this->assertSame([self::SELLER, self::SELLERS_SHOP, 'influencer'], [$profile->refresh()->seller_id, $profile->shop_id, $profile->type->key]);
        $this->assertSame($before, $this->whatSellsHere());
        $this->assertSame(['profile.created', 'profile.type_changed'], DB::table('audit_logs')->orderBy('id')->pluck('action')->all());
    }

    public function test_an_address_that_was_left_leads_on_and_is_given_to_nobody_else(): void
    {
        $writer = app(ProfileWriter::class);
        $noor = $writer->create(type: $this->type('influencer'), values: ['name' => 'Noor', 'slug' => 'noor']);
        $writer->change($noor, ['slug' => 'noor-beauty']);
        $addresses = app(ProfileAddresses::class);

        $this->assertTrue($addresses->find('noor')?->is($noor));
        $this->assertSame('/influencers/noor-beauty', $addresses->path($noor->refresh()));
        $this->assertTrue($addresses->isFree('noor', for: $noor));
        $this->assertStringStartsWith('noor-', $writer->create(type: $this->type('influencer'), values: ['name' => 'Noor'])->slug);

        $this->expectException(ProfileRefusedException::class);
        $writer->create(type: $this->type('influencer'), values: ['name' => 'Another', 'slug' => 'noor']);
    }

    public function test_only_who_may_be_seen_now_is_shown(): void
    {
        $shown = $this->profile('influencer');
        $this->profile('influencer', ['status' => PublicProfile::DRAFT]);
        $this->profile('influencer', ['visible_from' => now()->addDay()]);
        $this->profile('influencer', ['visible_until' => now()->subDay()]);
        $this->profile('influencer', ['on_web' => false]);
        $stopped = $this->profile('influencer', ['seller_id' => self::SELLER]);
        $this->profile('beauty_expert');
        $this->type('beauty_expert', isActive: false);

        $this->assertSame([$shown->id, $stopped->id], PublicProfile::query()->shown()->pluck('id')->all());
        DB::table('sellers')->where('id', self::SELLER)->update(['status' => 'suspended']);
        $this->assertSame([$shown->id], PublicProfile::query()->shown()->pluck('id')->all());
    }

    public function test_the_shops_own_word_is_read_first_and_its_absence_gives_the_shipped_one(): void
    {
        $names = app(ProfileNames::class);
        $type = $this->type('influencer');

        $this->assertSame('Influencer', $names->of($type, 'one', locale: 'en'));
        $names->write($type, 'one', 'any', 'en', '<b>Star</b>');
        $names->write($type, 'one', 'f', 'en', 'Leading lady');

        $this->assertSame(['Star', 'Star', 'Leading lady'], [$names->of($type, 'one', locale: 'en'), $names->of($type, 'one', 'm', 'en'), $names->of($type, 'one', 'f', 'en')]);
        $names->write($type, 'one', 'any', 'en', '');
        $this->assertSame('Influencer', $names->of($type, 'one', locale: 'en'));
    }

    public function test_the_tables_go_back_only_while_they_are_empty(): void
    {
        $settings = require database_path('migrations/2027_05_01_100200_create_the_settings_and_names_of_the_profiles.php');
        $profiles = require database_path('migrations/2027_05_01_100100_create_the_public_profiles.php');
        $this->profile('influencer');

        try {
            $profiles->down();
            $this->fail('the profiles of the shop were let go');
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasTable('public_profiles'));
        }

        PublicProfile::query()->delete();
        // Newest first, as a rollback goes: MySQL keeps a table another one points at.
        foreach (['2027_05_02_100000_let_a_person_look_after_their_own_page', '2027_05_01_100300_create_what_a_profile_recommends'] as $later) {
            (require database_path("migrations/{$later}.php"))->down();
        }
        $settings->down();
        $profiles->down();
        $this->assertFalse(Schema::hasTable('profile_types') || Schema::hasTable('profile_names'));
    }

    /** @return array<string, string> */
    private function whatSellsHere(): array
    {
        return array_map(static fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), array_combine($tables = ['sellers', 'shops', 'products', 'shop_followers'], $tables));
    }
}
