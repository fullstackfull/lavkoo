<?php

namespace App\Services\Marketplace;

use App\Models\Seller;
use App\Models\SellerApiKey;
use App\Models\SellerRole;
use App\Models\SellerStaff;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Who works in a shop, and what each of them may do.
 *
 * The rules here were previously written once in the vendor panel's controller and would have had
 * to be written a second time for the app. Two copies of "a staff member may only be given a role
 * belonging to the same shop" is one copy too many: the day they disagree, one surface hands out an
 * authority the other refuses, and nobody notices until it is a support ticket.
 *
 * Everything is scoped to a shop id supplied by the caller — never read from a session or a token
 * in here — so the same code serves a signed-in vendor, an API principal, and a test.
 */
class SellerTeamService
{
    public function __construct(
        private readonly SellerPermissionService $permissions,
        private readonly AuditLogger $audit,
        private readonly SellerDevices $devices,
    ) {
    }

    /**
     * @throws ValidationException
     */
    public function createRole(int|string $sellerId, array $input, ?SellerPrincipal $by = null): SellerRole
    {
        $role = SellerRole::create([
            'seller_id' => $sellerId,
            'name' => $input['name'],
            // Sanitised against the catalogue, so a request naming a permission that does not exist
            // stores nothing rather than a string that later reads as an authority — and narrowed
            // to what the writer holds, so writing a role is never a way to grant yourself more
            // than you were given.
            'permissions' => $this->grantable($input['permissions'] ?? [], $by),
            'status' => SellerRole::STATUS_ACTIVE,
        ]);

        $this->audit->record(
            action: 'seller.role_created',
            subject: ['type' => 'seller_role', 'id' => $role->id],
            after: ['name' => $role->name, 'permissions' => $role->permissions],
            context: ['seller_id' => $sellerId],
        );

        return $role;
    }

    public function updateRole(SellerRole $role, array $input, ?SellerPrincipal $by = null): SellerRole
    {
        $before = ['name' => $role->name, 'permissions' => $role->permissions, 'status' => $role->status];

        $role->update([
            'name' => $input['name'],
            'permissions' => $this->permissionsAfterRewrite($input['permissions'] ?? [], $role->permissions ?? [], $by),
            'status' => $input['status'] ?? SellerRole::STATUS_ACTIVE,
        ]);

        $this->audit->record(
            action: 'seller.role_updated',
            subject: ['type' => 'seller_role', 'id' => $role->id],
            before: $before,
            after: ['name' => $role->name, 'permissions' => $role->permissions, 'status' => $role->status],
            context: ['seller_id' => $role->seller_id],
        );

        return $role;
    }

    public function deleteRole(SellerRole $role): void
    {
        // Detached first, so nobody is left holding a role that no longer exists. A staff member
        // with no role can still sign in and can do nothing, which is a safe state; one pointing at
        // a deleted row is not a state anybody reasoned about.
        SellerStaff::where(['seller_id' => $role->seller_id, 'seller_role_id' => $role->id])
            ->update(['seller_role_id' => null]);

        $this->audit->record(
            action: 'seller.role_deleted',
            subject: ['type' => 'seller_role', 'id' => $role->id],
            before: ['name' => $role->name, 'permissions' => $role->permissions],
            context: ['seller_id' => $role->seller_id],
        );

        $role->delete();
    }

    /**
     * @throws ValidationException
     */
    public function createStaff(int|string $sellerId, array $input, ?SellerPrincipal $by = null): SellerStaff
    {
        if (SellerStaff::where(['seller_id' => $sellerId, 'email' => $input['email']])->exists()) {
            throw ValidationException::withMessages([
                'email' => translate('a_staff_member_with_this_email_already_exists'),
            ]);
        }

        $this->assertRoleBelongsToShop($input['seller_role_id'] ?? null, $sellerId);
        $this->assertRoleIsWithinWhatTheWriterHolds($input['seller_role_id'] ?? null, $by);

        $staff = SellerStaff::create([
            'seller_id' => $sellerId,
            'seller_role_id' => $input['seller_role_id'] ?? null,
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
            'status' => SellerStaff::STATUS_ACTIVE,
        ]);

        $this->audit->record(
            action: 'seller.staff_added',
            subject: ['type' => 'seller_staff', 'id' => $staff->id],
            after: ['name' => $staff->name, 'email' => $staff->email, 'seller_role_id' => $staff->seller_role_id],
            context: ['seller_id' => $sellerId],
        );

        return $staff;
    }

    /**
     * @throws ValidationException
     */
    public function updateStaff(SellerStaff $staff, array $input, ?SellerPrincipal $by = null): SellerStaff
    {
        $this->assertRoleBelongsToShop($input['seller_role_id'] ?? null, $staff->seller_id);
        if ($this->handsOutTheMembersAuthority(staff: $staff, input: $input)) {
            $this->assertRoleIsWithinWhatTheWriterHolds($input['seller_role_id'] ?? null, $by);
        }

        $before = ['name' => $staff->name, 'seller_role_id' => $staff->seller_role_id, 'status' => $staff->status];

        $attributes = [
            'name' => $input['name'],
            'seller_role_id' => $input['seller_role_id'] ?? null,
            'status' => $input['status'] ?? $staff->status,
        ];

        if (!empty($input['password'])) {
            $attributes['password'] = Hash::make($input['password']);
        }

        $staff->update($attributes);

        // Switching somebody off has to end the session they are already in, not merely stop the
        // next one starting. Their token is what the API reads, so it goes with the status — and
        // so do the keys they issued, which otherwise keep acting for the shop after the person
        // who created them has gone.
        if ($attributes['status'] !== SellerStaff::STATUS_ACTIVE) {
            $staff->forceFill(['auth_token' => null])->save();
            $this->revokeKeysIssuedBy($staff);
        }

        // A new password is how somebody responds to a stolen token, so it has to end the sessions
        // that token is in. Saying "updated" while every stolen bearer kept working would be worse
        // than not offering the field.
        if (!empty($input['password'])) {
            $staff->forceFill(['auth_token' => null])->save();
        }

        // Whoever may no longer sign in, or has to sign in again, is alerted on no phone until they do.
        if ($attributes['status'] !== SellerStaff::STATUS_ACTIVE || !empty($input['password'])) {
            $this->devices->letGoOfThePerson(sellerId: $staff->seller_id, staffId: $staff->id);
        }

        $this->audit->record(
            action: 'seller.staff_updated',
            subject: ['type' => 'seller_staff', 'id' => $staff->id],
            before: $before,
            after: ['name' => $staff->name, 'seller_role_id' => $staff->seller_role_id, 'status' => $staff->status],
            context: ['seller_id' => $staff->seller_id],
        );

        return $staff;
    }

    public function deleteStaff(SellerStaff $staff): void
    {
        $this->revokeKeysIssuedBy($staff);
        $this->devices->letGoOfThePerson(sellerId: $staff->seller_id, staffId: $staff->id);

        $this->audit->record(
            action: 'seller.staff_removed',
            subject: ['type' => 'seller_staff', 'id' => $staff->id],
            before: ['name' => $staff->name, 'email' => $staff->email],
            context: ['seller_id' => $staff->seller_id],
        );

        $staff->delete();
    }

    /**
     * End a staff member's API session without changing anything else about them.
     *
     * Separate from deactivating: an owner who thinks a phone has been lost wants the token gone
     * now and the employee still employed tomorrow.
     */
    public function signOutStaff(SellerStaff $staff): void
    {
        $staff->forceFill(['auth_token' => null])->save();
        $this->devices->letGoOfThePhones(sellerId: $staff->seller_id, staffId: $staff->id);

        $this->audit->record(
            action: 'seller.staff_signed_out',
            subject: ['type' => 'seller_staff', 'id' => $staff->id],
            context: ['seller_id' => $staff->seller_id],
        );
    }

    /**
     * End the session the caller is in, whoever the caller is (K-12).
     *
     * A session on this API *is* the bearer token, so ending one means the token stops resolving —
     * nothing else about the account changes, because signing out is not deactivating. An owner and
     * a staff member keep that token in different tables, which is the only difference between the
     * two halves, and an issued key is neither: a key is revoked in the key console by the person
     * who owns the shop, never by whatever is holding it.
     */
    public function signOut(SellerPrincipal $principal): void
    {
        if ($principal->apiKey !== null) {
            throw new InvalidArgumentException('An issued key has no session to end: revoke the key instead.');
        }

        $principal->staff !== null
            ? $this->signOutStaff(staff: $principal->staff)
            : $this->signOutOwner(seller: $principal->seller);
    }

    /**
     * End an owner's API session without changing anything else about them.
     *
     * Written through the model rather than as a query so that the `saved` hook on {@see Seller}
     * forgets the cached seller rows: a cached row still carrying the old token would hand a
     * signed-out credential back to the next reader that trusts the cache.
     */
    public function signOutOwner(Seller $seller): void
    {
        $seller->forceFill(['auth_token' => null])->save();
        $this->devices->letGoOfThePhones(sellerId: $seller->id, staffId: null);

        $this->audit->record(
            action: 'seller.signed_out',
            subject: ['type' => 'seller', 'id' => $seller->id],
            context: ['seller_id' => $seller->id],
        );
    }

    /**
     * Revoke the keys a departing employee issued.
     *
     * A key is a credential the shop owns, but it was created by a person, and the usual reason a
     * person is deactivated is that they should no longer be able to act. Leaving their keys live
     * — still carrying whatever scopes they were given — makes offboarding a half-measure, and the
     * owner cannot even see which keys were theirs.
     */
    private function revokeKeysIssuedBy(SellerStaff $staff): void
    {
        if (!Schema::hasTable('seller_api_keys')) {
            return;
        }

        $revoked = SellerApiKey::where('seller_id', $staff->seller_id)
            ->where('created_by_staff_id', $staff->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        if ($revoked > 0) {
            $this->audit->record(
                action: 'seller.api_keys_revoked_with_staff',
                subject: ['type' => 'seller_staff', 'id' => $staff->id],
                context: ['seller_id' => $staff->seller_id, 'keys' => $revoked],
            );
        }
    }

    /**
     * The permissions this principal is able to hand out.
     *
     * An owner may hand out anything in the catalogue — there is no authority above them to
     * withhold it. Anybody else may hand out only what they themselves hold, which is what stops
     * a `staff.manage` credential writing itself a role that can move money.
     *
     * @return array<int, string>
     */
    private function grantable(array $requested, ?SellerPrincipal $by): array
    {
        $valid = $this->permissions->sanitize($requested);

        if ($this->isUnrestricted($by)) {
            return $valid;
        }

        return array_values(array_filter($valid, fn (string $permission) => $by->can($permission)));
    }

    /**
     * What a role holds after it is rewritten: what the writer asked for and may hand out, and, for a writer who is not the owner, what the
     * role already held that the writer does not hold. Rewriting a role is not a way to take permissions away from the people who hold it.
     *
     * @return array<int, string>
     */
    private function permissionsAfterRewrite(array $requested, array $existing, ?SellerPrincipal $by): array
    {
        $granted = $this->grantable($requested, $by);

        if ($this->isUnrestricted($by)) {
            return $granted;
        }

        $keptFromWhatWasHeld = array_filter($this->permissions->sanitize($existing), fn (string $permission) => !$by->can($permission));

        return array_values(array_unique([...$granted, ...$keptFromWhatWasHeld]));
    }

    /**
     * Giving somebody another role hands out that role, setting somebody's password hands out their account, whatever role it holds, and switching
     * somebody on hands out their role again: all three are held to what the writer holds. Renaming or switching off a member who holds a richer role
     * takes nothing from the writer and gives nothing to them, and a status that is left out keeps the member's own.
     */
    private function handsOutTheMembersAuthority(SellerStaff $staff, array $input): bool
    {
        $isSwitchedOn = $staff->status !== SellerStaff::STATUS_ACTIVE && ($input['status'] ?? null) === SellerStaff::STATUS_ACTIVE;

        return (int) ($input['seller_role_id'] ?? 0) !== (int) $staff->seller_role_id || !empty($input['password']) || $isSwitchedOn;
    }

    /** An owner may hand out anything in the catalogue; so may a caller that names no writer, which is how a test or a job reaches the service. */
    private function isUnrestricted(?SellerPrincipal $by): bool
    {
        return $by === null || $by->isOwner();
    }

    /**
     * Giving somebody a role is handing out its permissions, so it is held to the same rule as writing one: a writer who is not the owner may
     * only give a role that grants nothing they do not hold themselves, or a `staff.manage` credential would put itself in the owner's
     * finance role.
     *
     * @throws ValidationException
     */
    private function assertRoleIsWithinWhatTheWriterHolds(int|string|null $roleId, ?SellerPrincipal $by): void
    {
        if (!$roleId || $this->isUnrestricted($by)) {
            return;
        }

        $granted = $this->permissions->sanitize(SellerRole::find($roleId)?->permissions ?? []);

        if (array_diff($granted, $this->grantable($granted, $by)) !== []) {
            throw ValidationException::withMessages([
                'seller_role_id' => translate('you_do_not_have_permission_for_this_action'),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertRoleBelongsToShop(int|string|null $roleId, int|string $sellerId): void
    {
        if ($roleId && !SellerRole::where(['id' => $roleId, 'seller_id' => $sellerId])->exists()) {
            throw ValidationException::withMessages([
                'seller_role_id' => translate('that_role_does_not_belong_to_this_shop'),
            ]);
        }
    }
}
