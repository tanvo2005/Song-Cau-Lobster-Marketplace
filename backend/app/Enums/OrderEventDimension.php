<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderEventDimension: string
{
    case Order = 'order';
    case Payment = 'payment';
    case Settlement = 'settlement';
}
