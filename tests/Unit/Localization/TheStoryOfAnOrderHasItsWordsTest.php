<?php

namespace Tests\Unit\Localization;

use PHPUnit\Framework\TestCase;

/**
 * The steps of an order are drawn from a key the code composes, so no scan of `translate('…')` finds them: the Arabic page of an order said
 * "Refund requested" among Arabic lines, and "legacy_seller_percentage" beside the commission.
 */
class TheStoryOfAnOrderHasItsWordsTest extends TestCase
{
    private const LANGUAGES = ['ae', 'bd', 'en', 'es', 'in', 'ks', 'sa'];

    public function test_every_step_of_the_timeline_and_the_rate_of_the_shop_has_its_word_in_every_language(): void
    {
        $timeline = file_get_contents(__DIR__ . '/../../../app/Services/Marketplace/SellerOrderTimelineService.php');
        preg_match_all("/'key' => '([a-z_]+)',/", $timeline, $written);
        $keys = [...array_unique($written[1]), 'fulfillment_picked', 'fulfillment_packed', 'fulfillment_shipped', 'legacy_seller_percentage'];
        $this->assertGreaterThan(7, count($keys));

        $without = [];
        foreach (self::LANGUAGES as $language) {
            $folder = __DIR__ . "/../../../resources/lang/$language";
            $words = (include "$folder/new-messages.php") + (include "$folder/messages.php");
            foreach ($keys as $key) {
                if (trim((string) ($words[$key] ?? '')) === '') {
                    $without[] = "$language: $key";
                }
            }
        }

        $this->assertSame([], $without);
    }
}
