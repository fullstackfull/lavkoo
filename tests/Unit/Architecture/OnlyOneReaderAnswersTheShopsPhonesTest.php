<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Which phones of a shop ring is answered in one place, and every sender asks there (K-17, sixth criterion).
 *
 * `App\Services\Notification\SellerPhones` asks each person of the shop whether they may still read what a push is about, and knows when a phone
 * changed hands. A sender that reads `cm_firebase_token` of a seller for itself asks none of that: it rings the one phone of the shop's row,
 * whoever holds it now, and leaves out everybody else, and nothing about the push it sends looks wrong.
 *
 * The customer's row has a column of the same name, so a file that names it is listed with how often it does and whose phone that is. One more
 * mention is red here, and whoever added it says which of the two it is.
 */
class OnlyOneReaderAnswersTheShopsPhonesTest extends TestCase
{
    private const DIRECTORIES = ['app', 'Modules', 'routes', 'resources/views', 'resources/themes'];

    /** The column of the phone and of the browser (`cm_firebase_token`, `cm_firebase_token_web`), and not the route method that is named after it. */
    private const COLUMN = '/(?<!update_)cm_firebase_token/';

    /** The rows of the devices, asked for by their model or their table. */
    private const DEVICES = '/\bSellerDevice::(?!class)|\bseller_devices\b/';

    private const THE_ONE_READER = 'app/Services/Notification/SellerPhones.php';

    /** @var array<string, array{int, string}> how often a file names the column, and what for */
    private const NAMES_A_PHONE_OF = [
        self::THE_ONE_READER => [8, 'the shop: the one reader'],
        'app/Models/Seller.php' => [6, 'the shop: the model of the row'],
        'app/Services/Marketplace/SellerDevices.php' => [4, 'the shop: a phone its row still names is let go of'],
        'app/Services/Fulfillment/Readiness/Staging/StagingChannels.php' => [4, 'the shop and the customer: a staging copy forgets them'],
        'app/Http/Controllers/RestAPI/v2/seller/SellerController.php' => [4, 'the shop: its owner registers a phone'],
        'app/Http/Controllers/RestAPI/v3/seller/SellerController.php' => [4, 'the shop: a person registers a phone, and the owner\'s is written on the row'],
        'app/Http/Controllers/FirebaseController.php' => [2, 'the shop and the customer: a browser is registered'],
        'app/Services/VendorService.php' => [1, 'the shop: the owner signs out of the panel'],
        'app/Models/User.php' => [6, 'the customer'],
        'app/User.php' => [2, 'the customer: never written into an answer'],
        'app/Traits/PushNotificationTrait.php' => [3, 'the customer and the promoter; for a shop it asks the reader'],
        'app/Listeners/SendReferralRegistrationNotificationListener.php' => [1, 'the customer'],
        'app/Services/CustomerAccountDeletionService.php' => [2, 'the customer'],
        'app/Services/CustomerWalletService.php' => [1, 'the customer'],
        'app/Services/Audience/Audiences.php' => [2, 'the customer: who of a group a push reaches'],
        'app/Services/CustomerMessages/GroupMessages.php' => [1, 'the customer'],
        'app/Services/CustomerMessages/MessageRecipient.php' => [1, 'the customer'],
        'app/Services/Retention/CartReminderChannels.php' => [2, 'the customer'],
        'app/Http/Controllers/Customer/Auth/LoginController.php' => [1, 'the customer'],
        'app/Http/Controllers/RestAPI/v1/CustomerController.php' => [4, 'the customer'],
        'app/Http/Controllers/RestAPI/v1/auth/PassportAuthController.php' => [1, 'the customer'],
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => [1, 'the customer'],
    ];

    /** @var list<string> who may ask for the rows of the devices */
    private const READS_THE_DEVICES = [
        self::THE_ONE_READER,
        'app/Services/Marketplace/SellerDevices.php',
        'app/Services/Fulfillment/Readiness/Staging/StagingChannels.php',
    ];

    /** @var list<string> everything that sends a push to the people of a shop */
    private const SENDERS = [
        'app/Traits/PushNotificationTrait.php',
        'app/Listeners/RequestProductRestockListener.php',
        'app/Services/SellerIntelligence/SellerNotifier.php',
        'app/Http/Controllers/Admin/Notification/NotificationController.php',
        'app/Services/Marketplace/ProductReview/TheSellerOfAProduct.php',
        'app/Http/Controllers/Admin/Vendor/VendorController.php',
        'app/Http/Controllers/RestAPI/v1/CartController.php',
    ];

    /** @var array<string, string> the code of every file, by its path from the root, read once for the class */
    private static array $sources = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $root = dirname(__DIR__, 3) . '/';
        foreach (self::DIRECTORIES as $directory) {
            if (!is_dir($root . $directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    self::$sources[str_replace($root, '', $file->getPathname())] = self::withoutComments(path: $file->getPathname());
                }
            }
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$sources = [];

        parent::tearDownAfterClass();
    }

    public function test_nothing_new_reads_the_phone_of_a_shops_row_for_itself(): void
    {
        $expected = array_map(static fn (array $entry): int => $entry[0], self::NAMES_A_PHONE_OF);
        ksort($expected);

        $this->assertSame($expected, $this->mentionsOf(self::COLUMN), 'A push to the people of a shop asks ' . self::THE_ONE_READER . ' whose phones ring. A file that '
            . 'names the column for another reason, or for a customer, is counted above with whose phone it is.');
    }

    public function test_the_rows_of_the_devices_are_asked_for_by_the_reader_and_by_the_writer_alone(): void
    {
        $readers = array_keys($this->mentionsOf(self::DEVICES));

        $this->assertEqualsCanonicalizing(self::READS_THE_DEVICES, $readers, 'A row says who holds a phone and not whether they may be told: that is asked of SellerPhones.');
    }

    public function test_every_sender_to_a_shop_asks_the_one_reader(): void
    {
        foreach (self::SENDERS as $sender) {
            $this->assertMatchesRegularExpression('/SellerPhones/', self::$sources[$sender] ?? '', "{$sender} no longer asks whose phones ring");
        }
    }

    /** @return array<string, int> how often each file names it, by file */
    private function mentionsOf(string $pattern): array
    {
        $mentions = array_filter(array_map(static fn (string $source): int => (int) preg_match_all($pattern, $source), self::$sources));
        ksort($mentions);

        return $mentions;
    }

    /** A comment may explain the column as often as it likes. */
    private static function withoutComments(string $path): string
    {
        $source = str_ends_with($path, '.blade.php') ? (string) file_get_contents($path) : php_strip_whitespace($path);

        return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
    }
}
