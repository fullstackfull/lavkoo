<?php

namespace Tests\Unit\Localization;

use App\Services\Security\OutboundUrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** The seller's app shows why an address may not be told of orders: every reason the guard gives has a text of its own in each language. */
final class ARefusedWebhookAddressIsToldInEveryLanguageTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function languages(): array
    {
        return ['sa' => ['sa'], 'ae' => ['ae'], 'ks' => ['ks'], 'en' => ['en'], 'bd' => ['bd'], 'es' => ['es'], 'in' => ['in']];
    }

    #[DataProvider('languages')]
    public function test_every_reason_of_a_refusal_has_a_text(string $language): void
    {
        $folder = dirname(__DIR__, 3) . '/resources/lang/';
        $texts = [...include "{$folder}{$language}/new-messages.php", ...include "{$folder}{$language}/messages.php"];
        $english = [...include "{$folder}en/new-messages.php", ...include "{$folder}en/messages.php"];

        preg_match_all("/deny\('([a-z_]+)'/", (string) file_get_contents((string) (new ReflectionClass(OutboundUrlGuard::class))->getFileName()), $reasons);
        $this->assertCount(6, array_unique($reasons[1]));

        foreach (array_unique($reasons[1]) as $reason) {
            $key = 'webhook_url_' . $reason;
            $this->assertArrayHasKey($key, $texts, $language);
            $this->assertNotSame(ucfirst(str_replace('_', ' ', $key)), $texts[$key], 'the key itself is not a text');
            if (in_array($language, ['sa', 'ae', 'ks'], true)) {
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $texts[$key], $key);
                $this->assertNotSame($english[$key], $texts[$key], $key);
            }
        }
    }
}
