<?php

namespace Tests\Unit\Localization;

use App\Services\ApprovalEngine;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\GuardedAction;
use App\Services\Approvals\PanelChange;
use App\Services\Approvals\RefundApproval;
use App\Services\Approvals\SecondApproverSettings;
use App\Services\Platform\PolicyRegistry;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * Whoever is asked to approve a change reads what it is in their own language, every word of it (g:297).
 *
 * Most of those words are not written in the page: the kind of change, the names of the fields that may be read and the settings that are moved
 * are keys the services hand to it, and `translate()` answers a key it does not know with the key itself and writes it into a language file. So
 * the keys are read out of the services that hand them over, and held against the two files of each of the seven languages.
 */
class EveryWordOfAWaitingChangeHasATextTest extends TestCase
{
    /** Where the sentences of a waiting change are written: the services, and what a form and the inbox say about one. */
    private const SPOKEN_IN = [
        'app/Services/Approvals/*.php',
        'app/Http/Controllers/Admin/Marketplace/ApprovalController.php',
        'app/Http/Middleware/EnsureSecondApprover.php',
        'app/Http/Requests/Admin/CustomRoleRequest.php',
        'resources/views/components/k/second-approver.blade.php',
        'resources/views/components/k/step-up.blade.php',
        'resources/views/admin-views/marketplace/partials/_what-an-approval-is-about.blade.php',
        'resources/views/admin-views/order/partials/_why-this-order-is-cancelled.blade.php',
    ];

    /** One word out of each of the places they are read from, so that a place that is no longer read is noticed. */
    private const ONE_OF_EACH = [
        'panel_refund', 'why_you_ask_for_this_change', 'request_rejected', 'the_request_has_lapsed', 'maintenance_mode', 'payment_method',
        'an_employee_is_given_countries',
    ];

    /** @return array<string, array{0: string}> */
    public static function everyLanguage(): array
    {
        $languages = [];
        foreach (new FilesystemIterator(dirname(__DIR__, 3) . '/resources/lang') as $entry) {
            if (is_file($entry->getPathname() . '/new-messages.php')) {
                $languages[$entry->getFilename()] = [$entry->getFilename()];
            }
        }
        ksort($languages);

        return $languages;
    }

    #[DataProvider('everyLanguage')]
    public function test_every_word_has_a_text_in_this_language(string $language): void
    {
        $texts = $this->textsOf(language: $language);

        $this->assertSame([], array_values(array_filter(
            $this->everyWord(),
            static fn (string $key): bool => !is_string($texts[$key] ?? null) || trim($texts[$key]) === '',
        )), "these are shown as bare keys to somebody who reads the panel in {$language}");
    }

    public function test_the_words_are_really_read_out_of_the_services(): void
    {
        $words = $this->everyWord();

        foreach (self::ONE_OF_EACH as $one) {
            $this->assertContains($one, $words, "{$one} is not among the words, so one of the lists below is no longer read");
        }
        $this->assertNotContains('role_id', $words, 'a role is shown by its name');
        $this->assertGreaterThan(60, count($words));
    }

    /** @return list<string> */
    private function everyWord(): array
    {
        $words = [
            ...array_map(static fn (GuardedAction $action): string => $action->workflow(), GuardedAction::cases()),
            ...$this->sentencesOfTheServices(),
            ...$this->reasonsForNoAnswer(),
            ...$this->fieldsThatMayBeRead(),
            ...$this->whatTheMoneyDoorsShow(),
            ...$this->whatTheSettingsAreCalled(),
            'on', 'off', 'lapsed',
        ];
        sort($words);

        return array_values(array_unique($words));
    }

    /** @return list<string> */
    private function sentencesOfTheServices(): array
    {
        $found = [];
        foreach (self::SPOKEN_IN as $pattern) {
            foreach (glob(base_path($pattern)) ?: [] as $path) {
                preg_match_all("/\\btranslate\\((?:[^()']*\\?)?\\s*'([^']+)'(?:\\s*:\\s*'([^']+)')?\\s*\\)/", (string) file_get_contents($path), $keys);
                $found = [...$found, ...$keys[1], ...array_filter($keys[2])];
            }
        }

        return $found;
    }

    /** @return list<string> why a request takes no answer, which the two services hand to the inbox as keys */
    private function reasonsForNoAnswer(): array
    {
        $found = [];
        foreach ([ApprovalEngine::class, ApprovalAccess::class] as $service) {
            preg_match_all("/=> '([a-z]+(?:_[a-z]+)+)'[,\\]]/", (string) file_get_contents((string) (new ReflectionClass($service))->getFileName()), $keys);
            $found = [...$found, ...$keys[1]];
        }

        return $found;
    }

    /** @return list<string> */
    private function fieldsThatMayBeRead(): array
    {
        $changes = new ReflectionClass(PanelChange::class);
        $fields = [
            ...array_merge(...array_values($changes->getConstant('READABLE'))), ...array_values($changes->getConstant('SWITCHES')),
            ...array_values($changes->getConstant('WHAT_A_SWITCH_DOES')), ...array_values($changes->getConstant('STORAGE_OF_FILES')), 'role',
        ];

        return array_values(array_diff($fields, ['role_id']));
    }

    /** @return list<string> */
    private function whatTheMoneyDoorsShow(): array
    {
        $source = (string) file_get_contents((string) (new ReflectionClass(RefundApproval::class))->getFileName());
        preg_match_all("/'(\\w+)' => \\\$request\\[/", $source, $fields);

        return ['order_id', ...$fields[1]];
    }

    /** @return list<string> */
    private function whatTheSettingsAreCalled(): array
    {
        $group = PolicyRegistry::GROUPS[SecondApproverSettings::GROUP];
        $settings = new ReflectionClass(SecondApproverSettings::class);

        // A form is approved as a whole, so every line of the two groups that hold one of these settings may be read in the inbox.
        $besideThePayoutAmount = PolicyRegistry::GROUPS[PolicyRegistry::definition($settings->getConstant('PAYOUT_AMOUNT'))['group']]['policies'];

        return [
            $group['title'], $group['help'], ...array_column($group['policies'], 'label'), ...array_column($group['policies'], 'help'),
            $settings->getConstant('MAKER_CHECKER_LABEL'), ...array_column($besideThePayoutAmount, 'label'),
        ];
    }

    /** @return array<string, mixed> the texts of one language, out of both files translate() reads */
    private function textsOf(string $language): array
    {
        return (include base_path("resources/lang/{$language}/messages.php")) + (include base_path("resources/lang/{$language}/new-messages.php"));
    }
}
