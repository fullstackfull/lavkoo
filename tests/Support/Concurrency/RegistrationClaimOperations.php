<?php

namespace Tests\Support\Concurrency;

use App\Exceptions\IdentityAlreadyHeldException;
use App\Models\User;
use App\Services\Payments\OneAccountPerRegistration;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in {@see \Tests\Feature\Concurrency\ADifferentGuestEachIsNotADeadlockTest}, first of all: one registration of a guest who
 * has paid, exactly as the gateway callback does it, through {@see OneAccountPerRegistration::registerOnce()}.
 *
 * The `find` and `create` closures are the platform's own lookup and insert, because the service's whole contract is that it wraps them
 * and changes neither.
 */
final class RegistrationClaimOperations
{
    /**
     * One account opened as every path of the platform opens one ({@see \Tests\Feature\Concurrency\TwoAccountsForOneIdentityAtOnceTest}).
     *
     * @param array{email: string, phone: string, hold_microseconds?: int} $args
     * @return array{id: ?int, refused: ?string}
     */
    public static function openAnAccount(array $args): array
    {
        self::compareIdentities();

        try {
            $customer = DB::transaction(static function () use ($args): User {
                $customer = User::query()->create(['f_name' => 'Layla', 'email' => $args['email'], 'phone' => $args['phone'], 'password' => 'irrelevant']);
                usleep((int) ($args['hold_microseconds'] ?? 0));

                return $customer;
            });
        } catch (IdentityAlreadyHeldException $held) {
            return ['id' => null, 'refused' => $held->kind];
        }

        return ['id' => (int) $customer->getKey(), 'refused' => null];
    }

    /**
     * One account that is there takes this number.
     *
     * @param array{id: int, phone: string} $args
     * @return array{id: ?int, refused: ?string}
     */
    public static function takeANumber(array $args): array
    {
        self::compareIdentities();

        try {
            User::query()->findOrFail($args['id'])->update(['phone' => $args['phone']]);
        } catch (IdentityAlreadyHeldException $held) {
            return ['id' => null, 'refused' => $held->kind];
        }

        return ['id' => (int) $args['id'], 'refused' => null];
    }

    private static function compareIdentities(): void
    {
        config(['gcc.identity.canonical_phone.checked' => true, 'gcc.identity.canonical_email.checked' => true]);
    }

    /**
     * @param array{email: string, phone: string, hold_microseconds?: int} $args
     * @return array{id: int, created: bool}
     */
    public static function registerAGuest(array $args): array
    {
        $created = false;

        $customer = app(OneAccountPerRegistration::class)->registerOnce(
            email: (string) $args['email'],
            phone: (string) $args['phone'],
            find: static fn (): ?User => User::query()
                ->where('email', $args['email'])
                ->orWhere('phone', $args['phone'])
                ->first(),
            create: static function () use ($args, &$created): User {
                $created = true;
                $customer = User::query()->create([
                    'f_name' => 'Guest',
                    'l_name' => 'Of a callback',
                    'email' => (string) $args['email'],
                    'phone' => (string) $args['phone'],
                    'password' => bcrypt('a-password'),
                ]);

                // Holds the claim's transaction open, so the other processes reach their own inserts while this one still holds the gap
                // of the unique index its keys fall in. Without the wait every process would be in and out before the next arrived and
                // the test would measure nothing.
                usleep((int) ($args['hold_microseconds'] ?? 0));

                return $customer;
            },
        );

        return ['id' => (int) $customer->getKey(), 'created' => $created, 'claims' => (int) DB::table(OneAccountPerRegistration::TABLE)->count()];
    }
}
