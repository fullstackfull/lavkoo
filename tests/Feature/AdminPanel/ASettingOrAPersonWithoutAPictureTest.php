<?php

namespace Tests\Feature\AdminPanel;

use App\Services\DeliveryManService;
use App\Services\VendorRegistrationSettingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ASettingOrAPersonWithoutAPictureTest extends TestCase
{
    public function test_the_download_section_is_saved_before_it_ever_had_a_picture(): void
    {
        $saved = $this->app->make(VendorRegistrationSettingService::class)->getDownloadVendorAppUpdateData(request: new Request(['title' => 'Our app']), data: null);

        $this->assertSame('Our app', $saved['title']);
        $this->assertNull($saved['image'], 'the page that invites shops draws an empty frame for a picture without a name');
    }

    public function test_a_delivery_person_without_a_picture_of_the_identity_can_be_removed(): void
    {
        Storage::fake('public');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        $this->assertTrue($this->app->make(DeliveryManService::class)->deleteImages(deliveryMan: collect(['image' => 'nobody.webp', 'identity_image' => null])));
    }
}
