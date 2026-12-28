<?php

namespace Tests\Unit\DeveloperPortal;

use App\Services\DeveloperPortal\ApiManifest;
use App\Services\DeveloperPortal\PortalNavigation;
use App\Services\DeveloperPortal\Support\AuthResolver;
use App\Services\DeveloperPortal\Support\EndpointClassifier;
use App\Services\DeveloperPortal\WordsOfTheManual;
use App\Services\Telemetry\DeveloperPortalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClassConstant;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

class TheManualSpeaksToWhoReadsItTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_every_key_a_door_of_the_shop_asks_for_has_a_name_and_says_how_one_gets_it(): void
    {
        $schemes = (new ReflectionClassConstant(AuthResolver::class, 'SCHEMES'))->getValue();

        $this->assertNotSame([], $schemes);
        foreach (array_unique(array_column($schemes, 'mechanism')) as $mechanism) {
            $key = WordsOfTheManual::ofAuth(mechanism: $mechanism);
            $this->assertNotSame(Str::headline($mechanism), $key['name'], "$mechanism has no name");
            $this->assertNotEmpty($key['says'], "$mechanism does not say how one gets it");
        }
    }

    public function test_every_part_of_the_shop_the_endpoints_are_sorted_into_has_a_name(): void
    {
        $words = file_get_contents(app_path('Services/DeveloperPortal/WordsOfTheManual.php'));
        foreach (array_keys((new ReflectionClassConstant(EndpointClassifier::class, 'GROUPS'))->getValue()) as $group) {
            $this->assertMatchesRegularExpression("/'$group'(, '[a-z_]+')* => translate/", $words, "$group is called by its code");
        }
        $this->assertSame('Razor Pay', WordsOfTheManual::nameOfGroup(group: 'razor_pay'), 'the name of a gateway is not a word to be translated');
    }

    public function test_every_change_that_can_be_found_is_said_in_words(): void
    {
        preg_match_all("/'(endpoint_added|endpoint_removed|method_removed|auth_[a-z_]+|permission_added|rate_limit_lowered|deprecated|param_[a-z_]+|required_param_added|enum_[a-z_]+)'/", file_get_contents(app_path('Services/DeveloperPortal/ApiSnapshotService.php')), $kinds);

        $this->assertGreaterThan(10, count(array_unique($kinds[1])));
        foreach (array_diff(array_unique($kinds[1]), ['auth_mechanism', 'auth_required']) as $kind) {
            $this->assertNotSame(Str::headline($kind), WordsOfTheManual::ofChange(kind: $kind), "$kind has no words");
        }
    }

    public function test_every_answer_the_manual_lists_says_what_it_means_and_what_to_do(): void
    {
        foreach (array_column(app(DeveloperPortalService::class)->conventions('errors')['statuses'], 'status') as $status) {
            $this->assertCount(2, array_filter(WordsOfTheManual::ofStatus(status: $status) ?? []), "$status has no words");
        }
    }

    public function test_the_conditions_of_a_field_are_read_and_not_spelled_out(): void
    {
        $plain = static fn (string $rule): string => str_replace(["\u{2068}", "\u{2069}"], '', WordsOfTheManual::ofRule(rule: $rule));

        $this->assertStringContainsString('20 MB', $plain('at most 20480 KB'));
        $this->assertStringContainsString('product_type = digital', $plain('required when product_type,==,digital'));
        $this->assertStringContainsString('coupon_type = a / b', $plain('required when coupon_type,a,b'));
        $this->assertStringContainsString('1 – 5', $plain('between 1 and 5'));
        $this->assertSame('a rule nobody has heard of', $plain('a rule nobody has heard of'), 'a rule without words is still shown');
    }

    public function test_a_page_for_every_line_of_the_contents(): void
    {
        foreach (array_keys(PortalNavigation::sections()) as $section) {
            $this->assertFileExists(resource_path("views/admin-views/telemetry/developer/$section.blade.php"));
        }
    }

    public function test_the_endpoints_without_a_version_are_found_when_they_are_asked_for(): void
    {
        $manifest = app(ApiManifest::class);
        $found = $manifest->endpoints(['surface' => 'api', 'version' => 'unversioned']);

        $this->assertNotSame([], $found);
        $this->assertSame([null], array_values(array_unique(array_column($found, 'version'))));
    }

    public function test_a_switch_of_the_panel_is_not_an_address_others_call(): void
    {
        foreach (['admin/system-setup/language/update-status', 'vendor/products/update-status', 'api/v3/seller/seller-center/integrations/webhooks'] as $ofOurOwn) {
            $this->assertFalse(EndpointClassifier::isDialledFromOutside(uri: $ofOurOwn), $ofOurOwn);
        }

        foreach (['payment/paytabs/callback', 'api/sales-channel-webhooks/{account}', 'api/delivery-syria/orders/update-status', 'customer/auth/login/{service}/callback'] as $ofOthers) {
            $this->assertTrue(EndpointClassifier::isDialledFromOutside(uri: $ofOthers), $ofOthers);
        }
    }

    public function test_a_description_nobody_wrote_is_not_shown_as_one(): void
    {
        $line = static fn (bool $isDocumented): string => view('admin-views.telemetry.developer._endpoint-row', ['endpoint' => [
            'id' => 'a1', 'methods' => ['POST'], 'path' => '/api/v1/auth/login', 'documented' => $isDocumented, 'summary' => 'Create or submit Login',
            'auth' => ['required' => false], 'deprecated' => false, 'rate_limit' => null,
        ]])->render();

        $this->assertStringContainsString('Create or submit Login', $line(true));
        $this->assertStringNotContainsString('Create or submit Login', $line(false), 'It is guessed from the method and the address and says nothing they do not say.');
    }
}
