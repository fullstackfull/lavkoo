<?php

namespace Tests\Feature\Localization;

use App\Models\BusinessPage;
use App\Models\InventoryLocation;
use App\Repositories\CustomerRepository;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Traits\UpdateClass;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\SplFileInfo;
use Tests\Support\BuildsStorefrontLegalPages;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;
use Tests\TestCase;

/**
 * An installation names seven pages, the customer of the counter, the first role and the places of stock in English, and every shop of an Arabic country showed those
 * names to its Arabic readers: «About Us» and «Refund Policy» at the foot of every page of the shop, «Walk-In Customer» on the receipt, «Master Admin» beside the name of
 * the owner. They are said in the language of the page, and a name somebody wrote in their place is shown as it was written.
 */
class ANameAnInstallationGaveIsSaidToItsReaderTest extends TestCase
{
    use BuildsStorefrontLegalPages;
    use TeachesSqliteTheStringFunctionsOfMysql;

    /** @return array<string, array{0: string, 1: string}> */
    public static function names(): array
    {
        return [
            'the page about the shop' => ['About Us', 'من نحن'],
            'the terms' => ['Terms And Conditions', 'الشروط والأحكام'],
            'the customer of the counter' => ['Walk-In Customer', 'عميل مباشر'],
            'the first role' => ['Master Admin', 'المدير الرئيسي'],
            'the shelf of the shop itself' => ['Own warehouse', 'المستودع الخاص'],
            'the head of the page sellers register on' => ['Vendor Registration', 'تسجيل البائعين'],
        ];
    }

    #[DataProvider('names')]
    public function test_a_name_an_installation_gave_is_said_in_the_language_of_the_page(string $given, string $inArabic): void
    {
        session()->put('local', 'sa');
        $this->assertSame($inArabic, nameForItsReaders($given));

        session()->put('local', 'en');
        $this->assertSame($given, nameForItsReaders($given), 'an English reader reads what is stored');
    }

    public function test_a_name_somebody_wrote_stays_as_it_was_written(): void
    {
        session()->put('local', 'sa');

        $this->assertSame('Delivery Notes', nameForItsReaders('Delivery Notes'));
        $this->assertSame('قصة متجرنا', nameForItsReaders('قصة متجرنا'));
        $this->assertSame('', nameForItsReaders(null));
    }

    public function test_every_page_and_every_shelf_a_fresh_installation_makes_has_its_name_in_arabic(): void
    {
        $this->buildBusinessPageTables();
        (new class {
            use UpdateClass;
        })->addOrUpdateBusinessPagesData();
        $this->buildTheShelves();
        app(InventoryLocationService::class)->ensureDefaults();
        session()->put('local', 'sa');

        $pages = BusinessPage::query()->pluck('title')->map(nameForItsReaders(...));
        $shelves = InventoryLocation::query()->pluck('name', 'code');

        $this->assertCount(7, $pages);
        $this->assertSame([], $pages->reject(self::isArabic(...))->all());
        $this->assertCount(3, $shelves);
        $this->assertSame([], $shelves->reject(self::isArabic(...))->all());
        $this->assertSame('Own warehouse', DB::table('inventory_locations')->where('code', InventoryLocationService::OWN_CODE)->value('name'), 'the row keeps what it holds');
    }

    public function test_the_shelf_of_one_market_and_a_shelf_somebody_named_are_called_what_they_are(): void
    {
        session()->put('local', 'sa');

        $this->assertSame('المستودع الخاص (KW)', (new InventoryLocation())->forceFill(['name' => 'Own warehouse (KW)'])->name);
        $this->assertSame('The cold room', (new InventoryLocation())->forceFill(['name' => 'The cold room'])->name);
    }

    public function test_a_static_page_is_called_in_the_language_of_its_visitor(): void
    {
        $this->openTheShopWithItsPages();

        $page = $this->withSession(['local' => 'sa'])->get('/business-page/terms-and-conditions')->assertOk()->getContent();

        $this->assertStringContainsString('<h1>الشروط والأحكام</h1>', $page);
        $this->assertStringContainsString('<title>الشروط والأحكام</title>', $page);
        $this->assertStringNotContainsString('Terms And Conditions', $page);
        $this->withSession(['local' => 'sa'])->get('/business-page/our-story')->assertOk()->assertSee('<h1>قصة متجرنا</h1>', false);
        $this->withSession(['local' => 'en'])->get('/business-page/terms-and-conditions')->assertOk()->assertSee('<h1>Terms And Conditions</h1>', false);
    }

    public function test_the_app_lists_the_pages_in_its_own_language_and_leaves_the_kept_list_as_it_is(): void
    {
        $this->openTheShopWithItsPages();
        $this->storeOffersEnglishAndArabic();
        $titlesFor = fn (string $language): array => array_column($this->listBusinessPagesAs(storefront: 'SA', language: $language)->json(), 'title', 'slug');

        $this->assertSame('سياسة الخصوصية', $titlesFor('ar')['privacy-policy']);
        $this->assertSame('قصة متجرنا', $titlesFor('ar')['our-story']);
        $this->assertSame('Privacy Policy', $titlesFor('en')['privacy-policy'], 'the list of one language is not the list of the next');
    }

    public function test_the_customer_of_the_counter_is_offered_by_a_name_the_reader_knows(): void
    {
        $this->teachSqliteTheStringFunctionsOfMysql();
        $this->makeTheCustomers();
        session()->put('local', 'sa');

        $offered = app(CustomerRepository::class)->getCustomerNameList(request: new Request(), dataLimit: 'all')->pluck('text', 'id')->all();

        $this->assertSame([0 => 'عميل مباشر', 5 => 'Layla Haddad (0991)'], $offered);
    }

    /** The order of the counter belongs to the account an installation called «Walk-In Customer», so whoever prints the customer of an order has to know it. */
    public function test_every_page_and_paper_that_prints_the_customer_of_an_order_knows_the_customer_of_the_counter(): void
    {
        $printsTheCustomer = '/order\??->customer\??(?:->|\[\')f_name/';
        $knowsTheCounter = '/nameForItsReaders\(|Walk-In-Customer/';
        $forgetful = $this->templates(under: 'views')
            ->map(static fn (string $text): array => preg_grep('/data-text=/', preg_grep($printsTheCustomer, explode("\n", $text)), PREG_GREP_INVERT))
            ->filter()
            ->filter(fn (array $lines, string $name): bool => preg_match($knowsTheCounter, File::get(resource_path("views/$name"))) !== 1);

        $this->assertSame([], $forgetful->all());
    }

    public function test_no_template_prints_the_stored_title_of_a_static_page(): void
    {
        $storedTitle = '/(?<!nameForItsReaders\()\$(?:businessPage|otherPage)\??(?:->title\b|\[\'title\'\])/';
        $itsForm = 'admin-views/pages-and-media/partials/_sheet.blade.php';
        $printed = [...$this->templates(under: 'views')->except($itsForm), ...$this->templates(under: 'themes')];
        // The form that changes a page compares the title it was opened with to the one that is typed.
        $lines = array_filter(array_map(static fn (string $text): array => preg_grep('/data-k-title-moves=/', preg_grep($storedTitle, explode("\n", $text)), PREG_GREP_INVERT), $printed));

        $this->assertSame([], $lines);
    }

    /** @return Collection<string, string> the text of every template by its place in the folder */
    private function templates(string $under): Collection
    {
        return collect(File::allFiles(resource_path($under)))
            ->filter(static fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.blade.php'))
            ->mapWithKeys(static fn (SplFileInfo $file): array => [$file->getRelativePathname() => $file->getContents()]);
    }

    private static function isArabic(string $name): bool
    {
        return preg_match('/\p{Arabic}/u', $name) === 1;
    }

    private function openTheShopWithItsPages(): void
    {
        $this->buildBusinessPageTables();
        $this->buildStorefrontLegalDocumentsTable();
        $this->prepareBusinessPageRendering();
        $this->insertInstalledBusinessPages();
        $this->insertBusinessPage(slug: 'our-story', title: 'قصة متجرنا', description: '<p>كيف بدأنا</p>', defaultStatus: 0);
        Cache::flush();
    }

    private function buildTheShelves(): void
    {
        Schema::dropIfExists('inventory_locations');
        Schema::create('inventory_locations', static function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('type');
            $table->string('provider')->nullable();
            $table->unsignedBigInteger('sales_channel_account_id')->nullable();
            $table->string('marketplace_id')->nullable();
            $table->string('source_of_truth');
            $table->boolean('storefront_sellable')->default(false);
            $table->json('publishable_channels')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('storefront_country', 2)->nullable();
            $table->timestamps();
        });
    }

    private function makeTheCustomers(): void
    {
        Schema::dropIfExists('users');
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('phone', 25);
            $table->string('email')->nullable();
        });
        Schema::dropIfExists('storages');
        Schema::create('storages', static function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value');
        });
        DB::table('users')->insert([
            ['id' => 4, 'f_name' => 'Walk-In', 'l_name' => 'Customer', 'phone' => '000000000000', 'email' => 'walking@customer.com'],
            ['id' => 5, 'f_name' => 'Layla', 'l_name' => 'Haddad', 'phone' => '0991', 'email' => 'layla@example.test'],
        ]);
        // MySQL and MariaDB answer a row that is inserted as 0 with the next free number.
        DB::table('users')->where('id', 4)->update(['id' => 0]);
    }
}
