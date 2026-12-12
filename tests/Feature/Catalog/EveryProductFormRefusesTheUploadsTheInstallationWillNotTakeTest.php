<?php

namespace Tests\Feature\Catalog;

use App\Http\Requests\API\v3\ProductAddRequest as SellerAppAddForm;
use App\Http\Requests\API\v3\ProductUpdateRequest as SellerAppEditForm;
use App\Http\Requests\ProductAddRequest as PanelAddForm;
use App\Http\Requests\ProductUpdateRequest as PanelEditForm;
use App\Contracts\Repositories\ProductRepositoryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\TestCase;

/**
 * All four product forms refuse the uploads this installation will not take, and say the same true thing about them (B-19, A4).
 *
 * The four are the panel's add and edit screens and their seller-app twins under `API/v3`. They asked the same questions six different
 * ways, which is three measurable defects:
 *
 *   the size      `getFileUploadMaxSize(type: 'file')` answers `min(the server's own upload limit, 50)` megabytes -- 2 MB where this
 *                 suite runs, because `upload_max_filesize` is `2M`. Four sites measured a fixed `10 * 1024 * 1024` instead, so on this
 *                 installation they accepted a 9 MB file the server itself refuses, and on one that allows 50 MB they refused at 10 MB
 *                 what `digital_file_ready` beside them accepted at 50 -- naming "10MB", a limit nobody had set.
 *   the extension the panel forms ask `getDisallowedExtensionsListArray()`, around forty names. The seller app's two forms carried a
 *                 literal `['php', 'java', 'js', 'html', 'exe', 'sh']`, so `payload.phtml`, `payload.phar`, `payload.aspx` and
 *                 `payload.bat` were refused by the panel and taken by the app, and they compared in the sender's own case against a
 *                 lower-case list, so `payload.PHP` passed too.
 *   the sentence  the two forms that named six extensions were refusing forty of them.
 *
 * The seller app's two forms also read the field as `$this->preview_file`, which is whatever the post carried, so a plain string in it
 * called `getClientOriginalExtension()` on a string: a 500 from the check that exists to refuse the file. The panel's pair was fixed
 * at `679bebc7`; this is the other half of the same defect.
 *
 * Every case here drives the real form request and reads the refusals off the validator.
 */
class EveryProductFormRefusesTheUploadsTheInstallationWillNotTakeTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsCodeScopeCatalog;
    use BuildsTaxModuleWorld;

    private int $productId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createTaxModuleTables();
        $this->createTheTableTheEditFormsAfterReads();
        $this->productId = $this->insertCodedProduct(code: 'SKU100', extra: ['images' => json_encode(['a.png'])]);
    }

    /** The edit form's `after()` queries this table, and SQLite has not got it; the columns are the migration's own, nullability included. */
    private function createTheTableTheEditFormsAfterReads(): void
    {
        if (Schema::hasTable('digital_product_variations')) {
            return;
        }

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

    /** @return array<string, array{0: class-string}> the four forms a seller's upload can arrive through */
    public static function forms(): array
    {
        return [
            'the panel add form' => [PanelAddForm::class],
            'the panel edit form' => [PanelEditForm::class],
            "the seller app's add form" => [SellerAppAddForm::class],
            "the seller app's edit form" => [SellerAppEditForm::class],
        ];
    }

    /** @return array<string, array{0: class-string}> the two forms that take a file per digital variation */
    public static function formsWithDigitalVariations(): array
    {
        return [
            'the panel add form' => [PanelAddForm::class],
            'the panel edit form' => [PanelEditForm::class],
        ];
    }

    /** @param class-string $form */
    #[DataProvider('forms')]
    public function test_a_preview_file_over_the_limit_this_installation_has_is_refused(string $form): void
    {
        $refusals = $this->refusalsAbout('files', $form, ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    /** @param class-string $form */
    #[DataProvider('forms')]
    public function test_no_refusal_names_a_limit_this_installation_does_not_have(string $form): void
    {
        $refusals = $this->refusalsAbout('files', $form, ['preview_file' => $this->fileOf($this->limitInKilobytes() + 1)]);

        $this->assertNotSame([], $refusals, 'nothing was refused, so this check would pass on a form that refuses nothing at all');

        foreach ($refusals as $refusal) {
            $this->assertStringNotContainsString('10MB', $refusal, 'a refusal names a fixed 10 MB, which is not the limit'
                . ' getFileUploadMaxSize() answers unless the server happens to allow exactly that');
        }
    }

    /** @param class-string $form */
    #[DataProvider('forms')]
    public function test_a_preview_file_within_the_limit_is_not_refused_for_its_size(string $form): void
    {
        $this->assertSame([], $this->refusalsAbout('files', $form, ['preview_file' => $this->fileOf(1)]));
    }

    /**
     * The four names are one per reason: the case the sender chose, and three that the panel's forty-name list refuses and the app's
     * six-name list did not.
     *
     * @param class-string $form
     */
    #[DataProvider('forms')]
    public function test_a_dangerous_extension_is_refused_whatever_its_case_and_whichever_list_named_it(string $form): void
    {
        foreach (['payload.PHP', 'payload.phtml', 'payload.phar', 'payload.bat'] as $name) {
            $refusals = $this->refusalsAbout('files', $form, ['preview_file' => $this->fileOf(1, $name)]);

            $this->assertStringContainsString(
                translate('are_not_supported'),
                implode(' | ', $refusals),
                "{$name} was not refused by {$form}",
            );
        }
    }

    /** @param class-string $form */
    #[DataProvider('forms')]
    public function test_a_string_where_the_preview_file_goes_is_answered_rather_than_crashing(string $form): void
    {
        $refusals = $this->refusalsAbout('files', $form, [], ['preview_file' => 'payload.php']);

        $this->assertNotContains(
            translate('are_not_supported'),
            $refusals,
            'a string in the preview file field is not a file, so there is no extension to refuse it for',
        );
    }

    /** @param class-string $form */
    #[DataProvider('formsWithDigitalVariations')]
    public function test_a_digital_variation_file_over_the_limit_this_installation_has_is_refused(string $form): void
    {
        $files = ['digital_files' => [$this->fileOf($this->limitInKilobytes() + 1, 'manual.zip')]];
        $parameters = [
            'product_type' => 'digital',
            'digital_product_type' => 'ready_product',
            'extensions_type' => ['pdf'],
            'extensions_options_pdf' => ['a4'],
        ];

        $refusals = $this->refusalsAbout('digital_files.0', $form, $files, $parameters);

        $this->assertCount(1, $refusals, 'the file was refused ' . count($refusals) . ' times: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
        $this->assertStringNotContainsString('10MB', $refusals[0]);
    }

    private function limitInKilobytes(): int
    {
        return getFileUploadMaxSize(type: 'file', unit: 'kb');
    }

    private function fileOf(int $kilobytes, string $name = 'manual.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes);
    }

    /**
     * What one form says about one field, with the real `after()` closures -- or the real `withValidator()`, which is where the seller
     * app's pair keeps the same checks -- run against a real request.
     *
     * @param class-string $form
     * @param array<string, mixed> $files
     * @param array<string, mixed> $parameters
     * @return list<string>
     */
    private function refusalsAbout(string $field, string $form, array $files, array $parameters = []): array
    {
        $request = $this->theForm($form, $parameters, $files);
        $validator = Validator::make($request->all(), []);

        if (method_exists($request, 'after')) {
            foreach ($request->after() as $check) {
                $check($validator);
            }
        } else {
            $request->withValidator($validator);
            $validator->passes();
        }

        return array_values($validator->errors()->get($field));
    }

    /**
     * The panel's edit form takes a repository and reads the product's id off the route, so it is built from a base request with a
     * route of its own; the other three are plain form requests.
     *
     * @param class-string $form
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $files
     */
    private function theForm(string $form, array $parameters, array $files): Request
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
