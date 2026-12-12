<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Controllers\RestAPI\v2\seller\ProductController as SellerAppV2;
use App\Http\Requests\API\v3\DigitalProductUploadRequest;
use App\Http\Requests\ProductAddRequest as PanelAddForm;
use App\Http\Requests\ProductUpdateRequest as PanelEditForm;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Every path a seller's file arrives through refuses what this installation will not take, and says the same true thing about it (B-19, A4).
 *
 * There are three kinds of path, and an earlier commit (`c8d810a7`) got the second one wrong: it applied the fix to
 * `API/v3/Product{Add,Update}Request`, two classes the v3 seller controller imports and never type-hints, which this repository's own guard
 * already filed as dead code. Those two are deleted. The live paths are:
 *
 *   the panel      `ProductAddRequest` and `ProductUpdateRequest`, real form requests, driven here through their own `after()` closures.
 *   the seller app the inline `Validator::make` of `RestAPI/v3/seller/ProductController::add_new` and `::updateProduct`, driven here through
 *                  the controller with a seller's token, as the app drives them.
 *   the endpoint   `upload_digital_product`, on v2 and v3, which stores one file and answers its name.
 *
 * Between them they asked the same three questions in six ways, which was three measurable defects:
 *
 *   the size      `getFileUploadMaxSize(type: 'file')` answers `min(the server's own upload limit, 50)` megabytes -- 2 MB where this suite
 *                 runs, because `upload_max_filesize` is `2M`. Four sites of the panel's forms measured a fixed `10 * 1024 * 1024` instead,
 *                 so on this installation they accepted a 9 MB file the server itself refuses, and on one that allows 50 MB they refused at
 *                 10 MB what `digital_file_ready` beside them accepted at 50 -- naming "10MB", a limit nobody had set. The seller app's six
 *                 live sites asked the size NOTHING AT ALL, so a preview file or a digital file of any size was taken; that is what the cases
 *                 below over the live routes measure. And v3's upload endpoint asked for the IMAGE limit for a file whose own limit is 50.
 *   the extension every path asks `getDisallowedExtensionsListArray()`, around forty names, and the live sites asked it correctly -- in six
 *                 hand-written ladders of the same eight lines, now one call each.
 *   the sentence  two of the panel's refusals named six extensions while refusing forty.
 *
 * Nothing here creates a product: every request is made to fail on a field that has nothing to do with its upload (no price).
 */
class EveryPathThatTakesASellersUploadRefusesWhatTheInstallationWillNotTakeTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use BuildsTaxModuleWorld;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** The files, requests and endpoints that take a product's uploads: the size question has one owner, and these six ask it of nobody else. */
    private const UPLOAD_PATHS = [
        'app/Http/Requests/ProductAddRequest.php',
        'app/Http/Requests/ProductUpdateRequest.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Requests/API/v3/DigitalProductUploadRequest.php',
        'app/Http/Requests/API/v3/ProductUploadImageRequest.php',
    ];

    /** The two endpoints that take the digital file itself, whose maximum is the file limit and not the image one. */
    private const DIGITAL_FILE_ENDPOINTS = [
        'app/Http/Requests/API/v3/DigitalProductUploadRequest.php',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
    ];

    private int $productId = 0;
    private int $sellersProductId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createTaxModuleTables();
        $this->createSellerTables();
        $this->createTheTableTheDigitalPathsRead();
        Cache::flush();
        $this->useTaxIncludedPrices();

        $this->productId = $this->insertCodedProduct(code: 'SKU100', extra: ['images' => json_encode(['a.png'])]);
        $this->sellersProductId = $this->insertCodedProduct(
            code: 'SKU200',
            extra: ['images' => json_encode(['a.png']), 'added_by' => 'seller', 'user_id' => 5],
        );
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /**
     * The edit paths query this table, and SQLite has not got it; the columns are the migration's own, nullability included. It is created
     * after createSellerTables(), which makes a two-column stand-in of it for the seller API's own relation.
     */
    private function createTheTableTheDigitalPathsRead(): void
    {
        Schema::dropIfExists('digital_product_variations');
        Schema::create('digital_product_variations', function (Blueprint $table): void {
            $table->id();
            $table->integer('product_id');
            $table->string('variant_key')->nullable();
            $table->string('sku')->nullable();
            $table->decimal('price', 40, 20)->nullable();
            $table->string('file')->nullable();
            $table->timestamps();
        });
    }

    // ---- the panel's two forms -------------------------------------------------------------------------------------------------

    /** @return array<string, array{0: class-string}> the two forms a panel upload arrives through */
    public static function panelForms(): array
    {
        return [
            'the panel add form' => [PanelAddForm::class],
            'the panel edit form' => [PanelEditForm::class],
        ];
    }

    /** @param class-string $form */
    #[DataProvider('panelForms')]
    public function test_a_preview_file_over_the_limit_this_installation_has_is_refused_by_the_panel(string $form): void
    {
        $refusals = $this->panelRefusalsAbout('files', $form, ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    /** @param class-string $form */
    #[DataProvider('panelForms')]
    public function test_no_panel_refusal_names_a_limit_this_installation_does_not_have(string $form): void
    {
        $refusals = $this->panelRefusalsAbout('files', $form, ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);

        $this->assertNotSame([], $refusals, 'nothing was refused, so this check would pass on a form that refuses nothing at all');

        foreach ($refusals as $refusal) {
            $this->assertStringNotContainsString('10MB', $refusal, 'a refusal names a fixed 10 MB, which is not the limit'
                . ' getFileUploadMaxSize() answers unless the server happens to allow exactly that');
        }
    }

    /** @param class-string $form */
    #[DataProvider('panelForms')]
    public function test_a_preview_file_within_the_limit_is_not_refused_by_the_panel_for_its_size(string $form): void
    {
        $this->assertSame([], $this->panelRefusalsAbout('files', $form, ['preview_file' => $this->fileOf(1)]));
    }

    /**
     * The four names are one per reason: the case the sender chose, and three that only the forty-name list refuses.
     *
     * @param class-string $form
     */
    #[DataProvider('panelForms')]
    public function test_a_dangerous_extension_is_refused_by_the_panel_whatever_its_case(string $form): void
    {
        foreach (['payload.PHP', 'payload.phtml', 'payload.phar', 'payload.bat'] as $name) {
            $refusals = $this->panelRefusalsAbout('files', $form, ['preview_file' => $this->fileOf(1, $name)]);

            $this->assertStringContainsString(
                translate('are_not_supported'),
                implode(' | ', $refusals),
                "{$name} was not refused by {$form}",
            );
        }
    }

    /** @param class-string $form */
    #[DataProvider('panelForms')]
    public function test_a_string_where_the_panels_preview_file_goes_is_answered_rather_than_crashing(string $form): void
    {
        $refusals = $this->panelRefusalsAbout('files', $form, [], ['preview_file' => 'payload.php']);

        $this->assertNotContains(
            translate('are_not_supported'),
            $refusals,
            'a string in the preview file field is not a file, so there is no extension to refuse it for',
        );
    }

    /** @param class-string $form */
    #[DataProvider('panelForms')]
    public function test_a_digital_variation_file_over_the_limit_is_refused_by_the_panel(string $form): void
    {
        $files = ['digital_files' => [$this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')]];
        $parameters = [
            'product_type' => 'digital',
            'digital_product_type' => 'ready_product',
            'extensions_type' => ['pdf'],
            'extensions_options_pdf' => ['a4'],
        ];

        $refusals = $this->panelRefusalsAbout('digital_files.0', $form, $files, $parameters);

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
        $this->assertStringNotContainsString('10MB', $refusals[0]);
    }

    // ---- the seller app's live add and edit ------------------------------------------------------------------------------------

    public function test_the_live_seller_add_refuses_a_preview_file_over_the_limit_this_installation_has(): void
    {
        $answer = $this->v3AddAnswer('SKU900', ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);
        $refusals = $this->refusalsAboutTheField($answer, 'files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
        $this->assertStringNotContainsString('10MB', $refusals[0]);
    }

    public function test_the_live_seller_edit_refuses_a_preview_file_over_the_limit_this_installation_has(): void
    {
        $answer = $this->v3UpdateAnswer($this->sellersProductId, 'SKU200', ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);
        $refusals = $this->refusalsAboutTheField($answer, 'files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    public function test_the_live_seller_add_takes_a_preview_file_within_the_limit(): void
    {
        $answer = $this->v3AddAnswer('SKU900', ['preview_file' => $this->fileOf(1)]);

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'files'));
    }

    public function test_the_live_seller_add_still_refuses_a_dangerous_extension(): void
    {
        $answer = $this->v3AddAnswer('SKU900', ['preview_file' => $this->fileOf(1, 'payload.PHTML')]);

        $this->assertSame(
            [translate('The_uploaded_file_type_is_not_supported') . '!'],
            $this->refusalsAboutTheField($answer, 'files'),
        );
    }

    public function test_a_string_where_the_live_sellers_preview_file_goes_is_answered_rather_than_crashing(): void
    {
        $answer = $this->v3AddAnswer('SKU900', [], ['preview_file' => 'payload.php']);

        $this->assertSame(
            [translate('The_uploaded_file_type_is_not_supported') . '!'],
            $this->refusalsAboutTheField($answer, 'files'),
            'a name posted back carries its extension, and the live path read it as a name before this change too',
        );
    }

    public function test_the_live_seller_add_refuses_a_digital_variation_file_over_the_limit(): void
    {
        $answer = $this->v3AddAnswer('SKU900', ['digital_files_pdf_a4' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')], $this->digitalFields());
        $refusals = $this->refusalsAboutTheField($answer, 'digital_files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    public function test_the_live_seller_edit_refuses_a_digital_variation_file_over_the_limit(): void
    {
        $answer = $this->v3UpdateAnswer(
            $this->sellersProductId,
            'SKU200',
            ['digital_files_pdf_a4' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')],
            $this->digitalFields(),
        );
        $refusals = $this->refusalsAboutTheField($answer, 'digital_files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    public function test_the_live_seller_add_refuses_a_ready_digital_file_over_the_limit(): void
    {
        $answer = $this->v3AddAnswer('SKU900', ['digital_file_ready' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')], $this->digitalFields());
        $refusals = $this->refusalsAboutTheField($answer, 'files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    public function test_the_live_seller_edit_refuses_a_ready_digital_file_over_the_limit(): void
    {
        $answer = $this->v3UpdateAnswer(
            $this->sellersProductId,
            'SKU200',
            ['digital_file_ready' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')],
            $this->digitalFields(),
        );
        $refusals = $this->refusalsAboutTheField($answer, 'files');

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    // ---- the two upload endpoints ---------------------------------------------------------------------------------------------

    /**
     * v3's endpoint is reached through a form request, so what is driven here is its rules rather than its route: a form request is
     * validated while the router resolves it, and the controller method never sees an invalid one.
     */
    public function test_the_v3_digital_upload_endpoint_refuses_a_file_over_the_limit(): void
    {
        $rules = (new DigitalProductUploadRequest())->rules();
        $over = Validator::make(['digital_file_ready' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')], $rules);
        $within = Validator::make(['digital_file_ready' => $this->fileOf(1, 'manual.pdf')], $rules);

        $this->assertNotSame([], $over->errors()->get('digital_file_ready'));
        $this->assertSame([], $within->errors()->get('digital_file_ready'));
    }

    public function test_the_v2_digital_upload_endpoint_refuses_a_file_over_the_limit(): void
    {
        $over = app(SellerAppV2::class)->upload_digital_product(
            $this->sellerRequest('/api/v2/seller/products/digital-product-file-upload', [], ['digital_file_ready' => $this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')]),
        );

        $this->assertNotSame([], $this->refusalsAboutTheField($over, 'digital_file_ready'));
    }

    public function test_the_v2_digital_upload_endpoint_takes_a_file_within_the_limit(): void
    {
        $within = app(SellerAppV2::class)->upload_digital_product(
            $this->sellerRequest('/api/v2/seller/products/digital-product-file-upload', [], ['digital_file_ready' => $this->fileOf(1, 'manual.pdf')]),
        );

        $this->assertSame([], $this->refusalsAboutTheField($within, 'digital_file_ready'));
    }

    // ---- the census -----------------------------------------------------------------------------------------------------------

    public function test_no_path_that_takes_a_sellers_upload_measures_its_size_by_hand(): void
    {
        foreach (self::UPLOAD_PATHS as $path) {
            $source = $this->sourceOf($path);

            $this->assertDoesNotMatchRegularExpression('/\d+\s*\*\s*1024\s*\*\s*1024/', $source, "{$path} measures an upload against a byte count written into it");
            $this->assertStringNotContainsString('getSize()', $source, "{$path} measures an upload's size itself rather than asking UploadsAnInstallationWillTake");
        }
    }

    public function test_every_maximum_these_paths_name_comes_from_the_installations_own_limit(): void
    {
        foreach (self::UPLOAD_PATHS as $path) {
            foreach ($this->maximaOf($this->sourceOf($path)) as $maximum) {
                $this->assertStringContainsString('getFileUploadMaxSize(', $maximum, "{$path} bounds an upload by {$maximum}, which is not this installation's limit");
            }
        }
    }

    /**
     * `getFileUploadMaxSize()` defaults to the image limit, 20 MB, where a file's own is 50. On this installation both answer the server's
     * own 2 MB, so no request can show the difference: what is checked is that the call names the file limit, because on an installation
     * whose server allows 50 MB the image default refuses at 21 MB a digital file the add path beside it takes at 50.
     */
    public function test_the_two_digital_file_endpoints_ask_for_the_file_limit_and_not_the_image_one(): void
    {
        foreach (self::DIGITAL_FILE_ENDPOINTS as $path) {
            foreach ($this->maximaOf($this->sourceOf($path)) as $maximum) {
                $this->assertStringContainsString("getFileUploadMaxSize(type: 'file'", $maximum, "{$path} bounds a digital file by {$maximum}, not by the file limit");
            }
        }
    }

    /** The one path that takes an image keeps the image limit: this is what the call with no type is for, and it is not a miss. */
    public function test_the_image_endpoint_keeps_the_image_limit(): void
    {
        $this->assertStringContainsString(
            'getFileUploadMaxSize(unit: \'kb\')',
            $this->sourceOf('app/Http/Requests/API/v3/ProductUploadImageRequest.php'),
        );
    }

    public function test_the_sentence_about_the_limit_has_one_source(): void
    {
        foreach (self::UPLOAD_PATHS as $path) {
            $this->assertStringNotContainsString(
                'File_size_exceeds_the_maximum_limit_of_',
                $this->sourceOf($path),
                "{$path} writes the refusal itself; UploadsAnInstallationWillTake::theLimitTheInstallationHas() is where it is written",
            );
        }
    }

    public function test_the_two_dead_v3_request_classes_are_gone(): void
    {
        foreach (['ProductAddRequest', 'ProductUpdateRequest'] as $class) {
            $this->assertFileDoesNotExist(base_path("app/Http/Requests/API/v3/{$class}.php"), "the v3 {$class} was dead code: imported by the"
                . ' seller controller and never type-hinted, so a rule added to it protects nothing');
            $this->assertStringNotContainsString(
                "App\\Http\\Requests\\API\\v3\\{$class}",
                $this->sourceOf('app/Http/Controllers/RestAPI/v3/seller/ProductController.php'),
            );
        }
    }

    // ---- the drivers ----------------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> what a digital product with one variation of one extension carries, as the seller app sends it */
    private function digitalFields(): array
    {
        return [
            'product_type' => 'digital',
            'digital_product_type' => 'ready_product',
            'extensions_type' => json_encode(['pdf']),
            'extensions_options_pdf' => json_encode(['a4']),
        ];
    }

    private function limitInKilobytes(): int
    {
        return getFileUploadMaxSize(type: 'file', unit: 'kb');
    }

    private function fileOf(int $kilobytes, string $name = 'manual.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes);
    }

    private function sourceOf(string $path): string
    {
        return file_exists(base_path($path)) ? (string) file_get_contents(base_path($path)) : '';
    }

    /**
     * Every maximum a source names as a validation rule, with what it is built from.
     *
     * @return list<string>
     */
    private function maximaOf(string $source): array
    {
        preg_match_all("/'max:'\s*\.\s*[^,\n]+/", $source, $found);

        return $found[0];
    }

    /**
     * What one of the panel's forms says about one field, with its real `after()` closures run against a real request.
     *
     * @param class-string $form
     * @param array<string, mixed> $files
     * @param array<string, mixed> $parameters
     * @return list<string>
     */
    private function panelRefusalsAbout(string $field, string $form, array $files, array $parameters = []): array
    {
        $request = $this->thePanelForm($form, $parameters, $files);
        $validator = Validator::make($request->all(), []);

        foreach ($request->after() as $check) {
            $check($validator);
        }

        return array_values($validator->errors()->get($field));
    }

    /**
     * The panel's edit form takes a repository and reads the product's id off the route, so it is built from a base request with a route of
     * its own; the add form is a plain form request.
     *
     * @param class-string $form
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $files
     */
    private function thePanelForm(string $form, array $parameters, array $files): Request
    {
        if ($form !== PanelEditForm::class) {
            return $form::create(uri: '/products/add', method: 'POST', parameters: $parameters, files: $files);
        }

        $base = Request::create("/admin/products/update/{$this->productId}", 'POST', $parameters, [], $files);
        $request = PanelEditForm::createFrom($base, new PanelEditForm(app(ProductRepositoryInterface::class)));
        $request->setRouteResolver(fn () => new class($this->productId) {
            public function __construct(private readonly int $id)
            {
            }

            /** The real route carries `id` and nothing else, and a form request reads an absent key off the route. */
            public function parameter(string $name, mixed $default = null): mixed
            {
                return $name === 'id' ? $this->id : $default;
            }

            /** `offsetExists` on a form request reads the route's parameters beside the post, so the stub answers both. */
            public function parameters(): array
            {
                return ['id' => $this->id];
            }
        });

        return $request;
    }
}
