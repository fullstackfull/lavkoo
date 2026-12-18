<?php

namespace Tests\Feature\SellerV3;

use Exception;
use Illuminate\Support\Facades\Schema;
use Modules\AI\app\Services\Auction\AuctionResourceService;
use Tests\Support\BuildsSellerApiStaff;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * The AI auto-fill helpers of the auction form answer a REFUSAL where the auction add-on is not installed, not a fault.
 *
 * `modules_statuses.json` enables five modules and two of their directories are in no checkout of this repository: `Modules/Gateways`
 * is ignored at `.gitignore:25`, and `Modules/Auction` was never committed at all -- `git log --all -- Modules/Auction` is zero
 * commits -- because both are bought and dropped in per installation. So an installation without the auction add-on is not a
 * hypothetical: it is this repository, every CI run of it, and every developer's checkout.
 *
 * Measured 2026-12-18. A token walk over `app/`, `routes/`, `config/`, `bootstrap/` and `Modules/` found 83 executable references to
 * the two absent add-ons' code. Eighty asked whether the add-on was published before touching it, in the application's own
 * vocabulary -- `getCheckAddonPublishedStatus(moduleName: 'Auction')`, `config('get_payment_publish_status')`, `is_file()`, or a
 * private method one hop away that calls one of those. `Modules/AI/app/Services/Auction/AuctionResourceService::generalSetupData()`
 * was the one that did not, and three live route groups reach it: `api/v3/seller/auction/product/general-setup-auto-fill` (driven
 * here), the same route under `api/v1/customer`, and the vendor panel's own. Its sibling `setup-auto-fill` does NOT: that one builds
 * `AuctionInfoTemplate`, which asks the same service for `taxOptions()` and never names the add-on. The touch is
 * `\Modules\Auction\app\Enums\ItemCondition::ALL`, reached while the PROMPT is built -- `AIContentGeneratorService.php:92` runs
 * before the provider call on the line after it -- so no AI provider is called before the failure, and none is called here.
 *
 * A class that cannot be loaded is a PHP `Error`, and all three controllers catch `Exception`, which is not its parent: the seller
 * app, the customer app and the vendor panel each answered 500. They also take the status from the exception they do catch, so the
 * ask throws with 404 and the caller is told the helper has nothing behind it. That status now comes from the one reader,
 * `Modules\AI\app\Traits\AnswersACaughtException`; when this test was written each catch block worked it out for itself with
 * `$e->getCode() > 0 ? $e->getCode() : 500`, which is a defect of its own and was closed in the commit after this one.
 *
 * What this does NOT claim: nothing here exercises the helper WITH the add-on present, because its code cannot be put in this
 * repository. The guard is `getCheckAddonPublishedStatus()`, which reads `Modules/Auction/Addon/info.php` through `file_exists` and
 * answers 0 when it is absent, so on an installation that has the add-on the ask passes and the helper behaves as it always did.
 */
class AnAbsentAuctionAddonIsRefusedNotFatalTest extends TestCase
{
    use BuildsSellerApiWorld, BuildsSellerApiStaff;

    /** The add-on class the helper reaches, and the only one the AI module names. */
    private const THE_ADDONS_ENUM = 'Modules\Auction\app\Enums\ItemCondition';

    private const GENERAL_SETUP = 'auction/product/general-setup-auto-fill';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createSellerApiStaffTables();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    /**
     * The premise every other test here rests on. If a session ever vendors the add-on, this is the test that says so, rather than
     * the ones below quietly measuring a different world.
     */
    public function test_this_installation_does_not_hold_the_auction_addon(): void
    {
        $this->assertFalse(class_exists(self::THE_ADDONS_ENUM), 'the auction add-on IS in this checkout; the measurements below are of another world');
        $this->assertSame(0, getCheckAddonPublishedStatus(moduleName: 'Auction'));
        $this->assertDirectoryDoesNotExist(base_path('Modules/Auction'));
    }

    /** The service itself: a refusal that names the add-on, in place of an `Error` about a class nobody can read the name of. */
    public function test_the_prompt_helper_names_the_addon_rather_than_dying_on_its_class(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('The auction add-on is not installed');
        $this->expectExceptionCode(404);

        app(AuctionResourceService::class)->generalSetupData();
    }

    /** The seller-app helper that reaches it, through the real route, token middleware and permission middleware. */
    public function test_the_seller_helper_that_needs_the_addon_answers_a_refusal(): void
    {
        $answer = $this->sellerApi(method: 'POST', uri: self::GENERAL_SETUP, data: ['name' => 'A sealed first edition', 'description' => 'Signed']);

        $answer->assertNotFound();
        $answer->assertJsonPath('success', false);
        $this->assertStringContainsString('auction add-on is not installed', (string) $answer->json('message'));
    }

    /**
     * The guard stands before the helper's own work, not after it.
     *
     * The world here holds neither `categories` nor `brands`, which `productGeneralSetupData()` reads on its first line. A guard
     * placed under that read would fail with a missing table instead of the refusal, and this is the assertion that tells the two
     * apart: the message is the add-on's, not a database's.
     */
    public function test_the_ask_comes_before_the_catalogue_is_read(): void
    {
        $this->assertFalse(Schema::hasTable('categories'));

        try {
            app(AuctionResourceService::class)->generalSetupData();
            $this->fail('the helper answered where the add-on is absent');
        } catch (Exception $refusal) {
            $this->assertStringNotContainsString('categories', $refusal->getMessage());
            $this->assertStringContainsString('auction add-on', $refusal->getMessage());
        }
    }
}
