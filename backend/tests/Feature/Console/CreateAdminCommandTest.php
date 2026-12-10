<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private const COMMAND = 'sc-lobster:create-admin';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_it_creates_an_active_admin_interactively_and_allows_login_and_admin_route(): void
    {
        Route::middleware(['auth:sanctum', 'active', 'role:ADMIN'])
            ->get('/api/v1/_test/admin-check', static fn () => response()->json(['ok' => true]));

        $this->artisan(self::COMMAND)
            ->expectsQuestion('Họ và tên quản trị viên', '  Quản Trị Sông Cầu  ')
            ->expectsQuestion('Email đăng nhập', '  Admin.SC@Example.COM ')
            ->expectsQuestion('Số điện thoại liên hệ', '0901 234.567')
            ->expectsQuestion('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)', 'AdminPass123')
            ->expectsQuestion('Xác nhận mật khẩu', 'AdminPass123')
            ->expectsOutputToContain('Tạo tài khoản quản trị viên thành công.')
            ->doesntExpectOutputToContain('AdminPass123')
            ->assertExitCode(0);

        $admin = User::query()->with('role')->where('email', 'admin.sc@example.com')->first();

        $this->assertNotNull($admin);
        $this->assertSame('Quản Trị Sông Cầu', $admin->full_name);
        $this->assertSame('0901234567', $admin->phone);
        $this->assertSame(UserStatus::Active, $admin->status);
        $this->assertSame(RoleCode::Admin->value, $admin->role->code);
        $this->assertNotSame('AdminPass123', $admin->password);
        $this->assertTrue(Hash::check('AdminPass123', $admin->password));
        $this->assertDatabaseMissing('trader_profiles', ['user_id' => $admin->id]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin.sc@example.com',
            'password' => 'AdminPass123',
        ]);

        $loginResponse
            ->assertOk()
            ->assertJsonPath('data.user.role.code', RoleCode::Admin->value);

        $token = (string) $loginResponse->json('data.token');

        $this->withToken($token)
            ->getJson('/api/v1/_test/admin-check')
            ->assertOk()
            ->assertExactJson(['ok' => true]);
    }

    public function test_it_accepts_name_email_and_phone_options_while_prompting_for_secret_password(): void
    {
        $this->artisan(self::COMMAND, [
            '--name' => 'Admin Option',
            '--email' => 'admin.option@example.com',
            '--phone' => '+84 912 345 678',
        ])
            ->expectsQuestion('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)', 'SecurePass99')
            ->expectsQuestion('Xác nhận mật khẩu', 'SecurePass99')
            ->expectsOutputToContain('Tạo tài khoản quản trị viên thành công.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'admin.option@example.com',
            'phone' => '+84912345678',
            'status' => UserStatus::Active->value,
        ]);
    }

    public function test_it_rejects_duplicate_email_case_insensitively(): void
    {
        $farmerRole = Role::query()->where('code', RoleCode::Farmer->value)->firstOrFail();
        $existing = new User([
            'full_name' => 'Existing User',
            'email' => 'existing@example.com',
            'phone' => '0901111222',
            'password' => 'Secret123',
        ]);
        $existing->role_id = $farmerRole->id;
        $existing->status = UserStatus::Active;
        $existing->save();

        $this->artisan(self::COMMAND, [
            '--name' => 'Duplicate Admin',
            '--email' => 'EXISTING@EXAMPLE.COM',
            '--phone' => '0909999888',
        ])
            ->expectsQuestion('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)', 'AdminPass123')
            ->expectsQuestion('Xác nhận mật khẩu', 'AdminPass123')
            ->expectsOutputToContain('email đã được sử dụng.')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->where('email', 'existing@example.com')->count());
    }

    #[DataProvider('invalidInputProvider')]
    public function test_it_rejects_invalid_admin_inputs(
        string $name,
        string $email,
        string $phone,
        string $password,
        string $confirmation,
        string $expectedMessage,
    ): void {
        $this->artisan(self::COMMAND, [
            '--name' => $name,
            '--email' => $email,
            '--phone' => $phone,
        ])
            ->expectsQuestion('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)', $password)
            ->expectsQuestion('Xác nhận mật khẩu', $confirmation)
            ->expectsOutputToContain($expectedMessage)
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidInputProvider(): array
    {
        return [
            'short name' => ['A', 'admin@example.com', '0901234567', 'AdminPass123', 'AdminPass123', 'họ và tên phải có ít nhất 2 ký tự.'],
            'invalid email' => ['Admin Name', 'not-an-email', '0901234567', 'AdminPass123', 'AdminPass123', 'email phải là địa chỉ email hợp lệ.'],
            'invalid phone' => ['Admin Name', 'admin@example.com', '12345', 'AdminPass123', 'AdminPass123', 'số điện thoại không đúng định dạng.'],
            'short password' => ['Admin Name', 'admin@example.com', '0901234567', 'Abc123', 'Abc123', 'mật khẩu phải có ít nhất 8 ký tự.'],
            'letters only password' => ['Admin Name', 'admin@example.com', '0901234567', 'OnlyLetters', 'OnlyLetters', 'Mật khẩu phải có ít nhất một chữ số.'],
            'numbers only password' => ['Admin Name', 'admin@example.com', '0901234567', '123456789', '123456789', 'Mật khẩu phải có ít nhất một chữ cái.'],
            'mismatched confirmation' => ['Admin Name', 'admin@example.com', '0901234567', 'AdminPass123', 'Different123', 'mật khẩu xác nhận không khớp.'],
        ];
    }

    public function test_it_fails_cleanly_when_admin_role_is_not_seeded(): void
    {
        Role::query()->where('code', RoleCode::Admin->value)->delete();

        $this->artisan(self::COMMAND, [
            '--name' => 'Admin No Role',
            '--email' => 'norole@example.com',
            '--phone' => '0901234567',
        ])
            ->expectsQuestion('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)', 'AdminPass123')
            ->expectsQuestion('Xác nhận mật khẩu', 'AdminPass123')
            ->expectsOutputToContain('Không tìm thấy vai trò ADMIN')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}
