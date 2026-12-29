<?php

namespace App\Traits {
    use Tests\Support\SmsRequestsOnHold;

    /** The gateways of this namespace speak through curl itself, so a request of theirs is held here, before it leaves the machine. */
    function curl_exec(\CurlHandle $handle): string|bool
    {
        return SmsRequestsOnHold::$isHolding ? '{}' : \curl_exec($handle);
    }

    function curl_setopt(\CurlHandle $handle, int $option, mixed $value): bool
    {
        if (SmsRequestsOnHold::$isHolding && $option === CURLOPT_POSTFIELDS) {
            SmsRequestsOnHold::$bodies[] = $value;
        }

        return \curl_setopt($handle, $option, $value);
    }
}

namespace Tests\Support {
    final class SmsRequestsOnHold
    {
        public static bool $isHolding = false;

        /** @var list<string> */
        public static array $bodies = [];

        public static function hold(bool $isHolding): void
        {
            self::$isHolding = $isHolding;
            self::$bodies = [];
        }
    }
}
