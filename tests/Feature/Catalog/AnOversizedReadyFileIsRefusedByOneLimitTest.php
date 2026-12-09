<?php

namespace Tests\Feature\Catalog;

use App\Http\Requests\ProductAddRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\TestCase;

/**
 * A digital ready file that is too large is refused by ONE limit: the one the installation really has (B-19, A4).
 *
 * `getFileUploadMaxSize(type: 'file')` answers `min(the server's own upload limit, 50)` megabytes, so what a seller may upload depends on
 * the installation -- 2 MB where this suite runs, because `upload_max_filesize` is `2M`. The add form checked the same file against that
 * limit TWICE and gave the two refusals different words: one naming the real limit, one saying flatly "File size exceeds the maximum limit
 * of 10MB". A seller uploading a 3 MB file was told two different limits in one response, and the one a reader would believe -- the
 * explicit number -- was the false one. The edit form of the same product had one check and one sentence; the duplicate was in the add form
 * alone, which is why the duplicate net put the two methods together at 1,176 shared runs.
 *
 * This drives the real `after()` closures of the real form request, with a real `UploadedFile`, and reads the refusals off the validator.
 */
class AnOversizedReadyFileIsRefusedByOneLimitTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsCodeScopeCatalog;
    use BuildsTaxModuleWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createTaxModuleTables();
    }

    public function test_a_ready_file_over_the_limit_is_refused_once_by_the_limit_this_installation_has(): void
    {
        $refusals = $this->refusalsForAReadyFileOf(kilobytes: $this->limitInKilobytes() + 1);

        $this->assertCount(1, $refusals, 'the same file was refused by more than one limit: ' . implode(' | ', $refusals));
        $this->assertStringContainsString((string) getFileUploadMaxSize(type: 'file'), $refusals[0]);
    }

    public function test_no_refusal_names_a_limit_this_installation_does_not_have(): void
    {
        foreach ($this->refusalsForAReadyFileOf(kilobytes: $this->limitInKilobytes() + 1) as $refusal) {
            $this->assertStringNotContainsString('10MB', $refusal, 'a refusal names a fixed 10 MB limit, which is not what'
                . ' getFileUploadMaxSize() answers unless the server happens to allow exactly that');
        }
    }

    public function test_a_ready_file_within_the_limit_is_not_refused_for_its_size(): void
    {
        $this->assertSame([], $this->refusalsForAReadyFileOf(kilobytes: 1));
    }

    public function test_a_ready_file_whose_extension_is_disallowed_is_still_refused(): void
    {
        $refusals = $this->refusalsForAReadyFileOf(kilobytes: 1, name: 'payload.php');

        $this->assertCount(1, $refusals);
        $this->assertStringContainsString(translate('The_uploaded_file_type_is_not_supported'), $refusals[0]);
    }

    private function limitInKilobytes(): int
    {
        return getFileUploadMaxSize(type: 'file', unit: 'kb');
    }

    /** @return list<string> what the form says about `digital_file_ready`, in the order it says it */
    private function refusalsForAReadyFileOf(int $kilobytes, string $name = 'manual.zip'): array
    {
        $request = ProductAddRequest::create(
            uri: '/admin/products/add',
            method: 'POST',
            parameters: ['product_type' => 'digital', 'digital_product_type' => 'ready_product'],
            files: ['digital_file_ready' => UploadedFile::fake()->create($name, $kilobytes)],
        );

        $validator = Validator::make($request->all(), []);
        foreach ($request->after() as $check) {
            $check($validator);
        }

        return array_values($validator->errors()->get('digital_file_ready'));
    }
}
