<?php

declare(strict_types=1);

namespace App\Enums;

enum AreaLevel: string
{
    case District = 'district';
    case Ward = 'ward';
    case Zone = 'zone';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $level): string => $level->value,
            self::cases(),
        );
    }
}
