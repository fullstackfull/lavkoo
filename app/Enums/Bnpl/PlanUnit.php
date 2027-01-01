<?php

namespace App\Enums\Bnpl;

enum PlanUnit: string
{
    case DAY = 'day';
    case WEEK = 'week';
    case MONTH = 'month';
}
