<?php

declare(strict_types=1);

namespace App\Enums;

enum RaftLocationVisibility: string
{
    case AreaOnly = 'area_only';
    case Exact = 'exact';
}
