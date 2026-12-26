<?php

namespace Tests\Unit\Localization;

use Lavkoo\Localization\AskedWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../scripts/localization/src/AskedWords.php';

/**
 * The words the code asks for and a language file does not hold, or holds in English, get no more numerous.
 *
 * A customer and a seller find a text for every word in all seven languages; what the staff still read in English in Bengali, Spanish and Hindi is counted
 * and may only go down. `php scripts/localization/count-the-words-without-a-text.php` prints the numbers, `--list` the keys, `--lower` writes a lower ceiling.
 */
final class NoMoreWordsAreLeftWithoutATextTest extends TestCase
{
    /** The owner's open question of section 2d of `OWNER_DECISION_REGISTER.md`: these two have no text until it is answered. */
    private const WAITING_FOR_THE_OWNER = ['emergency_contact_updated_successfully', 'review_status_updated_successfully.'];

    private static AskedWords $words;

    public static function setUpBeforeClass(): void
    {
        self::$words = new AskedWords(root: dirname(__DIR__, 3));
    }

    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return array_combine(AskedWords::LANGUAGES, array_map(static fn(string $language): array => [$language], AskedWords::LANGUAGES));
    }

    #[DataProvider('languages')]
    public function test_a_customer_and_a_seller_find_a_text_for_every_word(string $language): void
    {
        $left = array_diff_key(self::$words->withoutTextIn(language: $language), array_flip(self::WAITING_FOR_THE_OWNER));
        $left = array_keys(array_intersect($left, ['customer', 'seller', 'shared']));

        $this->assertSame([], $left, "Write these texts in resources/lang/$language/new-messages.php");
    }

    #[DataProvider('languages')]
    public function test_no_count_of_words_left_has_grown(string $language): void
    {
        $ceilings = json_decode(file_get_contents(dirname(__DIR__, 3) . '/scripts/localization/words-without-a-text.json'), true, flags: JSON_THROW_ON_ERROR);
        $grown = [];
        foreach (['without a text' => self::$words->withoutTextIn($language), 'in English' => self::$words->inEnglishIn($language)] as $measure => $keys) {
            foreach (AskedWords::countByReader($keys) as $reader => $count) {
                $ceiling = $ceilings[$measure][$language][$reader];
                if ($count > $ceiling) {
                    $grown[] = "$reader, $measure: $count against $ceiling (count-the-words-without-a-text.php --list $language '$reader')";
                }
            }
        }

        $this->assertSame([], $grown);
    }

    public function test_the_keys_are_read_as_translate_looks_them_up(): void
    {
        $source = <<<'BLADE'
            {{ translate('Add to cart') }} {{ translate(key: "it's_ready") }} {{ translate('don\'t') }}
            {{-- translate('nobody_reads_this') --}} {{ translate($built) }} {{ translate('order_' . $status) }}
            BLADE;

        $this->assertSame(['Add_to_cart', "it's_ready", "don't"], AskedWords::keysIn(source: $source));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function files(): array
    {
        return [
            'a page of the shop' => ['customer', 'resources/themes/default/web-views/cart.blade.php'],
            'an e-mail to a buyer' => ['customer', 'resources/views/email-templates/add-fund.blade.php'],
            'a page of the vendor panel' => ['seller', 'resources/views/vendor-views/product/list.blade.php'],
            'the seller application' => ['seller', 'app/Http/Controllers/RestAPI/v3/seller/ProductController.php'],
            'a page of the admin panel' => ['staff', 'resources/views/admin-views/order/list.blade.php'],
            'the developer portal' => ['developer', 'app/Services/DeveloperPortal/Any.php'],
            'the auction add-on' => ['not reached', 'resources/themes/default/auction/web-views/any.blade.php'],
            'a helper of all of them' => ['shared', 'app/Utils/helpers.php'],
        ];
    }

    #[DataProvider('files')]
    public function test_a_file_is_counted_for_the_person_who_reads_it(string $reader, string $path): void
    {
        $this->assertSame($reader, AskedWords::readerOf(path: $path));
    }
}
