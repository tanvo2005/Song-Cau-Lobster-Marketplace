<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private const REGISTER_ENDPOINT = '/api/v1/auth/register';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_farmer_registration_returns_created_user_and_bearer_token(): void
    {
        $response = $this->postJson(self::REGISTER_ENDPOINT, $this->validPayload());

        $response
            ->assertCreated()
            ->assertJsonPath('message', 'Đăng ký thành công.')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.full_name', 'Nguyen Van A')
            ->assertJsonPath('data.user.email', 'farmer@example.com')
            ->assertJsonPath('data.user.phone', '0901234567')
            ->assertJsonPath('data.user.status', UserStatus::Active->value)
            ->assertJsonPath('data.user.role.code', RoleCode::Farmer->value)
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'full_name', 'email', 'phone', 'status', 'role' => ['code', 'name'], 'created_at'],
                    'token',
                    'token_type',
                ],
            ])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $this->assertDatabaseHas('users', [
            'email' => 'farmer@example.com',
            'status' => UserStatus::Active->value,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => User::query()->where('email', 'farmer@example.com')->value('id'),
            'name' => 'auth',
        ]);
    }

    public function test_password_is_hashed_and_issued_token_expires_in_seven_days(): void
    {
        $beforeRegistration = CarbonImmutable::now();

        $this->postJson(self::REGISTER_ENDPOINT, $this->validPayload())->assertCreated();

        $user = User::query()->where('email', 'farmer@example.com')->firstOrFail();
        $this->assertNotSame('Seafood123', $user->password);
        $this->assertTrue(password_verify('Seafood123', $user->password));

        $token = DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->where('name', 'auth')
            ->first();

        $this->assertNotNull($token);
        $this->assertNotNull($token->expires_at);
        $this->assertGreaterThanOrEqual(
            $beforeRegistration->addDays(7)->timestamp,
            CarbonImmutable::parse($token->expires_at)->timestamp
        );
    }

    #[DataProvider('roleProfileProvider')]
    public function test_only_traders_receive_a_trader_profile(string $role, bool $hasProfile): void
    {
        $payload = $this->validPayload();
        $payload['role'] = $role;

        $response = $this->postJson(self::REGISTER_ENDPOINT, $payload)->assertCreated();
        $userId = (int) $response->json('data.user.id');

        $this->assertSame($hasProfile, DB::table('trader_profiles')->where('user_id', $userId)->exists());
    }

    public static function roleProfileProvider(): array
    {
        return [
            'trader has a profile' => [RoleCode::Trader->value, true],
            'farmer has no profile' => [RoleCode::Farmer->value, false],
            'customer has no profile' => [RoleCode::Customer->value, false],
        ];
    }

    public function test_role_is_normalized_to_uppercase(): void
    {
        $payload = $this->validPayload();
        $payload['role'] = 'customer';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertCreated()
            ->assertJsonPath('data.user.role.code', RoleCode::Customer->value);
    }

    public function test_admin_cannot_register(): void
    {
        $payload = $this->validPayload();
        $payload['role'] = RoleCode::Admin->value;

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Dữ liệu gửi lên không hợp lệ.')
            ->assertJsonValidationErrors('role');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_missing_and_invalid_roles_are_rejected(): void
    {
        $missingRole = $this->validPayload();
        unset($missingRole['role']);

        $this->postJson(self::REGISTER_ENDPOINT, $missingRole)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $invalidRole = $this->validPayload();
        $invalidRole['role'] = 'UNKNOWN';

        $this->postJson(self::REGISTER_ENDPOINT, $invalidRole)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_client_cannot_assign_role_id_or_locked_status(): void
    {
        $payload = $this->validPayload();
        $payload['role_id'] = 4;
        $payload['status'] = UserStatus::Locked->value;

        $response = $this->postJson(self::REGISTER_ENDPOINT, $payload)->assertCreated();
        $user = User::query()->findOrFail($response->json('data.user.id'));

        $this->assertSame(RoleCode::Farmer->value, $user->role->code);
        $this->assertSame(UserStatus::Active, $user->status);
    }

    public function test_email_is_trimmed_lowercased_and_unique_case_insensitively(): void
    {
        $payload = $this->validPayload();
        $payload['email'] = '  Farmer@Example.com  ';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertCreated()
            ->assertJsonPath('data.user.email', 'farmer@example.com');

        $payload['email'] = 'FARMER@example.com';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('users', 1);
    }

    #[DataProvider('weakPasswordProvider')]
    public function test_weak_passwords_are_rejected(string $password, string $message): void
    {
        $payload = $this->validPayload();
        $payload['password'] = $password;
        $payload['password_confirmation'] = $password;

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password')
            ->assertJsonPath('errors.password.0', $message);
    }

    public static function weakPasswordProvider(): array
    {
        return [
            'short password' => ['Abc123', 'mật khẩu phải có ít nhất 8 ký tự.'],
            'letters only' => ['Abcdefgh', 'Mật khẩu phải có ít nhất một chữ số.'],
            'numbers only' => ['12345678', 'Mật khẩu phải có ít nhất một chữ cái.'],
        ];
    }

    public function test_password_confirmation_must_match(): void
    {
        $payload = $this->validPayload();
        $payload['password_confirmation'] = 'Different123';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    #[DataProvider('invalidPhoneProvider')]
    public function test_invalid_phone_numbers_are_rejected(string $phone): void
    {
        $payload = $this->validPayload();
        $payload['phone'] = $phone;

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');
    }

    public static function invalidPhoneProvider(): array
    {
        return [
            'too short' => ['091234'],
            'unsupported prefix' => ['+1 202 555 0199'],
            'letters' => ['090abc1234'],
        ];
    }

    public function test_phone_separators_are_removed_before_saving(): void
    {
        $payload = $this->validPayload();
        $payload['phone'] = ' +84 912.345-678 ';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertCreated()
            ->assertJsonPath('data.user.phone', '+84912345678');

        $this->assertDatabaseHas('users', ['phone' => '+84912345678']);
    }

    public function test_full_name_is_trimmed_and_phone_is_not_unique(): void
    {
        $payload = $this->validPayload();
        $payload['full_name'] = '  Nguyen Van A  ';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)
            ->assertCreated()
            ->assertJsonPath('data.user.full_name', 'Nguyen Van A');

        $payload['email'] = 'another@example.com';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)->assertCreated();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_missing_fields_return_validation_errors_for_all_required_fields(): void
    {
        $this->post(self::REGISTER_ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Dữ liệu gửi lên không hợp lệ.')
            ->assertJsonStructure([
                'message',
                'errors' => ['full_name', 'email', 'phone', 'password', 'role'],
            ]);
    }

    public function test_registration_is_limited_to_ten_requests_per_minute(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $payload = $this->validPayload();
            $payload['email'] = "farmer{$attempt}@example.com";

            $this->postJson(self::REGISTER_ENDPOINT, $payload)->assertCreated();
        }

        $payload = $this->validPayload();
        $payload['email'] = 'farmer-over-limit@example.com';

        $this->postJson(self::REGISTER_ENDPOINT, $payload)->assertTooManyRequests();
        $this->assertDatabaseCount('users', 10);
    }

    private function validPayload(): array
    {
        return [
            'full_name' => 'Nguyen Van A',
            'email' => 'farmer@example.com',
            'phone' => '0901234567',
            'password' => 'Seafood123',
            'password_confirmation' => 'Seafood123',
            'role' => RoleCode::Farmer->value,
        ];
    }
}
