<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminGrantRefusedException;
use App\Exceptions\PlatformAdminMfaRefusedException;
use App\Models\Admin;
use App\Models\PlatformAdminAuditLog;
use App\Models\PlatformAdminGrant;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontChoice;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Who may manage the shop from the phone, as the main administrator reads and changes it in the panel. It decides nothing itself: access and the second factor are
 * made and ended by the services of the `gcc:platform-admin:*` commands, with their checks, their locks and their line in the trail.
 *
 * Giving access and enrolling a second factor wait for the switch `gcc.platform_admin.access_from_the_panel`, which ships off. Withdrawing never waits.
 */
final class PhoneAccessOfThePanel
{
    private const LINES_SHOWN = 12;

    /** The lines of the trail that say who may do what. */
    private const LINES_ABOUT_ACCESS = ['grant.created', 'grant.updated', 'grant.reactivated', 'grant.revoked', 'tokens.revoked', 'mfa.enrolled', 'mfa.confirmed', 'mfa.confirm_failed', 'mfa.reset'];

    public function __construct(
        private readonly PlatformAdminGrantService $grants,
        private readonly PlatformAdminMfaEnrolment $enrolment,
        private readonly PlatformAdminSettings $settings,
        private readonly PlatformAdminSchema $schema,
        private readonly PlatformMarkets $markets,
    ) {
    }

    public function isReady(): bool
    {
        return $this->schema->ready();
    }

    public function mayGive(): bool
    {
        return $this->isReady() && $this->settings->accessFromThePanel();
    }

    /** @return array{ready: bool, app_is_on: bool, may_give: bool, second_factor_is_asked: bool} */
    public function state(): array
    {
        return [
            'ready' => $this->isReady(),
            'app_is_on' => $this->settings->enabled(),
            'may_give' => $this->mayGive(),
            'second_factor_is_asked' => $this->settings->mfaRequired(),
        ];
    }

    /**
     * The markets access can be given to. A shop that sells in one country has that country and is shown no other.
     *
     * @return array<string, string> the name of each by its code
     */
    public function markets(): array
    {
        $codes = $this->markets->storefrontsEnabled() ? $this->markets->codes() : [HomeCountry::code()];

        return array_combine($codes, array_map(StorefrontChoice::nameOf(...), $codes));
    }

    /** @return Collection<int, array{admin: Admin, grant: PlatformAdminGrant, is_active: bool, factor: string, codes_left: ?int, sessions: int}> */
    public function people(): Collection
    {
        $grants = PlatformAdminGrant::query()->orderByRaw('revoked_at is not null')->orderBy('admin_id')->get();
        $admins = Admin::query()->select(['id', 'name', 'email', 'status', 'created_at'])->findMany($grants->pluck('admin_id'))->keyBy('id');

        return $grants->filter(static fn (PlatformAdminGrant $grant): bool => $admins->has($grant->admin_id))->values()->map(function (PlatformAdminGrant $grant) use ($admins): array {
            $admin = $admins[$grant->admin_id];
            $state = $this->enrolment->statusOf(adminId: (int) $grant->admin_id);

            return [
                'admin' => $admin,
                'grant' => $grant,
                'is_active' => $grant->isActive() && $grant->isMadeFor(admin: $admin) && (int) $admin->getRawOriginal('status') === 1,
                'factor' => $state['factor'],
                'codes_left' => $state['codes_left'],
                'sessions' => $state['sessions_with'] + $state['sessions_without'],
            ];
        });
    }

    /** @return Collection<int, Admin> the employees access can be given to */
    public function employees(): Collection
    {
        return Admin::query()->select(['id', 'name', 'email'])->where('status', 1)->orderBy('name')->get();
    }

    /** @return Collection<int, PlatformAdminAuditLog> the last changes of who may do what, newest first */
    public function lastChanges(): Collection
    {
        return PlatformAdminAuditLog::query()->whereIn('action', self::LINES_ABOUT_ACCESS)->orderByDesc('id')->limit(self::LINES_SHOWN)->get();
    }

    /**
     * @param list<string> $countries
     * @param list<string> $keys
     *
     * @throws PlatformAdminGrantRefusedException
     */
    public function give(PanelOperator $operator, int $adminId, array $countries, array $keys, ?CarbonInterface $until, ?string $approval): PlatformAdminGrant
    {
        $this->requireTheSwitch();
        $doesSomething = self::needsAnApproval(keys: $keys);

        return $this->grants->grant(
            adminId: $adminId,
            countries: $this->isEveryMarket(countries: $countries) ? null : $countries,
            level: $doesSomething ? PlatformAdminGrant::LEVEL_DAILY_OPERATIONS : PlatformAdminGrant::LEVEL_MONITOR,
            capabilities: $keys,
            expiresAt: $until,
            ownerApproval: $doesSomething ? $approval : null,
            operator: $operator,
        );
    }

    /** Whether one of the keys does something rather than only read, for which it has to be said where the owner's approval is written. */
    public static function needsAnApproval(array $keys): bool
    {
        return array_intersect($keys, PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS) !== [];
    }

    /** Ends the access and every session at once. @throws PlatformAdminGrantRefusedException */
    public function withdraw(PanelOperator $operator, int $adminId): void
    {
        $this->grants->revoke(adminId: $adminId, operator: $operator);
    }

    public function signOutEverywhere(PanelOperator $operator, int $adminId): int
    {
        return $this->grants->revokeTokens(adminId: $adminId, operator: $operator);
    }

    /** @throws PlatformAdminMfaRefusedException */
    public function enrol(PanelOperator $operator, int $adminId): EnrolledFactor
    {
        $this->requireTheSwitch();

        return $this->enrolment->enrol(adminId: $adminId, replace: true, operator: $operator);
    }

    /** @throws PlatformAdminMfaRefusedException */
    public function confirm(PanelOperator $operator, int $adminId, string $code): void
    {
        $this->requireTheSwitch();
        $this->enrolment->confirm(adminId: $adminId, code: $code, operator: $operator);
    }

    /** Several countries, all of them chosen, are every market; the one country of a shop is named, so that the phone shows no other. */
    private function isEveryMarket(array $countries): bool
    {
        return $this->markets->storefrontsEnabled() && array_diff(array_keys($this->markets()), $countries) === [];
    }

    private function requireTheSwitch(): void
    {
        abort_unless($this->mayGive(), 403);
    }
}
