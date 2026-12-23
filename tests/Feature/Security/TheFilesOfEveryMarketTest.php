<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\DigitalProductFileService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Support\BuildsDigitalFileWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The paid file of each of the six markets, one after the other, through the doors a buyer and a seller have (M2-V5). The doors of the panel are walked in
 * `StaffScope\ThePanelStreamsAPaidFileOnlyToStaffOfItsMarketTest`.
 *
 * Every market keeps its files in the one private folder of the platform, so what keeps them apart is not where a file is but who may ask for it: the order
 * line is read first, and a file is never found by its name. A customer has one account, so they fetch what they paid for from whichever market they are in.
 */
class TheFilesOfEveryMarketTest extends TestCase
{
    use BuildsDigitalFileWorld;
    use GrantsSellerMarkets;
    use RestoresLanguageFiles;

    private const MARKETS = ['SA', 'AE', 'QA', 'KW', 'BH', 'OM'];

    private const BUYER = 5;

    private const SOMEONE_ELSE = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildDigitalFileWorld();
        $this->withoutTheShellOfTheWeb();
        Schema::create('guest_users', static function (Blueprint $table): void {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });
        Schema::table('products', static fn (Blueprint $table) => $table->char('storefront_country', 2)->default('SA'));
        Schema::table('orders', static fn (Blueprint $table) => $table->char('storefront_country', 2)->nullable());
        $this->createTheMarketGrantTable();
        $this->useDigitalDisks(private: true);
        DB::table('users')->insert([['id' => self::BUYER, 'email' => 'buyer@example.test', 'phone' => '1'], ['id' => self::SOMEONE_ELSE, 'email' => 'other@example.test', 'phone' => '2']]);
        foreach (self::MARKETS as $n => $market) {
            $this->sellAFileIn(id: $n + 1, market: $market);
        }
        $this->switchMarketScopesOn();
    }

    protected function tearDown(): void
    {
        $this->removeDigitalDisks();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: int, 2: string}> each market, its order line, and a market that is not it */
    public static function markets(): iterable
    {
        foreach (self::MARKETS as $n => $market) {
            yield $market => [$market, $n + 1, self::MARKETS[($n + 1) % count(self::MARKETS)]];
        }
    }

    #[DataProvider('markets')]
    public function test_whoever_paid_for_a_file_fetches_it_and_nobody_else_does(string $market, int $line, string $another): void
    {
        foreach ([$market, $another] as $askedIn) {
            $this->signIn(self::BUYER);
            $this->assertIsTheFileOf($market, $this->fromTheApp($line, $askedIn));
            $this->assertIsTheFileOf($market, $this->get((string) $this->fromTheWebsite($line)->assertJsonPath('status', 1)->json('file_path')));

            $this->signIn(self::SOMEONE_ELSE);
            $this->assertIsNoFile($this->fromTheApp($line, $askedIn));
            $this->assertNull($this->fromTheWebsite($line)->json('file_path'));
        }

        DB::table('orders')->where('id', $line)->update(['payment_status' => 'unpaid']);
        $this->signIn(self::BUYER);
        $this->assertIsNoFile($this->fromTheApp($line, $market));
        $this->assertNull($this->fromTheWebsite($line)->json('file_path'));
    }

    /** The older version of the seller API knows no market, so an account that is limited to some is refused there altogether. */
    #[DataProvider('markets')]
    public function test_a_shop_that_was_given_one_market_streams_the_files_of_that_market_only(string $market, int $line): void
    {
        $this->grantMarket(sellerId: 7, market: $market);

        foreach (['orders', 'products'] as $kind) {
            foreach (self::MARKETS as $n => $other) {
                $answer = $this->withToken(self::SELLER_TOKEN)->getJson("/api/v3/seller/{$kind}/digital-file/" . ($n + 1));
                $other === $market ? $this->assertIsTheFileOf($market, $answer) : $this->assertIsNoFile($answer->assertNotFound());
                $this->assertIsNoFile($this->withToken(self::SELLER_TOKEN)->getJson("/api/v2/seller/{$kind}/digital-file/" . ($n + 1))->assertForbidden());
            }
        }
    }

    /** What may be stored is one rule of the installation, so no market's door is wider than another's. */
    #[DataProvider('markets')]
    public function test_a_file_a_server_would_run_is_refused_in_every_market(string $market): void
    {
        $this->grantMarket(sellerId: 7, market: $market);
        $this->assertIsTheFileOf($market, $this->withToken(self::SELLER_TOKEN)->getJson('/api/v3/seller/products/digital-file/' . (array_search($market, self::MARKETS, true) + 1)));
        $before = Storage::disk('digital_private')->allFiles();

        foreach (['shell.php' => '<?php echo 1;', 'page.html' => '<script>1</script>', 'picture.svg' => '<svg onload="1"></svg>'] as $name => $content) {
            $this->assertNull($this->upload($name, $content)->json('digital_file_ready_name'), "{$name} was stored");
        }

        $this->assertSame($before, Storage::disk('digital_private')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertStringEndsWith('.pdf', (string) $this->upload('guide.pdf', '%PDF-1.4 a guide')->assertOk()->json('digital_file_ready_name'), 'the same door takes a book');
    }

    /** Two facts of the audit page that a change of the code must not make untrue in silence. */
    public function test_the_files_of_the_six_markets_are_in_one_folder(): void
    {
        $this->assertCount(count(self::MARKETS), Storage::disk('digital_private')->files(DigitalProductFileService::FOLDER));
        $this->assertSame(['local'], array_values(array_unique(array_map(static fn (string $disk): string => config("filesystems.disks.{$disk}.driver"), ['digital_private', 'public']))));
    }

    private function sellAFileIn(int $id, string $market): void
    {
        $name = strtolower($market) . '-guide.pdf';
        $product = ['name' => 'Guide', 'product_type' => 'digital', 'digital_product_type' => 'ready_product', 'digital_file_ready' => $name];
        DB::table('products')->insert($product + ['id' => $id, 'added_by' => 'seller', 'user_id' => 7, 'storefront_country' => $market, 'thumbnail' => 't.webp']);
        DB::table('orders')->insert(['id' => $id, 'customer_id' => self::BUYER, 'is_guest' => 0, 'payment_status' => 'paid', 'seller_id' => 7, 'seller_is' => 'seller', 'storefront_country' => $market]);
        DB::table('order_details')->insert(['id' => $id, 'order_id' => $id, 'product_id' => $id, 'seller_id' => 7, 'payment_status' => 'paid', 'product_details' => json_encode($product + ['storage_path' => 'public'])]);
        $this->putOnPrivateDisk($name, "the file of {$market}");
    }

    private function upload(string $name, string $content): TestResponse
    {
        return $this->withToken(self::SELLER_TOKEN)
            ->postJson('/api/v3/seller/products/upload-digital-product', ['digital_file_ready' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function signIn(int $customer): void
    {
        Auth::forgetGuards();
        $this->actingAs(User::findOrFail($customer), 'customer');
    }

    private function fromTheApp(int $line, string $market): TestResponse
    {
        return $this->withHeader(StorefrontResolver::HEADER, $market)->getJson("/api/v1/customer/order/digital-product-download/{$line}?guest_id=1");
    }

    private function fromTheWebsite(int $line): TestResponse
    {
        return $this->getJson("/digital-product-download/{$line}");
    }

    private function assertIsTheFileOf(string $market, TestResponse $answer): void
    {
        $answer->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $answer->baseResponse);
        $this->assertSame("the file of {$market}", file_get_contents($answer->baseResponse->getFile()->getPathname()));
    }

    private function assertIsNoFile(TestResponse $answer): void
    {
        $this->assertNotInstanceOf(BinaryFileResponse::class, $answer->baseResponse);
        $this->assertStringNotContainsString('the file of', (string) $answer->getContent());
    }

    /** Every market sells, so that a refusal is never about a market that is not open. */
    private function switchStorefrontsOn(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        foreach (self::MARKETS as $market) {
            config(["gcc.storefronts.countries.{$market}.active" => true]);
        }
    }
}
