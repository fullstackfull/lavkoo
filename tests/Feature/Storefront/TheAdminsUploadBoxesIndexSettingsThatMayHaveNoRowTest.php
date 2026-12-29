<?php

namespace Tests\Feature\Storefront;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * THE FIVE UPLOAD BOXES OF THE WEBSITE-SETUP FORM, EACH READING A SETTING WHOSE ROW MAY NOT BE THERE.
 *
 * `WebsiteSetupController::getView()` builds one `$businessSetting` entry per box, each of them
 * `getWebConfig(name: '<row>') ?? ''`. That `?? ''` turns the null a missing `business_settings` row gives into an empty STRING,
 * which moves the failure rather than closing it: on PHP 8 `''['path']` is `TypeError: Cannot access offset of type string on
 * string`, and a 500 on the one page an administrator opens to upload the picture that is missing.
 *
 * WHAT IS RENDERED HERE is the part of the form that holds the five boxes, once for each box without its row while the other four
 * have theirs, and once the other way round. Whichever is missing, the page answers, all five boxes stand on it, the missing one
 * asks for a picture and shows none, and the others show theirs and ask for nothing: a guard that silenced the crash by hiding the
 * box on an install that needs it, or by insisting on an upload where there is a picture already, would be a worse fault than the
 * one it closed.
 *
 * The census keeps the family shut: a box added to the form is one more file field than the five below, and fails here.
 */
final class TheAdminsUploadBoxesIndexSettingsThatMayHaveNoRowTest extends TestCase
{
    /** The part of the form that holds the boxes. */
    private const FORM = 'admin-views.business-settings.website-setup._marks';

    /** The controller that builds the array the form reads, relative to `app/`. */
    private const CONTROLLER = 'Http/Controllers/Admin/BusinessSettings/WebsiteSetupController.php';

    /** Each box, as the form's array spells it => the `business_settings` row the controller reads for it, which is the name of its file field too. */
    private const BOXES = [
        'web_logo' => 'company_web_logo',
        'mob_logo' => 'company_mobile_logo',
        'fav_icon' => 'company_fav_icon',
        'footer_logo' => 'company_footer_logo',
        'loader_gif' => 'loader_gif',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        parent::tearDown();
    }

    #[DataProvider('everyBox')]
    public function test_the_controller_still_defaults_each_box_to_a_string(string $box, string $row): void
    {
        $controller = (string) file_get_contents(app_path(self::CONTROLLER));

        $this->assertStringContainsString(
            "'{$box}' => getWebConfig(name: '{$row}') ?? ''",
            $controller,
            "the admin form no longer gets its {$box} as a string-defaulted setting, so the fixtures below are the wrong state",
        );
    }

    /** @return array<string, array{box: string, row: string}> */
    public static function everyBox(): array
    {
        $cases = [];

        foreach (self::BOXES as $box => $row) {
            $cases[$box] = ['box' => $box, 'row' => $row];
        }

        return $cases;
    }

    public function test_the_form_holds_these_five_boxes_and_no_other(): void
    {
        $this->assertEqualsCanonicalizing(array_values(self::BOXES), array_keys($this->theBoxes(kept: [])));
    }

    #[DataProvider('everyBox')]
    public function test_a_box_without_its_row_asks_for_a_picture_and_the_others_do_not(string $box, string $row): void
    {
        $boxes = $this->theBoxes(kept: array_diff(array_keys(self::BOXES), [$box]));

        $this->assertCount(count(self::BOXES), $boxes, "a box is hidden on an install that has no {$box}, which is the install that needs it");
        $this->assertSame(['asks' => true, 'shows' => false], $boxes[$row], "the {$box} an install has none of is not asked for, or shows a picture that is not there");
        foreach (array_diff_key($boxes, [$row => true]) as $other => $stands) {
            $this->assertSame(['asks' => false, 'shows' => true], $stands, "{$other} insists on an upload where there is a picture already, or does not show it");
        }
    }

    #[DataProvider('everyBox')]
    public function test_a_box_with_its_row_shows_its_picture_whatever_the_others_lack(string $box, string $row): void
    {
        $boxes = $this->theBoxes(kept: [$box]);

        $this->assertSame(['asks' => false, 'shows' => true], $boxes[$row]);
        foreach (array_diff_key($boxes, [$row => true]) as $other => $stands) {
            $this->assertSame(['asks' => true, 'shows' => false], $stands, $other);
        }
    }

    /**
     * What a configured install hands the form for a box: `shapeWebConfigValue()` passes each of these settings through
     * `storageLink()`, which returns `key`, `path` and `status` together and never `path` alone.
     *
     * @return array{key: string, path: string, status: int}
     */
    private static function aKeptPicture(string $box): array
    {
        return ['key' => $box . '.png', 'path' => 'https://shop.example/storage/company/' . $box . '.png', 'status' => 200];
    }

    /**
     * @param list<string> $kept the boxes whose setting has a row
     *
     * @return array<string, array{asks: bool, shows: bool}> by the name of the file field: does it insist on an upload, and does its own picture stand in it
     */
    private function theBoxes(array $kept): array
    {
        $settings = [];
        foreach (array_keys(self::BOXES) as $box) {
            $settings[$box] = in_array($box, $kept, true) ? self::aKeptPicture($box) : '';
        }

        $form = new DOMDocument();
        @$form->loadHTML('<?xml encoding="utf-8"?>' . view(self::FORM, ['businessSetting' => $settings])->render());
        $found = new DOMXPath($form);

        $boxes = [];
        foreach ($found->query('//input[@type="file"]') as $field) {
            assert($field instanceof DOMElement);
            $box = array_search($field->getAttribute('name'), self::BOXES, true);
            $pictures = $found->query('ancestor::article[1]//img[contains(@src, "' . $box . '.png")]', $field);
            $boxes[$field->getAttribute('name')] = ['asks' => $field->hasAttribute('required'), 'shows' => $pictures->length > 0];
        }

        return $boxes;
    }
}
