<?php

namespace App\Services\Loyalty;

use RuntimeException;

/** The points of a delivery could not be written, so the claim made for them goes back with the transaction. Never leaves {@see PointsRecordedOnTheLines}. */
final class DeliveryPointsRefused extends RuntimeException
{
}
