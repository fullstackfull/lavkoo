<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Geography\ListReading;
use App\Enums\Geography\PlaceService;
use App\Http\Controllers\Admin\Fulfillment\CarrierPlacesController;
use App\Services\Geography\Matching\AutomaticLinks;
use App\Services\Geography\Matching\LinkChecks;
use App\Services\Geography\Matching\PlacesForCarriers;
use ReflectionClass;
use Tests\TestCase;

/** The pages of the centre build these keys from the codes of the code, where no census of the written keys can read them. */
class EveryCodeHasItsWordsTest extends TestCase
{
    public function test_every_code_a_page_shows_is_said_in_every_language(): void
    {
        $codes = [
            'place_held_' => $this->wordsOf(LinkChecks::class),
            'place_why_' => $this->wordsOf(PlacesForCarriers::class),
            'place_rule_' => [AutomaticLinks::BY_CONVERSION, AutomaticLinks::BY_NAME, AutomaticLinks::BY_OTHER_NAME],
            'place_answer_' => array_column(PlaceService::cases(), 'value'),
            'places_coverage_' => ['served', 'not_served', 'unknown'],
            'city_sync_' => array_column(ListReading::cases(), 'value'),
            'mapping_status_' => array_column(MappingStatus::cases(), 'value'),
            'places_tab_' => CarrierPlacesController::TABS,
        ];

        $missing = [];
        foreach (glob(resource_path('lang/*/new-messages.php')) as $file) {
            $words = (require $file) + (is_file($older = dirname($file) . '/messages.php') ? require $older : []);
            foreach ($codes as $prefix => $of) {
                $this->assertNotSame([], $of, $prefix);
                foreach ($of as $code) {
                    if (trim((string) ($words[$prefix . $code] ?? '')) === '') {
                        $missing[] = basename(dirname($file)) . ": {$prefix}{$code}";
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }

    /** @return list<string> */
    private function wordsOf(string $class): array
    {
        return array_values(array_filter((new ReflectionClass($class))->getConstants(\ReflectionClassConstant::IS_PUBLIC), is_string(...)));
    }
}
