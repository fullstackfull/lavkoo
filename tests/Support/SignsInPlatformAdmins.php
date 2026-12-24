<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Admins, grants and tokens of the platform admin API made straight in the database, so that what a request is judged against does not depend on
 * the code that is under test. For a test case whose world has the tables of {@see BuildsPlatformAdminWorld}, whatever else it is built of.
 */
trait SignsInPlatformAdmins
{
    /** What a grant remembers of the admin row it was made for, as {@see BuildsPlatformAdminWorld} spells it out. */
    abstract protected function adminFingerprint(int $adminId): string;

    /**
     * An admin with a password made at run time.
     *
     * @param array<string, mixed> $overrides columns of the admins table
     *
     * @return array{id: int, email: string, password: string, name: string}
     */
    protected function makeAdmin(array $overrides = []): array
    {
        $password = Str::random(24);
        $row = array_merge([
            'name' => 'Admin ' . Str::random(5),
            'email' => Str::lower(Str::random(10)) . '@example.test',
            'password' => Hash::make($password),
            'status' => 1,
            'admin_role_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        $id = isset($row['id']) ? (int) $row['id'] : null;
        if ($id === null) {
            $id = (int) DB::table('admins')->insertGetId($row);
        } else {
            DB::table('admins')->insert($row);
        }

        return ['id' => $id, 'email' => $row['email'], 'password' => $password, 'name' => $row['name']];
    }

    /**
     * @param list<string>|null $countries null is every market
     * @param array<string, mixed> $overrides
     *
     * @return int the grant id
     */
    protected function grantTo(array|int $admin, ?array $countries = null, array $overrides = []): int
    {
        $adminId = is_array($admin) ? $admin['id'] : $admin;

        return (int) DB::table('platform_admin_grants')->insertGetId(array_merge([
            'admin_id' => $adminId,
            'admin_fingerprint' => $this->adminFingerprint(adminId: $adminId),
            'level' => 1,
            'countries' => $countries === null ? null : json_encode($countries),
            'granted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /** An admin with a grant: every market unless countries are given. */
    protected function platformAdmin(?array $countries = null, array $adminOverrides = [], array $grantOverrides = []): array
    {
        $admin = $this->makeAdmin($adminOverrides);
        $admin['grant_id'] = $this->grantTo($admin, $countries, $grantOverrides);

        return $admin;
    }

    /**
     * A token for the admin, written straight into the table the way the API itself would have written it. Returns the plain token.
     *
     * @param array<string, mixed> $overrides columns of platform_admin_tokens
     */
    protected function mintToken(array $admin, array $overrides = []): string
    {
        $plain = 'lkpa_' . Str::random(64);

        DB::table('platform_admin_tokens')->insert(array_merge([
            'admin_id' => $admin['id'],
            'grant_id' => $admin['grant_id'],
            'token_hash' => hash('sha256', $plain),
            'password_fingerprint' => hash('sha256', (string) DB::table('admins')->where('id', $admin['id'])->value('password')),
            'device_name' => 'Test phone',
            'expires_at' => now()->addHours(8),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $plain;
    }

    /** @return array<string, string> */
    protected function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'];
    }
}
