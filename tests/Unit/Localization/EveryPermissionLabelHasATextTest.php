<?php

namespace Tests\Unit\Localization;

use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\DeveloperPortal\DeveloperPortalPermissionService;
use App\Services\Monitoring\MonitoringPermissionService;
use App\Services\Staff\StaffPermissionService;
use App\Services\Storefront\StorefrontPermissionService;
use App\Services\Theme\ThemePermissionService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every permission a role may hold is listed in the admin's role form by a translation key, and that key has a text (G1-11, I2-03).
 *
 * `translate()` reads only `resources/lang/<locale>/messages.php` and `<locale>/new-messages.php` of the ACTIVE locale -- there is no
 * fallback to another language -- and a key it does not find it WRITES into the locale's `new-messages.php`, with a humanised form of the
 * key itself as the text. So a permission whose label has no text does two things: the operator granting it reads a humanised key instead of
 * a sentence saying what it allows, and the role form rewrites a language file on every render.
 *
 * Measured, and the reason this file exists: `StaffPermissionService::TRANSACTIONS_EVERY_COUNTRY` shipped with its label key declared and no
 * text anywhere. `Tests\Feature\Storefront\AdminStorefrontRoleFormTest` caught it only through the language-file guard, which reports the
 * write rather than the gap, and only in a run of the whole suite. This test states the invariant itself, for every service that declares
 * these labels, so the next permission cannot ship without a text.
 */
class EveryPermissionLabelHasATextTest extends TestCase
{
    /** @return array<string, array{0: class-string}> every service that declares the permissions a role may hold, each with its label key */
    public static function servicesThatDeclarePermissions(): array
    {
        return [
            'storefronts' => [StorefrontPermissionService::class],
            'the scope of an employee' => [StaffPermissionService::class],
            'analytics' => [AnalyticsPermissionService::class],
            'the developer portal' => [DeveloperPortalPermissionService::class],
            'the theme builder' => [ThemePermissionService::class],
            'monitoring' => [MonitoringPermissionService::class],
        ];
    }

    /** @return array<string, string> the texts of one locale, from both files translate() reads */
    private function textsOf(string $locale): array
    {
        $texts = [];

        foreach (['messages.php', 'new-messages.php'] as $file) {
            $path = base_path('resources/lang/' . $locale . '/' . $file);

            if (is_file($path)) {
                $texts += array_filter(
                    (array) include $path,
                    static fn ($text): bool => is_string($text) && trim($text) !== '',
                );
            }
        }

        return $texts;
    }

    #[DataProvider('servicesThatDeclarePermissions')]
    public function test_every_permission_a_role_may_hold_has_an_english_text(string $service): void
    {
        $english = $this->textsOf('en');

        foreach ($service::all() as $permission => $label) {
            $this->assertArrayHasKey(
                $label,
                $english,
                $service . ' declares the permission ' . $permission . ', whose label ' . $label . ' has no English text, so the role form '
                . 'shows a humanised key and translate() writes the key into a language file on every render',
            );
        }
    }

    /**
     * The Saudi locale has its own files and no fallback, so a label with no `sa` text is read in humanised English by a Saudi operator.
     *
     * This is a pinned census and not a pass: the four storefront labels and the employee-scope one have a Saudi text, and the nineteen
     * below do not. Translating them is an Arabic reader's work, not a session's, so the number is frozen here -- a new permission without a
     * Saudi text fails this test, and the list can only shrink.
     */
    public function test_the_labels_with_no_saudi_text_are_the_nineteen_already_counted(): void
    {
        $saudi = $this->textsOf('sa');
        $without = [];

        foreach (self::servicesThatDeclarePermissions() as [$service]) {
            foreach ($service::all() as $label) {
                if (!array_key_exists($label, $saudi)) {
                    $without[] = $label;
                }
            }
        }

        $this->assertLessThanOrEqual(
            19,
            count($without),
            'A permission label with no Saudi text was added. Give it one in resources/lang/sa, or lower the number here with the reason: '
            . implode(', ', $without),
        );
    }
}
