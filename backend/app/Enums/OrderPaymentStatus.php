<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderPaymentStatus: string
{
    case Declared = 'declared';
    case Confirmed = 'confirmed';
    case Disputed = 'disputed';
}
