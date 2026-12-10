<?php

declare(strict_types=1);

namespace Tests;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Seed bảng roles (TINYINT UNSIGNED) một lần sau migrate:fresh để tránh tràn AUTO_INCREMENT 255 khi rollback transaction.
    protected bool $seed = true;

    protected string $seeder = RoleSeeder::class;
}
