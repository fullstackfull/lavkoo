<?php

namespace Tests\Feature\SellersSupervised;

use App\Models\SellerAgreement as Agreement;
use App\Services\Marketplace\SellerAgreement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\PublicAnswers\WholeShop;

/** What a seller agreed to is kept with its words, and a seller is asked again only where the owner wants that. */
class ASellerAgreesToTheWordsTheySellUnderTest extends SupervisedSellersTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('seller_agreements')->delete();
        DB::table('seller_agreement_texts')->delete();
        Storage::fake('public');
        $this->theTermsSay('<p>The first words</p>');
    }

    public function test_nobody_is_asked_again_as_shipped(): void
    {
        $this->asTheShop()->get('/vendor/business-settings/seller-scorecard')->assertOk();
        $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/seller-info')->assertOk()->assertJsonMissingPath('agreement_waits');
    }

    public function test_the_panel_opens_after_the_owner_of_the_shop_agreed_to_the_words_as_they_stand(): void
    {
        $this->say([SellerAgreement::ASKED_AGAIN => 1]);
        $version = app(SellerAgreement::class)->version();

        $this->asTheShop()->get('/vendor/business-settings/seller-scorecard')->assertRedirect(route('vendor.agreement.show'));
        $this->asTheShop()->get(route('vendor.agreement.show'))->assertOk()->assertSee('The first words')->assertSee($version);
        $this->asTheShop()->post(route('vendor.agreement.agree'), ['version' => $version])->assertRedirect(url('/vendor/business-settings/seller-scorecard'));
        $this->asTheShop()->get('/vendor/business-settings/seller-scorecard')->assertOk();
        $this->assertSame([WholeShop::SHOP_ID, $version, 'panel'], array_values(Agreement::query()->sole()->only(['seller_id', 'version', 'source'])));

        $this->theTermsSay('<p>The second words</p>');
        $this->asTheShop()->get('/vendor/business-settings/seller-scorecard')->assertRedirect(route('vendor.agreement.show'));
        $this->asTheShop()->post(route('vendor.agreement.agree'), ['version' => $version])->assertRedirect(route('vendor.agreement.show'));
        $this->assertSame(1, Agreement::query()->count(), 'nobody agrees to words that no longer stand there');
        $this->assertSame('<p>The first words</p>', DB::table('seller_agreement_texts')->where('version', $version)->value('words'), 'what was agreed to can still be read');
    }

    public function test_the_app_is_told_and_agrees_at_its_own_address(): void
    {
        $this->say([SellerAgreement::ASKED_AGAIN => 1]);
        $app = $this->withToken(WholeShop::SHOP_TOKEN);

        $waits = $app->getJson('/api/v3/seller/seller-info')->assertOk()->json('agreement_waits');
        $this->assertSame('<p>The first words</p>', $waits['words']);
        $app->postJson('/api/v3/seller/agreement', ['version' => str_repeat('0', 64)])->assertConflict();
        $app->postJson('/api/v3/seller/agreement', ['version' => $waits['version']])->assertOk();
        $app->getJson('/api/v3/seller/seller-info')->assertOk()->assertJsonMissingPath('agreement_waits');
        $this->assertNotNull(app(SellerAgreement::class)->waitsFor(sellerId: 9), 'one shop does not agree for another');
    }

    public function test_who_registers_is_written_down_with_the_words_they_ticked(): void
    {
        $this->say(['seller_registration' => 1, 'vendor_registration' => 1]);
        $version = app(SellerAgreement::class)->version();

        $this->post(route('vendor.auth.registration.add'), $this->someoneNew('panel') + ['agreed_to' => $version])->assertOk()->assertJsonPath('status', 1);
        $this->postJson('/api/v3/seller/registration', $this->someoneNew('app') + ['agreed_to_the_terms' => 1])->assertOk();
        $this->postJson('/api/v3/seller/registration', $this->someoneNew('an-app-of-before'))->assertOk();

        $this->assertSame(['panel@new.test' => 'panel', 'app@new.test' => 'app'], DB::table('seller_agreements')->join('sellers', 'sellers.id', '=', 'seller_agreements.seller_id')->where('version', $version)->orderBy('seller_agreements.id')->pluck('source', 'email')->all());
        $this->assertTrue(DB::table('sellers')->where('email', 'an-app-of-before@new.test')->exists());
    }

    /** @return array<string, mixed> */
    private function someoneNew(string $name): array
    {
        $picture = static fn (): UploadedFile => UploadedFile::fake()->image('picture.png', 20, 20);

        return ['f_name' => $name, 'l_name' => 'New', 'phone' => '+9665' . crc32($name), 'email' => "$name@new.test", 'password' => 'Secret!234', 'confirm_password' => 'Secret!234', 'shop_name' => $name, 'shop_address' => 'Street 1', 'image' => $picture(), 'logo' => $picture(), 'banner' => $picture(), 'bottom_banner' => $picture()];
    }

    public function test_an_agreement_is_neither_changed_nor_removed(): void
    {
        $agreement = app(SellerAgreement::class);
        $agreement->agree(sellerId: WholeShop::SHOP_ID, source: 'panel', shown: $agreement->version());

        $this->expectException(RuntimeException::class);
        $agreement->lastOf(sellerId: WholeShop::SHOP_ID)->update(['version' => 'other']);
    }

    private function theTermsSay(string $words): void
    {
        DB::table('business_pages')->updateOrInsert(['slug' => 'terms-and-conditions'], ['title' => 'Terms', 'description' => $words, 'status' => 1]);
        cacheRemoveByType(type: 'business_pages');
    }
}
