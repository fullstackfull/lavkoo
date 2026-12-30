<?php

namespace Tests\Feature\AI;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AsksAnAssistantThatIsNotThere;
use Tests\Support\BuildsSellerApiStaff;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/** The picture a seller gives is the one the provider sees, whatever stands between the visitor and the shop, and the shop keeps no copy. */
class APictureGoesToTheAssistantAsItIsTest extends TestCase
{
    use AsksAnAssistantThatIsNotThere, BuildsSellerApiStaff, BuildsSellerApiWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSellerApiWorld();
        $this->createSellerApiStaffTables();
        $this->anAssistant();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();
        parent::tearDown();
    }

    public function test_the_provider_is_handed_the_picture_itself(): void
    {
        $this->theAssistantAnswers('A red lamp');
        $picture = UploadedFile::fake()->image('lamp.png', 12, 12);

        $answer = $this->sellerApi(method: 'POST', uri: 'product/analyze-image-auto-fill', data: ['image' => $picture]);

        $answer->assertOk()->assertJsonPath('data', 'A red lamp');
        $this->assertSame('data:image/png;base64,' . base64_encode($picture->getContent()), $this->whatWasAsked()[1]['image_url']['url']);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(1, $this->counted('seller', self::SELLER));
    }

    public function test_a_provider_that_fails_leaves_no_picture_behind(): void
    {
        $this->theAssistantAnswers(500);

        $this->sellerApi(method: 'POST', uri: 'product/analyze-image-auto-fill', data: ['image' => UploadedFile::fake()->image('lamp.png')])->assertStatus(500);

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, $this->counted('seller', self::SELLER));
    }
}
