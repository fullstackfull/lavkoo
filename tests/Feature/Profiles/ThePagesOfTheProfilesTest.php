<?php

namespace Tests\Feature\Profiles;

use App\Http\Controllers\Web\ProfileController;
use App\Models\Profile\ProfileCollection;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\Shop;
use App\Services\Profiles\ProfileDirectory;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSettings;
use App\Services\Profiles\ProfileSheets;
use App\Services\Profiles\ProfileWriter;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The lists and pages of the people and shops: not there while they are off, and saying only what is true while they are on. */
class ThePagesOfTheProfilesTest extends TestCase
{
    use OpensTheWholeShop;

    private const HELD = ['profile_collection_products', 'profile_collections', 'profile_names', 'profile_setting_revisions', 'profile_setting_sheets', 'profile_addresses', 'profile_type_links', 'public_profiles'];

    private PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        foreach (self::HELD as $table) {
            DB::table($table)->delete();
        }
        app(ProfileSettings::class)->forget();
        ProfileType::query()->whereIn('key', ['influencer', 'vendor'])->update(['is_active' => true]);

        $writer = app(ProfileWriter::class);
        $this->noor = $writer->setStatus($writer->create(type: ProfileType::query()->where('key', 'influencer')->sole(), values: ['name' => 'Noor <Test>', 'slug' => 'noor', 'headline' => 'Little, and good']), PublicProfile::ACTIVE);
        $list = ProfileCollection::query()->create(['profile_id' => $this->noor->id, 'kind' => 'picks']);
        $list->products()->attach(WholeShop::PRODUCT, ['says' => 'I take it every evening']);
    }

    protected function tearDown(): void
    {
        app(ProfileSettings::class)->forget();
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_while_the_profiles_are_off_none_of_the_addresses_is_there_and_a_product_names_nobody(): void
    {
        $this->get('/influencers')->assertNotFound();
        $this->get('/influencers/noor')->assertNotFound();
        $this->get('/product/' . $this->slugOfTheProduct())->assertOk()->assertDontSee('lk-chosen-by');
        $this->get('/vendors')->assertOk();
        $this->get('/brands')->assertOk();
    }

    public function test_the_list_and_the_page_show_who_is_shown_and_what_they_chose(): void
    {
        $this->turnOn();

        $this->get('/influencers')->assertOk()->assertSee('Noor &lt;Test&gt;', false)->assertSee(url('/influencers/noor'));
        $this->get('/influencers?q=nobody-at-all')->assertOk()->assertDontSee('Noor &lt;Test&gt;', false);
        $this->get('/influencers/noor')->assertOk()->assertSee('Little, and good')->assertSee('I take it every evening')->assertSee('"@type":"ProfilePage"', false)->assertDontSee('<Test>', false);
        $this->get('/experts')->assertNotFound();

        app(ProfileWriter::class)->setStatus($this->noor, PublicProfile::HIDDEN);
        $this->get('/influencers/noor')->assertNotFound();
        $this->get('/influencers')->assertOk()->assertDontSee('Noor &lt;Test&gt;', false);
    }

    public function test_every_design_of_a_card_draws_somebody_without_a_picture(): void
    {
        $this->turnOn();
        foreach (ProfileSettingRegistry::CARDS as $card) {
            $this->turnOn(['look.card' => $card]);
            $this->get('/influencers')->assertOk()->assertSee('class="lk-pc__letter"', false)->assertSee(url('/influencers/noor'));
        }
    }

    public function test_an_earlier_address_and_another_word_lead_to_the_page(): void
    {
        $this->turnOn();
        app(ProfileWriter::class)->change($this->noor, ['slug' => 'noor-beauty']);

        $this->get('/influencers/noor')->assertStatus(301)->assertRedirect('/influencers/noor-beauty');
        $this->get('/creators/noor-beauty')->assertStatus(301)->assertRedirect('/influencers/noor-beauty');
    }

    public function test_a_product_says_who_chose_it_when_the_shop_wants_it_said(): void
    {
        $this->turnOn();
        $this->get('/product/' . $this->slugOfTheProduct())->assertOk()->assertDontSee('lk-chosen-by');

        $this->turnOn(['content.chosen_by' => true]);
        $this->get('/product/' . $this->slugOfTheProduct())->assertOk()->assertSee('lk-chosen-by')->assertSee('I take it every evening');
    }

    public function test_a_product_that_is_no_longer_sold_leaves_every_page_that_recommends_it(): void
    {
        $this->turnOn(['content.chosen_by' => true]);
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);

        $this->get('/influencers/noor')->assertOk()->assertDontSee('I take it every evening');
    }

    public function test_the_page_of_a_shop_reads_the_shop(): void
    {
        $this->turnOn();
        $shop = Shop::query()->findOrFail(WholeShop::SHOP_ID);
        $writer = app(ProfileWriter::class);
        $profile = $writer->setStatus($writer->create(type: ProfileType::query()->where('key', 'vendor')->sole(), values: [], shop: $shop), PublicProfile::ACTIVE);

        $this->get('/vendors/' . $profile->slug)->assertOk()->assertSee($shop->name)->assertSee(route('vendor-shop', ['slug' => $shop->slug]));
    }

    public function test_a_draft_is_looked_at_through_its_link_alone(): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft($sheets->find('store'), ['system.on' => true, 'system.web' => true, 'look.card' => 'minimal']);

        $this->get('/influencers?' . ProfileController::PREVIEW . '=' . $sheets->previewToken($sheet))->assertOk()->assertSee('is-minimal')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->app->forgetScopedInstances();
        $this->get('/influencers')->assertNotFound();
        $this->get('/influencers?' . ProfileController::PREVIEW . '=1.2.3')->assertNotFound();
    }

    public function test_the_map_of_the_shop_names_the_pages_only_while_they_are_there(): void
    {
        $this->assertSame([], app(ProfileDirectory::class)->addresses());

        $this->turnOn();
        $this->assertSame([url('/influencers'), url('/influencers/noor')], app(ProfileDirectory::class)->addresses());
    }

    /** @param array<string, mixed> $more */
    private function turnOn(array $more = []): void
    {
        $sheets = app(ProfileSheets::class);
        $sheet = $sheets->keepDraft($sheets->find('store'), ['system.on' => true, 'system.web' => true] + $more);
        $sheets->publish(sheet: $sheet, seenRevision: $sheet->revision);
        $this->app->forgetScopedInstances();
    }

    private function slugOfTheProduct(): string
    {
        return (string) DB::table('products')->where('id', WholeShop::PRODUCT)->value('slug');
    }
}
