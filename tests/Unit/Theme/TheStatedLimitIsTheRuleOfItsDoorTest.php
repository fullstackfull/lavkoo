<?php

namespace Tests\Unit\Theme;

use App\Http\Requests\Admin as AdminDoors;
use App\Http\Requests\API;
use App\Http\Requests\ProductEditImageRequest;
use App\Http\Requests\SellWithUsUpdateSectionRequest;
use App\Http\Requests\Vendor as VendorDoors;
use App\Http\Requests\Web as WebDoors;
use App\Models\User;
use App\Services\Media\MediaSpecifications;
use App\Services\Theme\ThemeAssetService;
use Illuminate\Foundation\Http\FormRequest;
use Modules\AI\app\Http\Requests\Blog\GenerateBlogTitleFromImageRequest;
use Modules\AI\app\Http\Requests\GenerateTitleFromImageRequest;
use Modules\Blog\app\Http\Requests\BlogAddRequest;
use Modules\Blog\app\Http\Requests\BlogUpdateRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClassConstant;
use Tests\TestCase;

/**
 * What a form says about a field is what the server does with it: no format is offered that the rule refuses, and the weight is the rule's own.
 * A rule that is changed without the figure beside its field turns this red.
 */
class TheStatedLimitIsTheRuleOfItsDoorTest extends TestCase
{
    /** @return iterable<string, array{class-string<FormRequest>, string, list<string>}> the request, its field, the purposes shown beside it */
    public static function doors(): iterable
    {
        $doors = [
            [AdminDoors\BannerAddRequest::class, 'image', ['main_banner', 'section_banner', 'footer_banner', 'popup_banner', 'page_top_banner', 'free_banner']],
            [AdminDoors\BannerAddRequest::class, 'mobile_image', ['main_banner_phone', 'banner_phone']],
            [AdminDoors\BannerUpdateRequest::class, 'image', ['main_banner', 'section_banner', 'footer_banner', 'popup_banner', 'page_top_banner', 'free_banner']],
            [AdminDoors\BannerUpdateRequest::class, 'mobile_image', ['main_banner_phone', 'banner_phone']],
            [AdminDoors\CategoryAddRequest::class, 'image', ['category']],
            [AdminDoors\CategoryAddRequest::class, 'mobile_image', ['category_phone']],
            [AdminDoors\CategoryAddRequest::class, 'page_banner', ['page_top_banner']],
            [AdminDoors\CategoryUpdateRequest::class, 'image', ['category']],
            [AdminDoors\CategoryUpdateRequest::class, 'mobile_image', ['category_phone']],
            [AdminDoors\CategoryUpdateRequest::class, 'page_banner', ['page_top_banner']],
            [AdminDoors\SubCategoryAddRequest::class, 'image', ['category']],
            [AdminDoors\SubCategoryUpdateRequest::class, 'image', ['category']],
            [AdminDoors\BrandAddRequest::class, 'image', ['brand_logo']],
            [AdminDoors\BrandAddRequest::class, 'mobile_image', ['brand_logo_phone']],
            [AdminDoors\BrandAddRequest::class, 'page_banner', ['page_top_banner']],
            [AdminDoors\BrandUpdateRequest::class, 'image', ['brand_logo']],
            [AdminDoors\BrandUpdateRequest::class, 'mobile_image', ['brand_logo_phone']],
            [AdminDoors\BrandUpdateRequest::class, 'page_banner', ['page_top_banner']],
            [AdminDoors\FlashDealAddRequest::class, 'image', ['deal_banner']],
            [AdminDoors\FlashDealUpdateRequest::class, 'image', ['deal_banner']],
            [AdminDoors\InHouseShopRequest::class, 'shop_banner', ['vendor_cover']],
            [AdminDoors\VendorAddRequest::class, 'image', ['person']],
            [AdminDoors\VendorAddRequest::class, 'logo', ['vendor_avatar']],
            [AdminDoors\VendorAddRequest::class, 'banner', ['vendor_cover']],
            [AdminDoors\AdminAddRequest::class, 'image', ['person']],
            [AdminDoors\AdminAddRequest::class, 'identity_image.*', ['identity_photo']],
            [AdminDoors\AdminUpdateRequest::class, 'image', ['person']],
            [AdminDoors\AdminUpdateRequest::class, 'identity_image.*', ['identity_photo']],
            [AdminDoors\DeliveryManAddRequest::class, 'image', ['person']],
            [AdminDoors\DeliveryManUpdateRequest::class, 'image', ['person']],
            [AdminDoors\CustomerProfileUpdateRequest::class, 'image', ['person']],
            [AdminDoors\NotificationRequest::class, 'image', ['notification']],
            [AdminDoors\RobotsMetaContentAddRequest::class, 'meta_image', ['page_sharing']],
            [AdminDoors\ClearanceSaleSEOSetupRequest::class, 'meta_image', ['social_sharing']],
            [AdminDoors\BusinessPageAddRequest::class, 'banner', ['new_page_banner']],
            [AdminDoors\BusinessPageUpdateRequest::class, 'banner', ['page_banner']],
            [AdminDoors\CompanyReliabilityUpdateRequest::class, 'image_1', ['promise_icon']],
            [AdminDoors\InvoiceSettingRequest::class, 'image', ['invoice_logo']],
            [AdminDoors\WebsiteSetupRequest::class, 'company_web_logo', ['website_logo']],
            [AdminDoors\WebsiteSetupRequest::class, 'company_mobile_logo', ['phone_logo']],
            [AdminDoors\WebsiteSetupRequest::class, 'company_footer_logo', ['footer_logo']],
            [AdminDoors\WebsiteSetupRequest::class, 'company_fav_icon', ['favicon']],
            [AdminDoors\WebsiteSetupRequest::class, 'loader_gif', ['loader']],
            [AdminDoors\VendorRegistrationHeaderRequest::class, 'image', ['join_picture']],
            [AdminDoors\VendorBusinessProcessRequest::class, 'section_1_image', ['join_step']],
            [SellWithUsUpdateSectionRequest::class, 'image', ['join_picture']],
            [AdminDoors\FileManagerUploadRequest::class, 'images.*', ['any_picture']],
            [AdminDoors\SupportTicketRequest::class, 'media.*', ['ticket_reply']],
            [AdminDoors\SoftwareUpdateRequest::class, 'update_file', ['software_archive']],
            [AdminDoors\AddonRequest::class, 'file_upload', ['software_archive']],
            [AdminDoors\ChattingRequest::class, 'media.*', ['chat_media']],
            [AdminDoors\ChattingRequest::class, 'file.*', ['chat_file']],
            [VendorDoors\ChattingRequest::class, 'media.*', ['chat_media']],
            [WebDoors\ChattingRequest::class, 'media.*', ['chat_media']],
            [VendorDoors\ShopRequest::class, 'image', ['vendor_avatar']],
            [VendorDoors\ShopRequest::class, 'banner', ['vendor_cover']],
            [VendorDoors\VendorAddRequest::class, 'tin_certificate', ['tax_certificate']],
            [WebDoors\CustomerProfileUpdateRequest::class, 'image', ['person']],
            [ProductEditImageRequest::class, 'image', []],
            [API\v1\RefundStoreRequest::class, 'images.*', ['refund_photo']],
            [API\v1\UpdateProfileApiRequest::class, 'image', ['person']],
            [API\v1\CustomerSendMessageRequest::class, 'media.*', ['chat_media']],
            [API\v1\CustomerSendMessageRequest::class, 'file.*', ['chat_file']],
            [API\v3\SellerSendMessageRequest::class, 'media.*', ['chat_media']],
            [API\v3\SellerSendMessageRequest::class, 'file.*', ['chat_file']],
            [API\v3\SellerUpdateRequest::class, 'image', ['person']],
            [API\v3\DeliveryManAddRequest::class, 'identity_image.*', ['identity_photo']],
            [API\v3\SellerRegistrationRequest::class, 'image', ['person']],
            [API\v3\SellerRegistrationRequest::class, 'banner', ['vendor_cover']],
            [API\v3\ShopInfoUpdateRequest::class, 'logo', ['vendor_avatar']],
            [API\v3\ProductUploadImageRequest::class, 'image', ['product', 'product_color']],
            [API\v3\SellerRegistrationRequest::class, 'logo', ['vendor_avatar']],
            [API\v3\ShopInfoUpdateRequest::class, 'banner', ['vendor_cover']],
            [API\v3\DigitalProductUploadRequest::class, 'digital_file_ready', ['digital_product']],
            [GenerateTitleFromImageRequest::class, 'image', ['picture_to_describe']],
            [GenerateBlogTitleFromImageRequest::class, 'image', ['blog_picture_to_describe']],
            [BlogAddRequest::class, 'image', ['blog_cover']],
            [BlogUpdateRequest::class, 'image', ['blog_cover_changed']],
        ];
        foreach ($doors as [$request, $field, $purposes]) {
            yield class_basename($request) . '.' . $field . ' of ' . explode('\\', $request)[3] => [$request, $field, $purposes];
        }
    }

    /** @param class-string<FormRequest> $request */
    #[DataProvider('doors')]
    public function test_the_weight_and_the_formats_are_the_rules_own(string $request, string $field, array $purposes): void
    {
        [$formats, $largest] = $this->ruleOf(request: new $request(), field: $field);
        $this->assertNotSame([], $formats, 'The rule names no format, so this test would compare nothing.');

        foreach ($purposes as $purpose) {
            $stated = app(MediaSpecifications::class)->for($purpose);
            $this->assertSame([], array_values(array_diff($stated->formats, $formats)), "{$purpose} offers what {$field} refuses");
            $this->assertSame($largest ?? checkServerUploadMaxFileSizeInMB(maxLimit: 1024), $this->written(purpose: $purpose), "{$purpose} states another weight than {$field} takes");
        }
        $this->addToAssertionCount(1);
    }

    public function test_the_films_of_a_theme_are_taken_by_the_figure_written_for_them(): void
    {
        [$wide, $story] = array_map(app(MediaSpecifications::class)->for(...), ['theme_film', 'story_film']);

        $this->assertSame($wide->largest, $story->largest);
        $this->assertSame([], array_diff([...$wide->formats, ...$story->formats], array_column((new ReflectionClassConstant(ThemeAssetService::class, 'FILMS'))->getValue(), 0)));
    }

    /** The doors that check inside a controller say their rule in its source. */
    public function test_the_doors_without_a_request_of_their_own_say_the_same(): void
    {
        $doors = [
            'app/Http/Controllers/Admin/AppCarouselController.php' => ['mimes:jpg,jpeg,png,webp', 'max:5120', 'app_carousel'],
            'app/Http/Controllers/Vendor/Marketplace/SellerVerificationController.php' => ['mimes:pdf,jpg,jpeg,png', 'max:5120', 'vendor_document'],
            'app/Http/Controllers/RestAPI/v3/seller/SellerBrandClaimController.php' => ['mimes:pdf,jpg,jpeg,png', 'max:10240', 'brand_document'],
            'app/Http/Requests/Vendor/VendorOtherSetupRequest.php' => ['mimes:pdf,doc,docx,jpg', 'max:5120', 'tax_certificate'],
            'app/Http/Controllers/Admin/Settings/ThemeManagementController.php' => ['mimetypes:application/json', 'max:2048', 'theme_file'],
            'app/Http/Controllers/Web/UserProfileController.php' => ['mimes:jpeg,png,jpg,gif|', 'max:6000', 'ticket_photo'],
            'app/Http/Controllers/Admin/ThirdParty/PaymentMethodController.php' => ['mimes:jpg,jpeg,png,webp,gif', '', 'payment_logo'],
        ];
        foreach ($doors as $file => [$formats, $largest, $purpose]) {
            $source = (string) file_get_contents(base_path($file));
            $this->assertStringContainsString($formats, $source, $file);
            $this->assertStringContainsString($largest, $source, $file);
            $stated = app(MediaSpecifications::class)->for($purpose);
            $this->assertSame([], array_values(array_diff($stated->formats, preg_split('/[:,|\/]/', $formats))), $purpose);
            if ($largest !== '') {
                $this->assertSame((int) substr($largest, 4), $this->written(purpose: $purpose), $purpose);
            }
        }
    }

    public function test_the_pictures_of_a_theme_are_the_ones_its_library_keeps(): void
    {
        $library = app(ThemeAssetService::class);

        foreach (['theme_picture', 'hero_desktop', 'hero_mobile', 'app_slider', 'wide_banner', 'half_banner', 'square_banner', 'portrait_banner', 'app_icon'] as $purpose) {
            $stated = app(MediaSpecifications::class)->for($purpose);
            $this->assertSame([], array_values(array_diff($stated->formats, [...$library->acceptedExtensions(), 'jpeg'])), $purpose);
            $this->assertSame(intdiv($library->maxBytes(), 1024), $this->written(purpose: $purpose), $purpose);
        }
    }

    /** A server that takes less than the rule is the one that answers, so its limit is the one written. */
    public function test_no_field_states_more_than_the_server_takes(): void
    {
        foreach (app(MediaSpecifications::class)->all() as $specification) {
            $this->assertLessThanOrEqual(checkServerUploadMaxFileSizeInMB(maxLimit: 1024), $specification->largest, $specification->key);
        }
    }

    /** The kilobytes the table names: a rule's own figure as it stands there, for the server of a test takes less than some of them and would hide a difference. */
    private function written(string $purpose): int
    {
        $written = config("media-specifications.{$purpose}.largest");

        return is_int($written) ? $written : app(MediaSpecifications::class)->for($purpose)->largest;
    }

    /** @return array{0: list<string>, 1: ?int} the formats and the kilobytes of a rule */
    private function ruleOf(FormRequest $request, string $field): array
    {
        $request->setContainer($this->app)->setUserResolver(static fn (): User => (new User())->forceFill(['id' => 1]));
        $rules = $request->rules()[$field] ?? $this->fail("The request has no rule for {$field}.");
        $formats = $largest = null;
        foreach (is_array($rules) ? $rules : explode('|', $rules) as $rule) {
            if (!is_string($rule)) {
                continue;
            }
            $formats = str_starts_with($rule, 'mimes:') ? array_map('trim', explode(',', substr($rule, 6))) : $formats;
            $largest = str_starts_with($rule, 'max:') ? (int) substr($rule, 4) : $largest;
        }

        return [$formats ?? [], $largest];
    }
}
