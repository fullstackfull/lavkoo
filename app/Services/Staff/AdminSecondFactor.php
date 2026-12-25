<?php

namespace App\Services\Staff;

use App\Enums\PlatformAdmin\MfaMethod;
use App\Http\Middleware\AdminMiddleware;
use App\Models\Admin;
use App\Models\PlatformAdminMfaFactor;
use App\Services\AdminService;
use App\Services\AuditLogger;
use App\Services\PlatformAdmin\MfaAttempt;
use App\Services\PlatformAdmin\MfaVerdict;
use App\Services\PlatformAdmin\PlatformAdminAudit;
use App\Services\PlatformAdmin\PlatformAdminMfaFactors;
use App\Services\PlatformAdmin\PlatformAdminMfaLockout;
use App\Services\PlatformAdmin\PlatformAdminMfaVerifier;
use App\Services\PlatformAdmin\PlatformAdminSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The second factor of whoever holds the panel's highest role: the first administrator, and any account with the master role, sign in with a code beside
 * their password. Every other employee signs in as before.
 *
 * It is the factor the platform app asks of the same person ({@see PlatformAdminMfaFactor}): one for each, made, replaced and removed on the server only
 * (`gcc:platform-admin:mfa:*`), with one list of recovery codes and one lockout. So a code used at one door is used up at the other, and a wrong guess
 * at either counts against the same limit.
 *
 * The code travels with the password, for the reason {@see AdminStepUp} gives: a second address would be a second place to get the authorization of
 * it wrong, and this way no session is ever half signed in. It is looked at only once the password was right, and whatever is wrong the person is told
 * the same.
 *
 * It fails closed. An account of that role with no confirmed factor, or whose secret cannot be read, does not sign in, and a session this service did not
 * let in is ended at its next request. The way back is on the server: the commands above, or the switch.
 */
class AdminSecondFactor
{
    /** Where the session says which factor let it in. */
    public const SESSION_KEY = 'gcc_admin_second_factor';

    /** The field of the sign-in form: the six digits of the app, or a recovery code. */
    public const CODE_FIELD = 'second_factor_code';

    private const NOT_MIGRATED = 'not_migrated';

    private const LOCKED_OUT = 'locked_out';

    public function __construct(
        private readonly AdminService $admins,
        private readonly PlatformAdminSchema $schema,
        private readonly PlatformAdminMfaFactors $factors,
        private readonly PlatformAdminMfaVerifier $verifier,
        private readonly PlatformAdminMfaLockout $lockout,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isRequired(): bool
    {
        return (bool) config('gcc.staff.second_factor.enabled', false);
    }

    public function isRequiredOf(?Admin $admin): bool
    {
        return $this->isRequired() && $this->admins->isMasterAdmin(admin: $admin);
    }

    /** Whether an administrator whose password was right may sign in. A code that is right is used up, and the session keeps which factor it was of. */
    public function letsIn(Admin $admin, Request $request): bool
    {
        if (!$this->isRequiredOf(admin: $admin)) {
            return true;
        }

        if (!$this->schema->ready()) {
            return $this->refuse(admin: $admin, reason: self::NOT_MIGRATED);
        }

        if ($this->lockout->isLocked(adminId: (int) $admin->getKey())) {
            return $this->refuse(admin: $admin, reason: self::LOCKED_OUT);
        }

        [$verdict, $factorId] = DB::transaction(fn (): array => $this->useTheCode(admin: $admin, request: $request), attempts: PlatformAdminAudit::DEADLOCK_ATTEMPTS);

        if (!$verdict->isAccepted()) {
            $lockedNow = $verdict->wasAGuess() && $this->lockout->recordFailure(adminId: (int) $admin->getKey());

            return $this->refuse(admin: $admin, reason: (string) $verdict->reason, lockedNow: $lockedNow);
        }

        if ($verdict->method === MfaMethod::RecoveryCode) {
            $this->write(action: 'access.second_factor_recovery_code_used', admin: $admin, context: ['recovery_codes_left' => $verdict->recoveryCodesLeft]);
        }

        $request->session()->put(self::SESSION_KEY, ['admin' => (int) $admin->getKey(), 'factor' => $factorId]);

        return true;
    }

    /**
     * Whether the session of a signed-in administrator is one this service let in, asked at every request of the panel ({@see AdminMiddleware}).
     *
     * One opened before the switch was on is not, nor one the "remember me" cookie brought back, nor one whose factor was replaced or removed since.
     */
    public function isHeldBy(Admin $admin, Request $request): bool
    {
        if (!$this->isRequiredOf(admin: $admin)) {
            return true;
        }

        $held = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (!is_array($held) || ($held['admin'] ?? null) !== (int) $admin->getKey()) {
            return false;
        }

        $factor = $this->factors->forAdmin(adminId: (int) $admin->getKey());

        return $factor !== null && ($held['factor'] ?? null) === (int) $factor->getKey() && $factor->isActiveFor(admin: $admin);
    }

    /** @return list<int> the accounts in use of that role with no confirmed factor of their own, which is whoever the switch would shut out */
    public function accountsWithoutOne(): array
    {
        return Admin::query()->select(['id', 'created_at'])->where('status', 1)
            ->where(static fn (Builder $query): Builder => $query->where('id', AdminService::MASTER_ADMIN_ID)->orWhere('admin_role_id', AdminService::MASTER_ROLE_ID))
            ->orderBy('id')->get()
            ->reject(fn (Admin $admin): bool => $this->factors->forAdmin(adminId: (int) $admin->getKey())?->isActiveFor(admin: $admin) === true)
            ->map(static fn (Admin $admin): int => (int) $admin->getKey())
            ->values()->all();
    }

    /**
     * Holds the row of the factor while the code is checked and used up, so that two sign-ins with one code cannot both succeed.
     *
     * @return array{0: MfaVerdict, 1: ?int} the verdict, and the factor it is about
     */
    private function useTheCode(Admin $admin, Request $request): array
    {
        $factor = $this->factors->forAdmin(adminId: (int) $admin->getKey(), lock: true);
        $usable = $factor?->isActiveFor(admin: $admin) ? $factor : null;

        return [$this->verifier->useCodeOf(attempt: MfaAttempt::fromOneField(request: $request, field: self::CODE_FIELD), factor: $usable), $usable?->getKey()];
    }

    /** Somebody knew the password of a top manager and did not get in: that is a line of the trail whoever it was, and never says what was typed. */
    private function refuse(Admin $admin, string $reason, bool $lockedNow = false): bool
    {
        $this->write(action: 'access.second_factor_refused', admin: $admin, context: ['reason' => $reason] + ($lockedNow ? ['locked_out_now' => true] : []));

        return false;
    }

    /** @param array<string, mixed> $context */
    private function write(string $action, Admin $admin, array $context): void
    {
        $this->audit->record(action: $action, subject: ['type' => 'admin', 'id' => (int) $admin->getKey()], context: $context);
    }
}
