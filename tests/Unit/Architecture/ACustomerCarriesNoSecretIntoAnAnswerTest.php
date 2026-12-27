<?php

namespace Tests\Unit\Architecture;

use App\Models\User;
use App\User as SignedInCustomer;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A customer travels inside many answers, to a shop, to a rider and to themselves: what proves who they are does not travel with them. */
class ACustomerCarriesNoSecretIntoAnAnswerTest extends TestCase
{
    private const SECRETS = [
        'password', 'remember_token', 'temporary_token', 'email_verification_token', 'social_id', 'cm_firebase_token', 'cm_firebase_token_web',
        'payment_card_last_four', 'payment_card_brand', 'payment_card_fawry_token',
    ];

    /** @param class-string<User|SignedInCustomer> $model */
    #[DataProvider('customers')]
    public function test_it_is_left_out_of_the_answer(string $model): void
    {
        $customer = (new $model())->setAppends([])->setRawAttributes(['f_name' => 'Salma'] + array_fill_keys(self::SECRETS, 'a secret'));

        $this->assertSame([], array_intersect(self::SECRETS, array_keys($customer->attributesToArray())));
        $this->assertSame('Salma', $customer->attributesToArray()['f_name']);
    }

    /** @return array<string, array{class-string}> */
    public static function customers(): array
    {
        return ['in an answer about them' => [User::class], 'signed in' => [SignedInCustomer::class]];
    }
}
