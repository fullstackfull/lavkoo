<?php

namespace App\Services\Approvals;

use App\Models\Admin;
use App\Services\Platform\Policy;
use App\Services\Platform\PolicyRegistry;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;

/**
 * The settings that ask for a second person, guarded by themselves (G-14).
 *
 * A control the person it holds can switch off is not a control. So a change to one that is ON waits for a second person like any action it
 * guards, with a typed reason, and nothing else on the same form is saved until then: what was approved is the whole form, and every line of it
 * that would change is what the second person reads. It does not matter which way an amount is moved, because which way is the weaker one is a
 * question a person should answer.
 *
 * Switching one ON asks for the password of the screen and for nobody else, with one exception: it is refused where no other administrator
 * could later agree to switch it off, because a shop with one administrator would have locked itself out of its own settings. A setting that is
 * on in such a shop all the same, because the others left or because it was stored before it asked anybody, opens no request nobody could answer:
 * the administrator is told the command that switches it off on the server ({@see SecondApproverRelease}).
 */
final class SecondApproverSettings
{
    public const GROUP = 'second_approver';

    public const MAKER_CHECKER = 'settlement_maker_checker';

    /** The label the settlements page has always drawn that switch under. */
    private const MAKER_CHECKER_LABEL = 'separation_of_duties';

    /** Set on the payment terms, beside rules that have nothing to do with a second person. */
    private const PAYOUT_AMOUNT = 'payout_dual_control_amount';

    /** The routes these settings are saved by: the page of the policies, and the two forms of the settlements page. */
    private const DOOR_OF_THE_POLICIES = 'admin.settings.policies.update';

    private const DOOR_OF_THE_PAYMENT_TERMS = 'admin.marketplace.settlements.terms';

    private const DOOR_OF_THE_MAKER_CHECKER = 'admin.marketplace.settlements.toggle-maker-checker';

    public function __construct(
        private readonly Policy $policy,
        private readonly SecondApprover $approver,
        private readonly ApprovalAccess $access,
    ) {
    }

    /** Whether anything on this platform asks for a second person, so that somebody may have something to decide. */
    public function anyIsOn(): bool
    {
        return $this->oneIsOnAmong(keys: $this->policies()) || (bool) getWebConfig(name: self::MAKER_CHECKER);
    }

    /**
     * Whether one of these policies asks for a second person now, which is when the form that holds it asks why it is changed.
     *
     * @param list<string> $keys
     */
    public function oneIsOnAmong(array $keys): bool
    {
        return collect($this->policies())->intersect($keys)->contains(fn (string $key): bool => $this->policy->float($key) > 0.0);
    }

    /**
     * Why the policies of a form are not saved now, as a sentence, or null when they may be.
     *
     * @param array<string, mixed> $values the validated values of the form
     */
    public function whyThePoliciesStay(Request $request, array $values): ?string
    {
        return $this->whyTheyStay(request: $request, changes: $this->policy->changesIn(values: $values), form: $values);
    }

    /** The same question of the settlements switch, which is a setting of its own and not one of the policies. */
    public function whyTheMakerCheckerStays(Request $request, bool $enabled): ?string
    {
        $was = (bool) getWebConfig(name: self::MAKER_CHECKER);

        return $this->whyTheyStay(
            request: $request,
            changes: $was === $enabled ? [] : [self::MAKER_CHECKER => ['from' => $was, 'to' => $enabled]],
            form: [self::MAKER_CHECKER => $enabled],
        );
    }

    /** @return list<string> every setting that asks for a second person */
    public function all(): array
    {
        return [...$this->policies(), self::MAKER_CHECKER];
    }

    /** What a setting that asks for a second person stands at: an amount, or one for a switch that is on. Nought is off. */
    public function standsAt(string $setting): float
    {
        return $setting === self::MAKER_CHECKER ? (float) (bool) getWebConfig(name: self::MAKER_CHECKER) : $this->policy->float($setting);
    }

    /** @return list<Route> the forms of the panel a setting is saved by, or none for one that does not ask for a second person */
    public function doorsOf(string $setting): array
    {
        $names = match (true) {
            $setting === self::MAKER_CHECKER => [self::DOOR_OF_THE_MAKER_CHECKER],
            $setting === self::PAYOUT_AMOUNT => [self::DOOR_OF_THE_POLICIES, self::DOOR_OF_THE_PAYMENT_TERMS],
            in_array($setting, $this->policies(), true) => [self::DOOR_OF_THE_POLICIES],
            default => [],
        };

        return array_map(static fn (string $name): Route => Routes::getRoutes()->getByName($name), $names);
    }

    /** @return list<string> */
    private function policies(): array
    {
        return [...PolicyRegistry::keysIn(self::GROUP), self::PAYOUT_AMOUNT];
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes every line of the form that would change, whether it asks for anybody or not
     * @param array<string, mixed> $form
     */
    private function whyTheyStay(Request $request, array $changes, array $form): ?string
    {
        $asker = auth('admin')->user();
        $modules = ApprovalAccess::modulesOf(route: $request->route());
        $guarded = array_intersect_key($changes, array_flip($this->all()));
        $inForce = array_filter($guarded, static fn (array $change): bool => (float) $change['from'] > 0.0);

        return match (true) {
            $guarded === [] => null,
            $inForce === [] => $this->whyItCannotBeSwitchedOn(asker: $asker, modules: $modules),
            default => $this->whyItWaits(
                change: new GuardedChange(
                    action: GuardedAction::SecondApproverSetting,
                    operation: $request->method() . ' ' . $request->route()->uri(),
                    content: $form,
                    facts: ['screen' => $request->path(), 'settings' => $this->inWords(changes: $changes)],
                    permissions: $modules,
                ),
                inForce: array_keys($inForce),
                asker: $asker,
                reason: SecondApprover::reasonIn($request->input(SecondApprover::REASON_FIELD)),
            ),
        };
    }

    /**
     * A change somebody agreed to goes through though they have left since. Otherwise a request nobody could answer is not opened.
     *
     * @param list<string> $inForce the settings of the form that are on and would change
     */
    private function whyItWaits(GuardedChange $change, array $inForce, Admin $asker, string $reason): ?string
    {
        return $this->access->somebodyElseMayDecide(admin: $asker, modules: $change->permissions) || $this->approver->hasBeenAgreedTo(change: $change, asker: $asker)
            ? $this->approver->whyItWaits(change: $change, asker: $asker, reason: $reason)
            : translate('nobody_else_could_approve_this_so_it_can_only_be_switched_off_on_the_server_with') . ' ' . $this->commandsThatSwitchOff(settings: $inForce, asker: $asker);
    }

    /** @param list<string> $settings */
    private function commandsThatSwitchOff(array $settings, Admin $asker): string
    {
        return implode('; ', array_map(
            static fn (string $setting): string => 'php artisan ' . SecondApproverRelease::COMMAND . " {$setting} --asked-by={$asker->getKey()} --reason=...",
            $settings,
        ));
    }

    /** @param list<string> $modules */
    private function whyItCannotBeSwitchedOn(Admin $asker, array $modules): ?string
    {
        return match (true) {
            !SecondApprover::tablesAreReady() => translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations'),
            !$this->access->somebodyElseMayDecide(admin: $asker, modules: $modules) => translate('no_other_administrator_could_approve_so_this_setting_stays_off'),
            default => null,
        };
    }

    /**
     * @param array<string, array{from: mixed, to: mixed}> $changes
     * @return list<array{label: string, from: bool|int|float, to: bool|int|float}>
     */
    private function inWords(array $changes): array
    {
        return array_map(
            static fn (string $key, array $change): array => ['label' => PolicyRegistry::definition($key)['label'] ?? self::MAKER_CHECKER_LABEL] + $change,
            array_keys($changes),
            $changes,
        );
    }
}
