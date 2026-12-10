<?php

namespace App\Enums;

enum RoleCode: string
{
    case Farmer = 'FARMER';
    case Trader = 'TRADER';
    case Customer = 'CUSTOMER';
    case Admin = 'ADMIN';

    /**
     * Vai trò được phép tự đăng ký (Admin thì không).
     *
     * @return list<self>
     */
    public static function selfRegistrable(): array
    {
        return [self::Farmer, self::Trader, self::Customer];
    }

    public function label(): string
    {
        return match ($this) {
            self::Farmer => 'Hộ nuôi',
            self::Trader => 'Thương lái / Người mua sỉ',
            self::Customer => 'Khách hàng cá nhân',
            self::Admin => 'Quản trị viên',
        };
    }
}
