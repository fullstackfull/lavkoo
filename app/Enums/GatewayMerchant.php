<?php

namespace App\Enums;

/**
 * Whose the new credentials of a gateway account are, when they take the place of stored ones: the merchant's the account already belongs to, or
 * another merchant's. The credentials themselves do not say, so whoever changes them does (App\Services\Payments\GatewayAccountWriter).
 */
enum GatewayMerchant: string
{
    /** New keys of the merchant that took the account's payments: they are written over the old ones. */
    case Same = 'same';

    /** Another merchant, which knows nothing of the payments already taken: it is given an account of its own. */
    case Another = 'another';
}
