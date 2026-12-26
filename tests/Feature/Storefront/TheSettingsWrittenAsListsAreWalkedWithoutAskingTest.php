<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\InstallController;
use App\Services\FeaturesSectionService;
use App\Services\LanguageService;
use App\Services\SocialLoginService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use Tests\TestCase;

/**
 * THE SETTINGS THAT ARE STORED AS LISTS, AND THE TWENTY-FOUR PLACES THAT WALK ONE WITHOUT ASKING WHAT IT HOLDS.
 *
 * A `business_settings` row keeps its value as TEXT. Six of these settings hold a JSON list -- `language`, `social_login`,
 * `apple_login`, `company_reliability`, `auction_commitments`, `features_section_bottom`, `pnc_language` -- and every screen
 * that shows or rewrites one decodes that text itself and walks the result. `json_decode()` answers NULL for an empty string,
 * for the word `null`, and for anything that is not JSON, and on PHP 8 `foreach (null)` and `count(null)` both raise, which
 * this application's handler turns into a 500.
 *
 * THAT STATE IS NOT HYPOTHETICAL -- IT IS WHAT THE INSTALLER WRITES. `InstallationTrail::company_riliability_import()` builds
 * the four default reliability cards and then stores them with
 *
 *     BusinessSetting::insert(['type' => 'company_reliability'], ['value' => json_encode($data)]);
 *
 * `insert()` takes ONE array. The second is dropped, so what is written is a row whose `value` was never set, and the four
 * cards the method exists to install are thrown away. That call is reached from `addSystemPrimaryData()` on every fresh
 * install and from `UpdateClass` on every upgrade, which puts the unreadable row on every installation there is.
 *
 * WHAT IT COSTS: `getWebConfig(name: 'company_reliability')` raises inside the ACCESSOR, on its own `foreach ($config ...)`,
 * so a `?? []` or an `!= null` written at the call site never runs. The storefront home page (`home.blade.php:428`), the
 * product page (`products/details.blade.php:806`), the checkout's order summary and the customer app's configuration answer
 * (`ConfigController:197`) each read it that way, and so does the admin screen an operator would open to fix it. The
 * `auction_commitments` branch of the same accessor is the same code a second time, and the auction product page guards it
 * with `@if(!empty(getWebConfig(...)))` -- a guard that raises while being evaluated.
 *
 * THE OTHER TWENTY-TWO are the writers and the panels. Each writer is handed the row itself, because each rewrites it: the
 * five language screens, the two social-login screens, the two features-section screens, the language delete's second list
 * and the upgrade path's two. Twelve of them declare that row as a non-nullable `object`, while the controller above them
 * fetches it with `getFirstWhere()`, which answers NULL when the row is not there -- so those twelve are a TypeError before
 * the decode is even reached, and the nullable `object|null` of `getBottomSectionData()` next door is what shows it was an
 * oversight.
 *
 * THE VENDOR PANEL'S HEADER is the sixth file and the one with no excuse: it reads the row with a model call of its own and
 * then decodes it four times. Two of those four are behind `@if(!empty($lang))` with `$lang['value'] ?? '[]'`, which closes
 * the absent row and leaves the malformed one; the other two, in the second layout block, carry no guard of any kind, so a
 * vendor signing in to an installation whose language row is not there is served a 500 by the header itself. The v2 header
 * guards its own decode with a ternary on the ROW, which is the same half-measure: a row holding a word still decodes to
 * null and is still walked twice.
 *
 * THE GUARD IS THE IDIOM THAT IS ALREADY HERE. `webConfigList()` and `loginConfigList()` exist for readers that go through an
 * accessor; `settingRowList()` is the same thing for the writers that are handed the row. The census below is written over
 * the WALK and not over the decode, and it reads the walked SUBJECT, so a guard that is cosmetic fails and a read that is
 * renamed rather than guarded disappears from no count.
 */
final class TheSettingsWrittenAsListsAreWalkedWithoutAskingTest extends TestCase
{
    /** Where a walk over a decoded settings value could be written. Paths are relative to the repository root. */
    private const ROOTS = ['app', 'Modules', 'resources/views', 'resources/themes'];

    /**
     * How many times each writer reads its row through the one named reader. Paths are relative to the repository root.
     *
     * Without these, a read that is MISSPELT rather than guarded leaves this case silently smaller: the census matches a walk
     * by its subject, so a walk that no longer decodes anything is not an unguarded walk, it is no walk at all.
     */
    private const READERS = [
        'app/Services/SocialLoginService.php' => 2,
        'app/Services/FeaturesSectionService.php' => 2,
        'app/Services/LanguageService.php' => 8,
        'app/Http/Controllers/Admin/Settings/LanguageController.php' => 1,
        'app/Traits/UpdateClass.php' => 2,
        'resources/views/admin-views/pages-and-media/company-reliability/index.blade.php' => 1,
        'resources/views/layouts/vendor/partials/_header.blade.php' => 4,
        'resources/views/layouts/vendor/partials/v2/_header.blade.php' => 1,
    ];

    /**
     * Every method that is handed a `business_settings` row a repository may not have found, and the parameter that holds it.
     *
     * `BusinessSettingRepository::getFirstWhere()` answers null for a row that is not there. A non-nullable `object` here is a
     * TypeError on the call, before any guard inside the method can run, so the nullability is part of the fix and not a
     * tidying of it. `getBottomSectionData()` is in the list as the sibling that was always right.
     */
    private const ROW_PARAMETERS = [
        [LanguageService::class, 'getAddData', 'language'],
        [LanguageService::class, 'getStatusData', 'language'],
        [LanguageService::class, 'getDefaultData', 'language'],
        [LanguageService::class, 'getUpdateData', 'language'],
        [LanguageService::class, 'canBeDeleted', 'language'],
        [LanguageService::class, 'getLangDelete', 'language'],
        [SocialLoginService::class, 'getUpdateData', 'socialLogin'],
        [SocialLoginService::class, 'getAppleData', 'appleLogin'],
        [FeaturesSectionService::class, 'getBottomSectionData', 'featuresBottomSection'],
        [FeaturesSectionService::class, 'getDeleteData', 'data'],
        [FeaturesSectionService::class, 'getReliabilityUpdateData', 'data'],
    ];

    /** What a configured list of languages looks like, as the admin screens write it. */
    private const CONFIGURED_LANGUAGES = [
        ['id' => 1, 'name' => 'english', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
        ['id' => 2, 'name' => 'arabic', 'code' => 'ar', 'direction' => 'rtl', 'status' => 1, 'default' => false],
    ];

    /**
     * What a configured list of cards looks like, as the admin screen writes it.
     *
     * The `image` is the two-key shape `shapeWebConfigValue()` reads, so the link it builds carries the stored name back
     * as its `key`. The link's `path` is null and its status 404 because no such file is on the test disk, which is why
     * the folder each setting is shaped against is pinned on the accessor's source below and not on a rendered path.
     */
    private const CONFIGURED_CARDS = [
        [
            'item' => 'delivery_info',
            'title' => 'Fast Delivery',
            'image' => ['image_name' => 'first-card.png', 'storage' => 'public'],
            'status' => 1,
        ],
        [
            'item' => 'safe_payment',
            'title' => 'Safe Payment',
            'image' => ['image_name' => 'second-card.png', 'storage' => 'public'],
            'status' => 1,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Cache::flush();
    }

    // ---- the census ---------------------------------------------------------------------------------------------------

    public function test_no_walk_over_a_decoded_settings_value_is_left_without_a_shape_check(): void
    {
        $bare = [];

        foreach (self::everyWalk() as $walk) {
            if (!$walk['guarded']) {
                $bare[] = $walk['file'] . ':' . $walk['line'] . '  ' . $walk['subject'];
            }
        }

        $this->assertSame(
            [],
            $bare,
            count($bare) . " walks over a settings row's decoded value have nothing asking what the decode gave, so an\n"
            . "empty, absent or malformed row raises where they stand (the list below may be clipped):\n  "
            . implode("\n  ", $bare),
        );
    }

    #[DataProvider('everyWriter')]
    public function test_each_writer_reads_its_row_through_the_one_named_reader(string $file, int $reads): void
    {
        $source = (string) file_get_contents(self::root($file));

        $this->assertSame(
            $reads,
            substr_count($source, 'settingRowList('),
            $file . ' no longer reads its row through settingRowList() the expected number of times, so a read was renamed'
            . ' rather than guarded and the census above has stopped seeing it',
        );
    }

    public static function everyWriter(): array
    {
        $cases = [];

        foreach (self::READERS as $file => $reads) {
            $cases[$file] = [$file, $reads];
        }

        return $cases;
    }

    #[DataProvider('everyRowParameter')]
    public function test_every_method_handed_a_settings_row_declares_it_nullable(
        string $class,
        string $method,
        string $parameter,
    ): void {
        $reflected = new ReflectionMethod($class, $method);
        $found = null;

        foreach ($reflected->getParameters() as $candidate) {
            if ($candidate->getName() === $parameter) {
                $found = $candidate;
            }
        }

        $this->assertNotNull($found, $class . '::' . $method . '() no longer takes a $' . $parameter);
        $this->assertTrue(
            $found->allowsNull(),
            $class . '::' . $method . '() still refuses null for $' . $parameter . ', and the repository above it answers'
            . ' null for a row that is not there, so the call is a TypeError before any guard inside can run',
        );
    }

    public static function everyRowParameter(): array
    {
        $cases = [];

        foreach (self::ROW_PARAMETERS as [$class, $method, $parameter]) {
            $cases[class_basename($class) . '::' . $method] = [$class, $method, $parameter];
        }

        return $cases;
    }

    // ---- the accessor's own two branches -------------------------------------------------------------------------------

    #[DataProvider('everyRowThatIsNoList')]
    public function test_the_accessor_answers_a_list_for_a_reliability_row_that_is_no_list(string $stored): void
    {
        $this->theRowHolds('company_reliability', $stored);

        $this->assertSame([], getWebConfig(name: 'company_reliability'));
    }

    #[DataProvider('everyRowThatIsNoList')]
    public function test_the_accessor_answers_a_list_for_a_commitments_row_that_is_no_list(string $stored): void
    {
        $this->theRowHolds('auction_commitments', $stored);

        $this->assertSame([], getWebConfig(name: 'auction_commitments'));
    }

    /** The three shapes a row of this kind reaches production in, none of which json_decode answers a list for. */
    public static function everyRowThatIsNoList(): array
    {
        return [
            'the value the installer leaves behind' => [''],
            'the word null' => ['null'],
            'a value that is not json at all' => ['delivery_info'],
        ];
    }

    #[DataProvider('everyListSetting')]
    public function test_the_accessor_still_shapes_a_configured_list(string $setting, string $folder): void
    {
        $this->theRowHolds($setting, json_encode(self::CONFIGURED_CARDS));

        $shaped = getWebConfig(name: $setting);

        $this->assertIsArray($shaped);
        $this->assertCount(2, $shaped, $setting . ' lost an item on the way through the accessor');
        $this->assertSame('delivery_info', $shaped[0]['item']);
        $this->assertArrayHasKey(
            'image_full_url',
            $shaped[0],
            $setting . ' no longer gets the image link the accessor exists to add',
        );
        $this->assertSame(
            'first-card.png',
            $shaped[0]['image_full_url']['key'] ?? null,
            $setting . ' no longer carries the stored image name into the link it builds',
        );
    }

    #[DataProvider('everyListSetting')]
    public function test_the_accessor_shapes_each_list_against_its_own_folder(string $setting, string $folder): void
    {
        $accessor = (string) file_get_contents(self::root('app/Utils/settings.php'));

        $this->assertMatchesRegularExpression(
            "/'" . $setting . "'\s*=>\s*'" . preg_quote($folder, '/') . "'/",
            $accessor,
            $setting . ' is no longer shaped against its own storage folder, so collapsing the two branches that walk'
            . ' these lists has put both of their images in one place',
        );
    }

    public static function everyListSetting(): array
    {
        return [
            'company_reliability' => ['company_reliability', 'company-reliability'],
            'auction_commitments' => ['auction_commitments', 'auction-commitments'],
        ];
    }

    // ---- the two views that walk one of them ----------------------------------------------------------------------------

    public function test_the_auction_commitment_block_renders_nothing_for_a_row_that_is_no_list(): void
    {
        $this->theRowHolds('auction_commitments', '');

        $this->assertSame(
            '',
            trim(Blade::render($this->commitmentBlock())),
            'the auction page still renders its commitment block for a row that holds no list',
        );
    }

    public function test_the_auction_commitment_block_still_renders_for_a_configured_list(): void
    {
        $this->theRowHolds('auction_commitments', json_encode([
            ['item' => 'genuine', 'title' => 'Genuine bid', 'image' => '', 'status' => 1],
        ]));

        $this->assertStringContainsString(
            'Genuine bid',
            Blade::render($this->commitmentBlock()),
            'the auction page no longer renders a commitment an operator configured',
        );
    }

    public function test_the_admin_reliability_form_renders_no_item_when_its_row_is_absent(): void
    {
        $this->assertSame(
            '',
            trim(Blade::render($this->reliabilityLoop(), ['companyReliabilityData' => null])),
            'the admin reliability form still renders an item when its row is not there',
        );
    }

    public function test_the_admin_reliability_form_still_renders_an_item_for_a_configured_row(): void
    {
        $row = (object) ['value' => json_encode(self::CONFIGURED_CARDS)];

        $this->assertStringContainsString(
            '[item]',
            Blade::render($this->reliabilityLoop(), ['companyReliabilityData' => $row]),
            'the admin reliability form no longer renders the cards an operator configured',
        );
    }

    // ---- the vendor panel's header, driven --------------------------------------------------------------------------

    public function test_the_vendor_headers_language_menu_renders_nothing_when_the_setting_has_no_row(): void
    {
        $this->assertSame(
            '',
            trim(Blade::render($this->vendorLanguageMenu(), $this->vendorHeaderWorld(null))),
            "the vendor header's unguarded language menu still walks a row that is not there",
        );
    }

    public function test_the_vendor_headers_language_menu_renders_nothing_for_a_row_that_is_not_json(): void
    {
        $this->assertSame(
            '',
            trim(Blade::render($this->vendorLanguageMenu(), $this->vendorHeaderWorld((object) ['value' => 'english']))),
            "the vendor header's unguarded language menu still walks a row that holds a word",
        );
    }

    public function test_the_vendor_headers_language_menu_still_names_the_language_in_use(): void
    {
        $world = $this->vendorHeaderWorld((object) ['value' => json_encode(self::CONFIGURED_LANGUAGES)]);

        $this->assertStringContainsString(
            'english',
            Blade::render($this->vendorLanguageMenu(), $world),
            'the vendor header no longer names the language a vendor is reading the panel in',
        );
    }

    // ---- the writers, driven -------------------------------------------------------------------------------------------

    #[DataProvider('everyLanguageWriter')]
    public function test_a_language_writer_answers_a_list_when_its_row_is_absent(string $method): void
    {
        $answer = (new LanguageService())->{$method}(
            request: Request::create('/', 'POST', ['code' => 'ar', 'name' => 'arabic', 'direction' => 'rtl']),
            language: null,
        );

        $this->assertSame([], $answer, 'LanguageService::' . $method . '() did not answer an empty list for an absent row');
    }

    #[DataProvider('everyLanguageWriter')]
    public function test_a_language_writer_answers_a_list_when_its_row_is_not_json(string $method): void
    {
        $answer = (new LanguageService())->{$method}(
            request: Request::create('/', 'POST', ['code' => 'ar', 'name' => 'arabic', 'direction' => 'rtl']),
            language: (object) ['value' => 'english'],
        );

        $this->assertSame([], $answer, 'LanguageService::' . $method . '() did not answer an empty list for a raw string');
    }

    #[DataProvider('everyLanguageWriter')]
    public function test_a_language_writer_still_rewrites_a_configured_list(string $method): void
    {
        $answer = (new LanguageService())->{$method}(
            request: Request::create('/', 'POST', ['code' => 'ar', 'name' => 'arabic', 'direction' => 'rtl']),
            language: (object) ['value' => json_encode(self::CONFIGURED_LANGUAGES)],
        );

        $this->assertCount(2, $answer, 'LanguageService::' . $method . '() lost a language it was given');
        $this->assertSame(['en', 'ar'], array_column($answer, 'code'));
    }

    /**
     * The three language writers this case drives.
     *
     * `getAddData()` and `getLangDelete()` are held by the census and the signature check alone, on purpose: the first
     * creates `resources/lang/<code>` and writes two message files into it, the second deletes that directory and everything
     * under it. Driving either would have this suite write or remove translation files, which is the one thing every test
     * here is forbidden to do -- a run killed between the write and the restore leaves them changed, as 2026-12 measured.
     */
    public static function everyLanguageWriter(): array
    {
        return [
            'getStatusData' => ['getStatusData'],
            'getDefaultData' => ['getDefaultData'],
            'getUpdateData' => ['getUpdateData'],
        ];
    }

    public function test_a_language_may_not_be_deleted_when_the_setting_has_no_row(): void
    {
        $this->assertFalse(
            (new LanguageService())->canBeDeleted(language: null, code: 'ar'),
            'the delete screen no longer refuses a language when the setting it would be removed from is not there',
        );
    }

    /**
     * The row and the service are positional, and only here: the two methods name their row parameter differently
     * (`$socialLogin` against `$appleLogin`), so one dynamic call cannot name it.
     */
    #[DataProvider('everySocialLoginWriter')]
    public function test_a_social_login_writer_answers_a_list_when_its_row_is_absent(
        string $method,
        string $service,
    ): void {
        $request = Request::create('/', 'POST', ['client_id' => 'an-id', 'client_secret' => 'a-secret']);

        $answer = (new SocialLoginService())->{$method}($request, null, $service);

        $this->assertSame([], $answer, 'SocialLoginService::' . $method . '() did not answer a list for an absent row');
    }

    #[DataProvider('everySocialLoginWriter')]
    public function test_a_social_login_writer_still_rewrites_a_configured_list(
        string $method,
        string $service,
        array $credentials,
    ): void {
        $request = Request::create('/', 'POST', ['client_id' => 'an-id', 'client_secret' => 'a-secret']);
        $stored = (object) ['value' => json_encode($credentials)];

        $answer = (new SocialLoginService())->{$method}($request, $stored, $service);

        $this->assertCount(2, $answer, 'SocialLoginService::' . $method . '() lost a credential it was given');
        $this->assertSame('an-id', $answer[0]['client_id'], 'the credential under edit was not rewritten');
        $this->assertSame('kept', $answer[1]['client_id'], 'the credential not under edit was not kept');
    }

    /**
     * The two writers with the row each is given in fact.
     *
     * The apple credential carries all eight keys because that is what `InstallationTrail` writes for `apple_login`, and
     * `getAppleData()` reads `$data['service_file']` off the entry it is editing with no default. Handing it a credential
     * of the OTHER row's four-key shape raises there -- which is a state no path in this application can reach, since the
     * only writers of `apple_login` are the installer, the upgrade and this method, so the key is recorded here and the
     * line is left alone rather than given a default it would never use.
     */
    public static function everySocialLoginWriter(): array
    {
        return [
            'getUpdateData' => ['getUpdateData', 'google', [
                ['login_medium' => 'google', 'client_id' => 'old', 'client_secret' => 'old', 'status' => 0],
                ['login_medium' => 'facebook', 'client_id' => 'kept', 'client_secret' => 'kept', 'status' => 1],
            ]],
            'getAppleData' => ['getAppleData', 'apple', [
                [
                    'login_medium' => 'apple',
                    'client_id' => 'old',
                    'client_secret' => 'old',
                    'status' => 0,
                    'team_id' => '',
                    'key_id' => '',
                    'service_file' => '',
                    'redirect_url' => '',
                ],
                ['login_medium' => 'facebook', 'client_id' => 'kept', 'client_secret' => 'kept', 'status' => 1],
            ]],
        ];
    }

    public function test_the_features_section_delete_answers_a_list_when_its_row_is_not_json(): void
    {
        $answer = (new FeaturesSectionService())->getDeleteData(
            request: Request::create('/', 'POST', ['title' => 'a title', 'subtitle' => 'a subtitle']),
            data: (object) ['value' => ''],
        );

        $this->assertSame([], $answer, 'the features-section delete did not answer a list for a row that holds no list');
    }

    public function test_the_features_section_delete_still_drops_only_the_item_it_was_given(): void
    {
        $answer = (new FeaturesSectionService())->getDeleteData(
            request: Request::create('/', 'POST', ['title' => 'gone', 'subtitle' => 'gone too']),
            data: (object) ['value' => json_encode([
                ['title' => 'gone', 'subtitle' => 'gone too', 'icon' => null],
                ['title' => 'kept', 'subtitle' => 'kept too', 'icon' => null],
            ])],
        );

        $this->assertCount(1, $answer, 'the features-section delete removed the wrong number of items');
        $this->assertSame('kept', $answer[0]['title'] ?? ($answer[0]->title ?? null));
    }

    public function test_the_reliability_update_answers_a_list_when_its_row_is_absent(): void
    {
        $answer = (new FeaturesSectionService())->getReliabilityUpdateData(
            request: Request::create('/', 'POST', ['item_1' => 'delivery_info', 'title_1' => 'a title']),
            data: null,
        );

        $this->assertSame([], $answer, 'the reliability update did not answer a list when its own row is not there');
    }

    public function test_the_reliability_update_still_rewrites_the_cards_it_was_given(): void
    {
        $answer = (new FeaturesSectionService())->getReliabilityUpdateData(
            request: Request::create('/', 'POST', [
                'item_1' => 'delivery_info',
                'title_1' => 'a new title',
                'status_1' => 1,
            ]),
            data: (object) ['value' => json_encode(self::CONFIGURED_CARDS)],
        );

        $this->assertCount(2, $answer, 'the reliability update lost a card it was given');
        $this->assertSame('a new title', $answer[0]['title'], 'the card under edit was not rewritten');
    }

    // ---- the installer that writes the row nothing can read ---------------------------------------------------------------

    public function test_the_installer_stores_the_reliability_cards_it_builds(): void
    {
        InstallController::company_riliability_import();

        $stored = DB::table('business_settings')->where('type', 'company_reliability')->value('value');

        $this->assertNotNull($stored, 'the installer wrote a company_reliability row whose value was never set');
        $this->assertCount(
            4,
            (array) json_decode((string) $stored, true),
            'the installer did not store the four default reliability cards it builds',
        );
    }

    public function test_the_installer_leaves_a_configured_list_alone(): void
    {
        $this->theRowHolds('company_reliability', json_encode(self::CONFIGURED_CARDS));

        InstallController::company_riliability_import();

        $stored = DB::table('business_settings')->where('type', 'company_reliability')->value('value');

        $this->assertCount(
            2,
            (array) json_decode((string) $stored, true),
            'the installer overwrote a reliability list an operator had already configured',
        );
    }

    // ---- what the census reads ---------------------------------------------------------------------------------------

    /**
     * Every `foreach` or `count()` whose subject is a decoded settings value, with whether a shape check stands over it.
     *
     * The subject is read rather than the line, so a guard has to NAME the walked expression: wrapping the walk in
     * `is_array(...)` keeps it in this census as a guarded walk, where a census written over the decode would have lost
     * sight of it the moment it was fixed. A variable counts when it was assigned from such a decode anywhere earlier in
     * the same function -- the shape of `shapeWebConfigValue()`, whose second branch is nineteen lines below its decode,
     * and of the vendor header, whose `@php` block decodes at the top of the file and walks the result twice far below.
     *
     * @return list<array{file: string, line: int, subject: string, guarded: bool}>
     */
    private static function everyWalk(): array
    {
        $walks = [];

        foreach (self::everySourceFile() as $file) {
            $lines = file(self::root($file));

            if ($lines === false) {
                continue;
            }

            $decoded = [];

            foreach ($lines as $index => $text) {
                foreach (self::walkSubjectsOf($text) as $subject) {
                    $isDecode = (bool) preg_match('/json_decode\s*\(/', $subject)
                        && (bool) preg_match('/->value|\[[\'"]value[\'"]\]/', $subject);
                    $isVariable = false;

                    foreach (array_keys($decoded) as $name) {
                        if (preg_match('/\$' . $name . '\b/', $subject)) {
                            $isVariable = true;
                        }
                    }

                    if (!$isDecode && !$isVariable) {
                        continue;
                    }

                    $walks[] = [
                        'file' => $file,
                        'line' => $index + 1,
                        'subject' => trim($subject),
                        'guarded' => (bool) preg_match('/\b(is_array|is_iterable|settingRowList)\s*\(/', $subject),
                    ];
                }

                if (preg_match('/\bfunction\s/', $text)) {
                    $decoded = [];
                }

                if (preg_match('/\$(\w+)\s*=\s*[^;]*json_decode\s*\([^;]*(->value|\[[\'"]value[\'"]\])/', $text, $match)) {
                    $decoded[$match[1]] = $index + 1;
                }
            }
        }

        return $walks;
    }

    /** @return list<string> the subject expression of every walk written on one line */
    private static function walkSubjectsOf(string $line): array
    {
        $subjects = [];

        if (preg_match_all('/foreach\s*\((.*?)\s+as\s+/', $line, $matches)) {
            foreach ($matches[1] as $subject) {
                $subjects[] = $subject;
            }
        }

        if (preg_match_all('/\bcount\s*\(\s*(.*?)\s*\)\s*[;,)]/', $line, $matches)) {
            foreach ($matches[1] as $subject) {
                $subjects[] = $subject;
            }
        }

        return $subjects;
    }

    /** @return list<string> every PHP and Blade file under the roots, relative to the repository root */
    private static function everySourceFile(): array
    {
        $files = [];

        foreach (self::ROOTS as $root) {
            $directory = self::root($root);

            if (!is_dir($directory)) {
                continue;
            }

            $walker = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            );

            foreach ($walker as $entry) {
                if ($entry->isFile() && $entry->getExtension() === 'php') {
                    $files[] = $root . '/' . ltrim(str_replace($directory, '', $entry->getPathname()), '/');
                }
            }
        }

        sort($files);

        return $files;
    }

    // ---- fixtures ------------------------------------------------------------------------------------------------------

    private function theRowHolds(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => $type],
            ['value' => $value, 'updated_at' => now()],
        );
        Cache::flush();
    }

    /** The auction page's commitment block, as the real file writes it. */
    private function commitmentBlock(): string
    {
        return $this->linesOf(
            'resources/themes/default/auction/web-views/product/_product-details.blade.php',
            183,
            197,
        );
    }

    /** The admin form's own loop, with a marker in place of the body it would render. */
    private function reliabilityLoop(): string
    {
        $view = (string) file_get_contents(self::root('resources/views/admin-views/pages-and-media/company-reliability/index.blade.php'));
        $this->assertSame(1, preg_match('/@foreach \(.*\$companyReliabilityData.*\)$/m', $view, $loop), 'the form no longer walks its row in one loop');

        return $loop[0] . "\n[item]{{ \$value['item'] ?? (\$value->item ?? '') }}\n@endforeach";
    }

    /** The second of the vendor header's two language blocks, the one that carries no guard at all. */
    private function vendorLanguageMenu(): string
    {
        return $this->linesOf('resources/views/layouts/vendor/partials/_header.blade.php', 165, 172);
    }

    /** @return array<string, mixed> what the header's own `@php` block puts in scope around that menu */
    private function vendorHeaderWorld(?object $row): array
    {
        return ['lang' => $row, 'local' => 'en', 'direction' => 'ltr'];
    }

    private function linesOf(string $file, int $from, int $to): string
    {
        $path = self::root($file);

        $this->assertFileExists($path, $file . ' is what this case renders, and it is no longer in the tree');

        $lines = file($path);

        $this->assertIsArray($lines, $file . ' could not be read');
        $this->assertArrayHasKey($to - 1, $lines, $file . ' has no line ' . $to . ' any more');

        return implode('', array_slice($lines, $from - 1, $to - $from + 1));
    }

    private static function root(string $path): string
    {
        return dirname(__DIR__, 3) . '/' . $path;
    }
}
