<?php

declare(strict_types=1);

namespace App\Enums;

enum RfqStatus: string
{
    case New = 'new';
    case Sent = 'sent';
    case Responding = 'responding';
    case Quoted = 'quoted';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
