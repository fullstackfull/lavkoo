<?php

namespace App\Enums\Payments;

/** Where the customer stands when they pay. What a client says of itself may only narrow what it is offered. */
enum PaymentChannel: string
{
    case WEB = 'web';
    case ANDROID = 'android';
    case IOS = 'ios';
    case PAY_LINK = 'pay_link';
    case TILL = 'till';
}
