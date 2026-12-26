<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Admin\Settings\VendorRegistrationSettingController;
use App\Http\Controllers\Vendor\Auth\RegisterController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsSellerSchema;
use Tests\TestCase;

/** The words above the form a shop signs up with are written in the panel. Where nobody has written them the page opens with its own, and so does the page they are written on. */
class TheSignUpPageOfAShopNeedsNoWordsOfItsOwnTest extends TestCase
{
    use BuildsSellerSchema;

    protected function setUp(): void
    {
        parent::setUp();
        defined('VIEW_FILE_NAMES') || define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        View::addLocation(resource_path('themes/default'));
        $this->buildSellerSchema();

        foreach (['vendor_registration_reasons' => ['title', 'description', 'priority', 'status'], 'help_topics' => ['type', 'question', 'answer', 'ranking', 'status']] as $table => $columns) {
            Schema::dropIfExists($table);
            Schema::create($table, function (Blueprint $blueprint) use ($columns) {
                $blueprint->id();
                array_map(static fn (string $column) => $blueprint->string($column)->nullable(), $columns);
                $blueprint->timestamps();
            });
        }
    }

    public function test_the_page_a_shop_signs_up_on_opens_before_its_words_are_written(): void
    {
        $page = app(RegisterController::class)->index(Request::create('/vendor/auth/registration/index'));

        $this->assertSame(VIEW_FILE_NAMES['seller_registration'], $page->name());
        $this->assertNull($page->getData()['vendorRegistrationHeader']);
    }

    public function test_the_pages_they_are_written_on_open_too(): void
    {
        $settings = app(VendorRegistrationSettingController::class);

        $this->assertNull($settings->getSellWithUsView(Request::create('/admin'))->getData()['sellWithUs']);
        $this->assertNull($settings->getBusinessProcessView()->getData()['businessProcess']);
    }
}
