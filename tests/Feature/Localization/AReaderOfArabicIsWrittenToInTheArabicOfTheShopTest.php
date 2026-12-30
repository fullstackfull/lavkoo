<?php

namespace Tests\Feature\Localization;

use App\Http\Controllers\Admin\Settings\AppBuilderController;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\NotificationMessage;
use App\Models\Translation;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Theme\LocalisedSettings;
use App\Traits\PushNotificationTrait;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * Whoever reads Arabic is written to in the Arabic of the shop, under whatever code the shop files it (DEF-PORT-155).
 *
 * The shop's Arabic was looked for by the name of its country, so a shop of Syria or Kuwait that files it under `ae` was believed to file it under `sa` or `ks`. A customer
 * whose app is in Arabic was kept under a code no text of the shop is written for and read of their orders in the text without a language; a seller and a rider were kept
 * under `ar`, which is a folder of no shop at all.
 */
class AReaderOfArabicIsWrittenToInTheArabicOfTheShopTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use OpensTheWholeShop;

    private const TEXT = 'Your order is waiting';

    private const ARABIC_TEXT = 'طلبك في الانتظار';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: list<string>, 2: string}> the country, the languages of the shop with the one it opens in marked, and its Arabic */
    public static function shopsAndTheirLanguages(): array
    {
        return [
            'Syria that files it as the Emirates do' => ['SY', ['en', 'ae*'], 'ae'],
            'Kuwait that files it as the Emirates do' => ['KW', ['en*', 'ae'], 'ae'],
            'Kuwait under its own code' => ['KW', ['en*', 'ae', 'ks'], 'ks'],
            'Iraq under its own code' => ['IQ', ['en*', 'iq'], 'iq'],
            'Saudi Arabia' => ['SA', ['ae', 'en*', 'sa'], 'sa'],
            'several and none of them the country\'s' => ['SY', ['sa', 'ae*', 'en'], 'ae'],
            'one that is switched off' => ['SY', ['en*', 'ae-', 'sa'], 'sa'],
            'no Arabic yet' => ['SA', ['en*'], 'sa'],
        ];
    }

    /** @param list<string> $languages */
    #[DataProvider('shopsAndTheirLanguages')]
    public function test_the_arabic_of_a_shop_is_the_one_on_its_own_list(string $country, array $languages, string $arabic): void
    {
        $this->becomeAShopOf($country);
        $this->theShopReads($languages);

        $this->assertSame($arabic, LanguageOfAFolder::ofTheShopsArabic());
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: int}> the address, the kind of reader, the table and the key they are signed in with */
    public static function theAppsPeopleRead(): array
    {
        return [
            'a customer' => ['/api/v1/customer/language-change', 'customer', 'users', 'the-token-the-app-holds', WholeShop::CUSTOMER_ID],
            'a seller' => ['/api/v3/seller/language-change', 'seller', 'sellers', WholeShop::SHOP_TOKEN, WholeShop::SHOP_ID],
            'a rider' => ['/api/v2/delivery-man/language-change', 'delivery_man', 'delivery_men', WholeShop::RIDER_TOKEN, WholeShop::RIDER_ID],
        ];
    }

    #[DataProvider('theAppsPeopleRead')]
    public function test_who_chose_arabic_in_an_app_reads_the_arabic_the_shop_has_written(string $address, string $reader, string $table, string $token, int $id): void
    {
        $this->becomeAShopOf('SY');
        $this->theShopReads(['en*', 'ae']);
        $this->theShopHasWrittenItsMessage(to: $reader);
        $reader === 'customer' && $this->signIn();
        $chooses = function (string $language) use ($address, $token, $table, $id): string {
            $this->putJson($address, ['current_language' => $language], ['Authorization' => 'Bearer ' . $token])->assertOk();

            return DB::table($table)->where('id', $id)->value('app_language');
        };

        $this->assertSame(self::ARABIC_TEXT, $this->textOfTheMessage(to: $reader, language: $chooses('ar')));
        $this->assertSame(self::TEXT, $this->textOfTheMessage(to: $reader, language: $chooses('en')));
        $this->assertSame('ae', $chooses('ae'), 'a code the shop lists is kept as it was sent');
    }

    /** The names of a section's styles were parted by the comma of Arabic in the shop alone that files its Arabic under `sa`. */
    public function test_the_styles_of_a_section_are_parted_by_the_comma_of_the_readers_language(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        View::share('errors', new ViewErrorBag());
        $commasIn = static function (string $language, string $direction): array {
            session(['local' => $language, 'direction' => $direction]);
            preg_match_all('/<\/summary>\s*<span>([^<]+)<\/span>\s*<\/details>/u', app(AppBuilderController::class)->sections(Request::create('/'))->render(), $lists);

            return array_values(array_unique(preg_split('/[^,،]+/u', implode('', $lists[1]), flags: PREG_SPLIT_NO_EMPTY)));
        };

        $this->assertSame(['،'], $commasIn('ae', 'rtl'));
        $this->assertSame([','], $commasIn('en', 'ltr'));
    }

    /** @param list<string> $languages their codes; a star marks the one the shop opens in, a dash one that is switched off */
    private function theShopReads(array $languages): void
    {
        $list = array_map(static fn (string $language, int $place): array => [
            'id' => $place + 1, 'name' => rtrim($language, '*-') === 'en' ? 'English' : 'Arabic', 'code' => rtrim($language, '*-'),
            'direction' => str_starts_with($language, 'en') ? 'ltr' : 'rtl', 'status' => str_ends_with($language, '-') ? 0 : 1, 'default' => str_ends_with($language, '*'),
        ], $languages, array_keys($languages));

        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode($list)]);
        Cache::flush();
        clearWebConfigCacheKeys();
        LocalisedSettings::forget();
    }

    private function theShopHasWrittenItsMessage(string $to): void
    {
        NotificationMessage::query()->where('user_type', $to)->delete();
        $message = NotificationMessage::query()->create(['user_type' => $to, 'key' => 'order_pending_message', 'message' => self::TEXT, 'status' => 1]);
        Translation::query()->insert(['translationable_type' => NotificationMessage::class, 'translationable_id' => $message->id, 'locale' => 'ae', 'key' => 'message', 'value' => self::ARABIC_TEXT]);
    }

    private function textOfTheMessage(string $to, string $language): string
    {
        return (new class {
            use PushNotificationTrait;

            public function text(string $to, string $language): string
            {
                return $this->pushNotificationMessage('pending', $to, $language);
            }
        })->text($to, $language);
    }
}
