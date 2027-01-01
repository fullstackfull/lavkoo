<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** The plans OTO sells, from the least to the most (docs.tryoto.com/plan-based-api-access, read 2027-01-01). */
enum OtoPlan: int
{
    case Free = 1;
    case Starter = 2;
    case Scale = 3;
    case Pro = 4;
    case Enterprise = 5;

    /** The plan an account says it is on, in the words of `accountInfo` ("EnterprisePackage"); null where the word is not one we know. */
    public static function named(?string $package): ?self
    {
        $word = strtolower((string) $package);
        foreach (array_reverse(self::cases()) as $plan) {
            if ($word !== '' && str_contains($word, strtolower($plan->name))) {
                return $plan;
            }
        }

        return null;
    }

    public function covers(self $needed): bool
    {
        return $this->value >= $needed->value;
    }
}
