<?php

namespace Tests\Feature\Money;

use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Models\Taxable;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What a tax attachment needs before it is written: a list to attach, a setup to name, and the row it belongs to.
 *
 * `VatTaxManagement::getAddTaxData()` and `::getUpdateTaxData()` are the one pair that writes `taxables`, and all eight of their call
 * sites are product or category forms -- the admin panel's two, the vendor panel's one, seller API v3's one, each for add and for
 * update. Three defects were measured in them on 2026-12-13, and each is named here by what a user does to meet it.
 *
 * **(1) A seller who posts no tax list at all gets a 500 after their product is written.** Seven of the eight call sites turn an absent
 * field into an empty list with `$request['tax_ids'] ?? []`; seller API v3's two pass `json_decode($request['tax_ids'], true)`, and
 * `json_decode(null, true)` is null. `foreach (null)` is a warning that Laravel's `HandleExceptions` promotes to an `ErrorException`,
 * in production as much as here, and both methods do it. The check is not missing from the file -- `getUpdateTaxData` already writes
 * `array_map('intval', $taxIds ?? [])` three lines above its own unguarded `foreach ($taxIds ...)` -- so the author knew the argument
 * could be null in the branch that computes, and not in the branch that writes.
 *
 * **(2) A shop whose tax module is published but holds no active default setup gets a 500 on every product save that carries a tax.**
 * Both methods read `$SystemTaxVat->id` off `SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->first()` without asking
 * whether a row came back. `taxables.system_tax_setup_id` is a `foreignId` and therefore NOT NULL (`2025_05_26_120912`), so there is no
 * row an attachment could point at in that state, and the honest answer is to write nothing. On the UPDATE path this is worse than a
 * crash: the delete runs BEFORE the setup is read, so the old attachments are gone and then the request dies -- a 500 that loses the
 * configuration it was asked to change.
 *
 * **(3) Editing one product's taxes deletes every other product's attachment to the same taxes.** The delete is
 * `whereIn('tax_id', $oldTaxIds)->where('taxable_type', ...)->where('tax_for', ...)` with **no `taxable_id`**, while the insert beside
 * it names `taxable_id` every time. So two products that both carry VAT, and an edit to the first one's list, leaves the second with
 * no tax attached at all. Nothing in the method or its callers reads as a reason to touch another row.
 */
class ATaxAttachmentNamesOneSetupAndOneRowTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;
    use VatTaxManagement;

    private const CODE_THE_SAVE_USES = 'TAX900';

    /** The two taxes of the shop in these cases. */
    private const VAT = 7;
    private const EXCISE = 9;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        Cache::flush();
        $this->useTaxIncludedPrices();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    // ---- (1) a save that posts no tax list at all ---------------------------------------------------------------------------------

    public function test_the_tax_module_is_published_in_this_tree_so_these_cases_reach_the_writer(): void
    {
        $this->assertSame(
            1,
            getCheckAddonPublishedStatus(moduleName: 'TaxModule'),
            'the module reads as unpublished here, so every case below would pass by not running the writer at all',
        );
    }

    public function test_a_seller_api_add_that_posts_no_tax_list_is_answered_and_not_crashed(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();

        $answer = $this->v3AddAnswer(self::CODE_THE_SAVE_USES, [], ['unit_price' => 10]);

        $this->assertSame(200, $answer->getStatusCode(), 'the add did not complete: ' . json_encode($answer->getData(true)));
        $this->assertTrue(
            DB::table('products')->where('code', self::CODE_THE_SAVE_USES)->exists(),
            'the product was not written, so this case never reached the tax writer',
        );
        $this->assertSame(0, Taxable::count(), 'a save that posted no tax list attached a tax');
    }

    public function test_a_seller_api_update_that_posts_no_tax_list_is_answered_and_not_crashed(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();

        $answer = $this->v3UpdateAnswer($this->theSellersOwnProduct(), self::CODE_THE_SAVE_USES, [], ['unit_price' => 10]);

        $this->assertSame(200, $answer->getStatusCode(), 'the update did not complete: ' . json_encode($answer->getData(true)));
    }

    public function test_a_seller_api_add_attaches_the_taxes_it_posts(): void
    {
        $setupId = $this->givenTheShopHasADefaultTaxSetup();

        $answer = $this->v3AddAnswer(
            self::CODE_THE_SAVE_USES,
            [],
            ['unit_price' => 10, 'tax_ids' => json_encode([self::VAT, self::EXCISE])],
        );

        $this->assertSame(200, $answer->getStatusCode(), 'the add did not complete: ' . json_encode($answer->getData(true)));
        $written = (int) DB::table('products')->where('code', self::CODE_THE_SAVE_USES)->value('id');
        $this->assertSame([self::VAT, self::EXCISE], $this->attachedTo(productId: $written), 'the posted taxes were not attached');
        $this->assertSame(
            [$setupId, $setupId],
            Taxable::orderBy('tax_id')->pluck('system_tax_setup_id')->map(fn ($id): int => (int) $id)->all(),
            'an attachment names a setup other than the shop\'s own',
        );
    }

    public function test_a_null_list_attaches_nothing_rather_than_crashing(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();

        $this->getAddTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: null);

        $this->assertSame(0, Taxable::count(), 'a null list wrote something');
    }

    public function test_a_null_list_on_an_update_clears_the_old_attachments_as_an_empty_list_would(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        $this->attach(productId: 5, taxIds: [self::VAT]);

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: null, oldTaxIds: [self::VAT]);

        $this->assertSame([], $this->attachedTo(productId: 5), 'a null list left the old attachments in place');
    }

    // ---- (2) a shop with no active default setup ----------------------------------------------------------------------------------

    public function test_with_no_default_setup_an_add_attaches_nothing_rather_than_crashing(): void
    {
        $this->getAddTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::VAT, self::EXCISE]);

        $this->assertSame(0, Taxable::count(), 'an attachment was written naming a setup that does not exist');
    }

    public function test_with_no_default_setup_an_update_keeps_the_attachments_it_cannot_replace(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        $this->attach(productId: 5, taxIds: [self::VAT]);
        SystemTaxSetup::query()->update(['is_default' => 0]);

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::EXCISE], oldTaxIds: [self::VAT]);

        $this->assertSame(
            [self::VAT],
            $this->attachedTo(productId: 5),
            'the update deleted the attachments it then could not replace, which is the configuration lost',
        );
    }

    public function test_an_inactive_default_setup_is_no_setup(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        SystemTaxSetup::query()->update(['is_active' => 0]);

        $this->getAddTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::VAT]);

        $this->assertSame(0, Taxable::count(), 'an inactive setup was treated as the shop\'s setup');
    }

    // ---- (3) the row the delete belongs to ----------------------------------------------------------------------------------------

    public function test_editing_one_products_taxes_leaves_another_products_attachment_alone(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        $this->attach(productId: 5, taxIds: [self::VAT]);
        $this->attach(productId: 6, taxIds: [self::VAT]);

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::EXCISE], oldTaxIds: [self::VAT]);

        $this->assertSame([self::VAT], $this->attachedTo(productId: 6), 'the other product lost the tax it carried');
        $this->assertSame([self::EXCISE], $this->attachedTo(productId: 5), 'the edited product did not get the tax it was given');
    }

    public function test_an_attachment_of_another_taxable_type_is_left_alone(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        $this->attach(productId: 5, taxIds: [self::VAT]);
        $this->attach(productId: 5, taxIds: [self::VAT], type: 'App\Models\Category');

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [], oldTaxIds: [self::VAT]);

        $this->assertSame([self::VAT], $this->attachedTo(productId: 5, type: 'App\Models\Category'), 'the category lost its tax');
        $this->assertSame([], $this->attachedTo(productId: 5), 'the product kept a tax its edit removed');
    }

    // ---- what has not changed -----------------------------------------------------------------------------------------------------

    public function test_a_posted_list_is_attached_one_row_per_tax_naming_the_shops_setup(): void
    {
        $setupId = $this->givenTheShopHasADefaultTaxSetup();

        $this->getAddTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::VAT, self::EXCISE]);

        $this->assertSame([self::VAT, self::EXCISE], $this->attachedTo(productId: 5), 'the posted taxes were not attached');
        $this->assertSame(
            [$setupId, $setupId],
            Taxable::orderBy('tax_id')->pluck('system_tax_setup_id')->map(fn ($id): int => (int) $id)->all(),
            'an attachment names a setup other than the shop\'s own',
        );
    }

    public function test_an_update_that_changes_nothing_writes_nothing_and_deletes_nothing(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();
        $this->attach(productId: 5, taxIds: [self::VAT]);
        $before = Taxable::orderBy('id')->pluck('id')->all();

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: [self::VAT], oldTaxIds: [self::VAT]);

        $this->assertSame($before, Taxable::orderBy('id')->pluck('id')->all(), 'an update that changes nothing rewrote the rows');
    }

    public function test_a_list_posted_as_strings_is_attached_as_the_same_set(): void
    {
        $this->givenTheShopHasADefaultTaxSetup();

        $this->getUpdateTaxData(taxableType: 'App\Models\Product', taxableId: 5, taxIds: ['7'], oldTaxIds: []);

        $this->assertSame([self::VAT], $this->attachedTo(productId: 5), 'a tax id posted as a string was not attached');
    }

    // ---- the census the next caller meets -----------------------------------------------------------------------------------------

    public function test_every_caller_of_the_two_writers_hands_them_a_list_and_never_a_null(): void
    {
        $unguarded = [];
        foreach (['getAddTaxData', 'getUpdateTaxData'] as $method) {
            foreach ($this->callSitesOf($method) as $site => $argument) {
                if (!str_contains($argument, '?? []') && !str_contains($argument, '[]')) {
                    $unguarded[] = $site . ' passes taxIds: ' . $argument;
                }
            }
        }

        $this->assertSame([], $unguarded, implode("\n", [
            'A caller hands the tax writer a value that can be null, where its siblings turn an absent field into an empty list:',
            ...$unguarded,
        ]));
    }

    public function test_the_two_writers_are_called_from_the_eight_sites_that_were_measured(): void
    {
        $this->assertSame(4, count($this->callSitesOf('getAddTaxData')), 'getAddTaxData has a number of callers other than four');
        $this->assertSame(4, count($this->callSitesOf('getUpdateTaxData')), 'getUpdateTaxData has a number of callers other than four');
    }

    public function test_neither_writer_reads_an_id_off_a_setup_it_has_not_checked(): void
    {
        $source = (string) file_get_contents(base_path('Modules/TaxModule/app/Traits/VatTaxManagement.php'));

        $this->assertFalse(
            str_contains($source, '$SystemTaxVat->id'),
            'the trait still reads ->id off a setup row that may not be there',
        );
    }

    public function test_the_delete_names_the_row_it_belongs_to(): void
    {
        $source = (string) file_get_contents(base_path('Modules/TaxModule/app/Traits/VatTaxManagement.php'));

        $this->assertTrue(
            str_contains($source, "->where('taxable_id', \$taxableId)"),
            'the delete does not narrow to the taxable it was asked about',
        );
    }

    // ---- harness ------------------------------------------------------------------------------------------------------------------

    private function givenTheShopHasADefaultTaxSetup(): int
    {
        return (int) SystemTaxSetup::create([
            'tax_type' => 'order_wise',
            'tax_payer' => 'vendor',
            'is_default' => 1,
            'is_active' => 1,
            'is_included' => 1,
        ])->id;
    }

    /** @param list<int> $taxIds */
    private function attach(int $productId, array $taxIds, string $type = 'App\Models\Product'): void
    {
        foreach ($taxIds as $taxId) {
            Taxable::create([
                'taxable_type' => $type,
                'taxable_id' => $productId,
                'system_tax_setup_id' => SystemTaxSetup::value('id') ?? 1,
                'tax_id' => $taxId,
                'tax_for' => 'tax_for_orders',
            ]);
        }
    }

    /** @return list<int> the tax ids attached to one taxable, lowest first */
    private function attachedTo(int $productId, string $type = 'App\Models\Product'): array
    {
        return Taxable::where('taxable_type', $type)
            ->where('taxable_id', $productId)
            ->orderBy('tax_id')
            ->pluck('tax_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Every call of one writer, with the `taxIds` argument it passes, read from comment-free source.
     *
     * @return array<string, string> file:method => the argument text
     */
    private function callSitesOf(string $method): array
    {
        $sites = [];
        foreach ([
            'app/Http/Controllers/Vendor/Product/ProductController.php',
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
            'app/Http/Controllers/Admin/Product/ProductController.php',
            'app/Http/Controllers/Admin/Product/CategoryController.php',
        ] as $path) {
            $source = $this->withoutComments((string) file_get_contents(base_path($path)));
            preg_match_all('/' . $method . '\(([^;]*?)\);/s', $source, $calls);
            foreach ($calls[1] ?? [] as $index => $call) {
                preg_match('/taxIds:\s*(.*?)(?:,\s*(?:oldTaxIds|taxFor):|\s*\)?\s*$)/s', $call, $argument);
                $sites[$path . ' ' . $method . '#' . $index] = trim((string) ($argument[1] ?? $call));
            }
        }

        return $sites;
    }

    private function withoutComments(string $source): string
    {
        $kept = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $kept .= str_repeat("\n", substr_count($token[1], "\n"));
                continue;
            }
            $kept .= is_array($token) ? $token[1] : $token;
        }

        return $kept;
    }

    private function theSellersOwnProduct(): int
    {
        return $this->ownProductId ??= $this->insertCodedProduct(
            code: 'OWN200',
            country: 'SA',
            extra: ['user_id' => 5, 'added_by' => 'seller'],
        );
    }

    private ?int $ownProductId = null;
}
