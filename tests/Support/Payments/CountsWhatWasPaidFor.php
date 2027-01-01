<?php

namespace Tests\Support\Payments {

    /** What the payments of a test caused, by their number: the place of the orders, credits and dues a real hook writes. */
    final class CountsWhatWasPaidFor
    {
        public const HOOK = 'an_invented_payment_was_settled';

        /** @var array<string, int> */
        public static array $times = [];

        /** The next one breaks off. */
        public static bool $breaks = false;

        public static function forget(): void
        {
            self::$times = [];
            self::$breaks = false;
        }
    }
}

namespace {

    use Tests\Support\Payments\CountsWhatWasPaidFor;

    if (!function_exists(CountsWhatWasPaidFor::HOOK)) {
        function an_invented_payment_was_settled(mixed $payment): void
        {
            if (CountsWhatWasPaidFor::$breaks) {
                CountsWhatWasPaidFor::$breaks = false;

                throw new \RuntimeException('It broke off.');
            }
            CountsWhatWasPaidFor::$times[$payment['id']] = (CountsWhatWasPaidFor::$times[$payment['id']] ?? 0) + 1;
        }
    }
}
