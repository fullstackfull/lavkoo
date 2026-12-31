<?php

namespace App\Services\PlatformAdmin;

use App\Exceptions\PlatformAdminGrantRefusedException;
use App\Models\Admin;
use App\Models\PlatformAdminGrant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Making, narrowing and ending the right to use the platform admin API. It is called by the console commands an operator runs on the
 * server, and by the page of the panel that only the main administrator opens and that ships switched off ({@see PhoneAccessOfThePanel}): nothing of the platform
 * admin API itself creates or widens a grant. Every change is audited with who made it.
 */
final class PlatformAdminGrantService
{
    /** The longest reference to a written approval a grant may carry onto its audit line: where it is written, never what it says. */
    public const OWNER_APPROVAL_LIMIT = 255;

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformAdminTokenService $tokens,
        private readonly PlatformAdminMfaChallenges $challenges,
        private readonly PlatformAdminAudit $audit,
    ) {
    }

    /**
     * Makes the whole grant of an admin: what it leaves out is the default (every market, every capability, no end).
     *
     * @param list<string>|null $countries the codes as the operator typed them, or null for every market (the platform owner)
     * @param list<string>|null $capabilities the names as the operator typed them, or null for every capability that exists
     * @param CarbonInterface|null $expiresAt the moment the grant ends, or null for no end
     * @param string|null $ownerApproval where the owner's approval of a level above monitoring is written, which goes on the audit line of the grant
     * @param PanelOperator|null $operator the administrator who did it in the panel, or null for a command on the server
     *
     * @throws PlatformAdminGrantRefusedException
     */
    public function grant(
        int $adminId,
        ?array $countries,
        int $level,
        ?array $capabilities = null,
        ?CarbonInterface $expiresAt = null,
        ?string $ownerApproval = null,
        ?PanelOperator $operator = null,
    ): PlatformAdminGrant {
        $admin = $this->activeAdminOf(adminId: $adminId);
        $this->requireKnownLevel(level: $level);
        $approval = $this->ownerApprovalOf(level: $level, given: $ownerApproval);
        $scope = $this->scopeOf(countries: $countries);
        $included = $this->capabilitiesOf(capabilities: $capabilities);
        $this->requireAnEndInTheFuture(expiresAt: $expiresAt);

        return DB::transaction(
            fn (): PlatformAdminGrant => $this->writeGrant(
                admin: $admin,
                scope: $scope,
                level: $level,
                capabilities: $included,
                expiresAt: $expiresAt,
                ownerApproval: $approval,
                operator: $operator,
            ),
            attempts: PlatformAdminAudit::DEADLOCK_ATTEMPTS,
        );
    }

    /**
     * Ends the grant and every session of the admin.
     *
     * @return array{tokens_revoked: int, already_revoked: bool}
     *
     * @throws PlatformAdminGrantRefusedException
     */
    public function revoke(int $adminId, ?PanelOperator $operator = null): array
    {
        return DB::transaction(function () use ($adminId, $operator): array {
            $grant = $this->lockedGrantOf(adminId: $adminId);

            if ($grant === null) {
                throw new PlatformAdminGrantRefusedException("Admin {$adminId} has no grant.");
            }

            $alreadyRevoked = $grant->revoked_at !== null;
            if (!$alreadyRevoked) {
                $grant->forceFill(['revoked_at' => now()])->save();
            }

            $result = ['tokens_revoked' => $this->tokens->revokeAllFor(adminId: $adminId), 'already_revoked' => $alreadyRevoked];
            $this->challenges->endAllFor(adminId: $adminId);
            $this->audit->record(action: 'grant.revoked', adminId: $adminId, context: PanelOperator::contextOf(operator: $operator, extra: $result));

            return $result;
        }, attempts: PlatformAdminAudit::DEADLOCK_ATTEMPTS);
    }

    /** Ends every session of the admin and leaves the grant, so the admin can sign in again. Returns how many sessions it ended. */
    public function revokeTokens(int $adminId, ?PanelOperator $operator = null): int
    {
        $revoked = $this->tokens->revokeAllFor(adminId: $adminId);
        $this->challenges->endAllFor(adminId: $adminId);
        $this->audit->record(action: 'tokens.revoked', adminId: $adminId, context: PanelOperator::contextOf(operator: $operator, extra: ['tokens_revoked' => $revoked]));

        return $revoked;
    }

    /**
     * A grant that was made for another row with this id (the admin was deleted, without a foreign key to take its grant with it, and another
     * row came to carry the id) is made over to the row that carries it now, which is what the operator asked for; the sessions of the old row end.
     *
     * A grant that was revoked, or that has ended, is given back: the sessions it had are ended first, so that one that was left over does not come back to life.
     *
     * @param list<string>|null $scope
     * @param list<string>|null $capabilities
     */
    private function writeGrant(
        Admin $admin,
        ?array $scope,
        int $level,
        ?array $capabilities,
        ?CarbonInterface $expiresAt,
        ?string $ownerApproval,
        ?PanelOperator $operator,
    ): PlatformAdminGrant {
        $adminId = (int) $admin->getKey();
        $grant = $this->lockedGrantOf(adminId: $adminId);
        $before = $grant === null ? null : $this->describedBefore(grant: $grant);
        $reactivating = $grant !== null && ($grant->revoked_at !== null || $grant->hasExpired());
        $replacedRow = $grant !== null && !$grant->isMadeFor(admin: $admin);

        $grant ??= new PlatformAdminGrant(['admin_id' => $adminId]);
        $grant->fill([
            'admin_fingerprint' => PlatformAdminGrant::fingerprintOf(admin: $admin),
            'level' => $level,
            'countries' => $scope,
            'capabilities' => $capabilities,
            'expires_at' => $expiresAt,
            'revoked_at' => null,
        ] + ($operator === null ? [] : ['granted_by' => $operator->adminId]));
        if (!$grant->exists || $reactivating || $replacedRow) {
            $grant->granted_at = now();
        }
        $grant->save();

        $context = ['before' => $before, 'after' => ['level' => $level, 'countries' => $scope, 'capabilities' => $capabilities, 'expires_at' => PlatformAdminPresenter::timestamp(moment: $expiresAt)]];
        if ($ownerApproval !== null) {
            $context['owner_approval'] = $ownerApproval;
        }
        if ($reactivating || $replacedRow) {
            $context['tokens_revoked'] = $this->tokens->revokeAllFor(adminId: $adminId);
            $this->challenges->endAllFor(adminId: $adminId);
        }
        if ($replacedRow) {
            $context['replaced_admin_row'] = true;
        }

        $this->audit->record(action: $this->actionOf(grant: $before === null ? null : $grant, reactivating: $reactivating), adminId: $adminId, context: PanelOperator::contextOf(operator: $operator, extra: $context));

        return $grant;
    }

    /**
     * What a grant was before it was changed, as the audit line says it: what it includes is the list it names, or null when it names none (every one).
     *
     * @return array{level: int, countries: ?list<string>, capabilities: ?list<string>, expires_at: ?string, revoked: bool}
     */
    private function describedBefore(PlatformAdminGrant $grant): array
    {
        return [
            'level' => $grant->level,
            'countries' => $grant->countryList(),
            'capabilities' => ($grant->getAttributes()['capabilities'] ?? null) === null ? null : $grant->capabilityList(),
            'expires_at' => PlatformAdminPresenter::timestamp(moment: $grant->expires_at),
            'revoked' => $grant->revoked_at !== null,
        ];
    }

    private function actionOf(?PlatformAdminGrant $grant, bool $reactivating): string
    {
        return match (true) {
            $grant === null => 'grant.created',
            $reactivating => 'grant.reactivated',
            default => 'grant.updated',
        };
    }

    private function lockedGrantOf(int $adminId): ?PlatformAdminGrant
    {
        return PlatformAdminGrant::query()->where('admin_id', $adminId)->lockForUpdate()->first();
    }

    private function activeAdminOf(int $adminId): Admin
    {
        $admin = Admin::query()->select(['id', 'status', 'created_at'])->find($adminId);

        if ($admin === null) {
            throw new PlatformAdminGrantRefusedException("Admin {$adminId} does not exist.");
        }

        if ((int) $admin->getRawOriginal('status') !== 1) {
            throw new PlatformAdminGrantRefusedException("Admin {$adminId} is not active: its status must be exactly 1, for the first admin too.");
        }

        return $admin;
    }

    /**
     * Refuses a level no grant may be written at, whoever calls this.
     *
     * Levels 1 (monitor) and 2 (daily operations) may be granted; 2 was added on 2026-12-20 when the owner authorised that class alone, and it is what
     * `platform_admin_level:2` asks of the acts of that class. It opens none of them by itself: each also asks for a capability no grant holds unless
     * it names it. **Level 3 is refused exactly as 2 was until that day, with an approval named as without one**: it is the critical-actions level,
     * the owner authorised level 2 ALONE, and GCC-20 says not to turn level 3 on. A level below 1 is refused too -- a grant at level 0 is a withdrawn
     * grant and opens nothing.
     */
    private function requireKnownLevel(int $level): void
    {
        if (!in_array($level, PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED, true)) {
            $available = implode(' and ', PlatformAdminGrant::LEVELS_THAT_MAY_BE_GRANTED);

            throw new PlatformAdminGrantRefusedException(
                "Only levels {$available} may be granted; level {$level} is not available."
            );
        }
    }

    /**
     * Where the owner's approval of this grant is written, or null for monitoring, which needs none.
     *
     * A level above monitoring is a class of act the owner authorises, so a grant at one is not made by typing a number: the operator says where the
     * approval is written, and the reference is kept on the audit line. It is asked for whatever the markets are, because one country is as much a
     * grant of the class as six, and each time the grant is remade, because a grant that is narrowed or given back is a decision of its own. Beside
     * monitoring it is refused rather than dropped: whoever names an approval means the level that needs one.
     *
     * @throws PlatformAdminGrantRefusedException
     */
    private function ownerApprovalOf(int $level, ?string $given): ?string
    {
        $reference = trim(mb_scrub(string: (string) $given, encoding: 'UTF-8'));

        if ($level === PlatformAdminGrant::LEVEL_MONITOR) {
            return $reference === '' ? null : throw new PlatformAdminGrantRefusedException(
                '--owner-approval names the approval of a level above 1, and this grant is at level 1: say --level=2, or leave the approval out.'
            );
        }

        if ($reference === '') {
            throw new PlatformAdminGrantRefusedException(
                "A grant at level {$level} needs the owner's approval, whatever the countries. Run it again with --owner-approval=\"where the approval is written\"."
            );
        }

        if (mb_strlen($reference) > self::OWNER_APPROVAL_LIMIT) {
            throw new PlatformAdminGrantRefusedException(
                '--owner-approval says where the approval is written, in at most ' . self::OWNER_APPROVAL_LIMIT . ' characters.'
            );
        }

        return $reference;
    }

    /**
     * @param list<string>|null $capabilities
     *
     * @return list<string>|null the capabilities the operator named, in their own order, once each; null when none are named, which is every one
     *
     * @throws PlatformAdminGrantRefusedException
     */
    private function capabilitiesOf(?array $capabilities): ?array
    {
        if ($capabilities === null) {
            return null;
        }

        $named = array_values(array_unique(array_filter(array_map(static fn (string $name): string => strtolower(trim($name)), $capabilities), static fn (string $name): bool => $name !== '')));

        if ($named === []) {
            throw new PlatformAdminGrantRefusedException('The capability list has no capability name in it. Known: ' . implode(', ', PlatformAdminGrant::CAPABILITIES) . '. Leave --capabilities out to include every one.');
        }

        $unknown = array_values(array_diff($named, PlatformAdminGrant::CAPABILITIES));

        if ($unknown !== []) {
            throw new PlatformAdminGrantRefusedException(sprintf('Unknown capabilit%s: %s. Known: %s.', count($unknown) > 1 ? 'ies' : 'y', implode(', ', $unknown), implode(', ', PlatformAdminGrant::CAPABILITIES)));
        }

        return array_values(array_intersect(PlatformAdminGrant::CAPABILITIES, $named));
    }

    /** @throws PlatformAdminGrantRefusedException */
    private function requireAnEndInTheFuture(?CarbonInterface $expiresAt): void
    {
        if ($expiresAt !== null && !$expiresAt->isFuture()) {
            throw new PlatformAdminGrantRefusedException('That day has passed, so a grant that ends on it would be over before it began.');
        }
    }

    /**
     * @param list<string>|null $countries
     *
     * @return list<string>|null the configured codes the operator named, in the order of the configuration; null for every market
     */
    private function scopeOf(?array $countries): ?array
    {
        if ($countries === null) {
            return null;
        }

        $named = array_values(array_unique(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), $countries), static fn (string $code): bool => $code !== '')));

        if ($named === []) {
            throw new PlatformAdminGrantRefusedException('The country list has no country code in it. Leave --countries out to grant every market.');
        }

        $known = $this->markets->codes();
        $unknown = array_values(array_diff($named, $known));

        if ($unknown !== []) {
            throw new PlatformAdminGrantRefusedException(sprintf('Unknown country code%s: %s. Known codes: %s.', count($unknown) > 1 ? 's' : '', implode(', ', $unknown), implode(', ', $known)));
        }

        return array_values(array_intersect($known, $named));
    }
}
