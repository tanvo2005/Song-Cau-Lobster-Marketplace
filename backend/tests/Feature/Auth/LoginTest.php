<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_ENDPOINT = '/api/v1/auth/login';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_active_user_can_login_and_receives_a_token(): void
    {
        $user = $this->createUser();
        $beforeLogin = CarbonImmutable::now();

        $response = $this->postJson(self::LOGIN_ENDPOINT, $this->credentials());

        $response
            ->assertOk()
            ->assertJsonPath('message', 'Đăng nhập thành công.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.email', 'login@example.com')
            ->assertJsonPath('data.user.status', UserStatus::Active->value)
            ->assertJsonPath('data.user.role.code', RoleCode::Farmer->value)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'full_name', 'email', 'phone', 'status', 'role' => ['code', 'name'], 'created_at'],
                    'token',
                    'token_type',
                ],
            ])
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.remember_token');

        $this->assertGreaterThanOrEqual(
            $beforeLogin->timestamp,
            $user->fresh()->last_login_at->timestamp
        );

        $token = DB::table('personal_access_tokens')
            ->where('tokenable_id', $user->id)
            ->where('name', 'auth')
            ->first();

        $this->assertNotNull($token);
        $this->assertNotNull($token->expires_at);
    }

    public function test_unknown_email_and_wrong_password_return_same_unauthorized_message(): void
    {
        $this->createUser();

        $wrongPassword = $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'login@example.com',
            'password' => 'WrongPassword123',
        ]);
        $unknownEmail = $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'missing@example.com',
            'password' => 'WrongPassword123',
        ]);

        $wrongPassword->assertUnauthorized();
        $unknownEmail->assertUnauthorized();
        $this->assertSame(
            $wrongPassword->json('message'),
            $unknownEmail->json('message')
        );
        $this->assertSame('Email hoặc mật khẩu không đúng.', $wrongPassword->json('message'));
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    #[DataProvider('inactiveStatusProvider')]
    public function test_inactive_accounts_are_denied_after_correct_password(
        UserStatus $status,
        string $message,
    ): void {
        $this->createUser(status: $status);

        $this->postJson(self::LOGIN_ENDPOINT, $this->credentials())
            ->assertForbidden()
            ->assertJsonPath('message', $message);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public static function inactiveStatusProvider(): array
    {
        return [
            'locked account' => [UserStatus::Locked, 'Tài khoản đã bị khóa.'],
            'pending account' => [UserStatus::Pending, 'Tài khoản chưa được kích hoạt.'],
        ];
    }

    public function test_locked_account_with_wrong_password_gets_generic_unauthorized_response(): void
    {
        $this->createUser(status: UserStatus::Locked);

        $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => 'login@example.com',
            'password' => 'WrongPassword123',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Email hoặc mật khẩu không đúng.');
    }

    public function test_soft_deleted_user_is_treated_as_unknown_email(): void
    {
        $user = $this->createUser();
        $user->delete();

        $this->postJson(self::LOGIN_ENDPOINT, $this->credentials())
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Email hoặc mật khẩu không đúng.');
    }

    public function test_login_normalizes_email_case_and_surrounding_whitespace(): void
    {
        $this->createUser();

        $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => '  LOGIN@EXAMPLE.COM  ',
            'password' => 'Seafood123',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'login@example.com');
    }

    public function test_missing_credentials_return_json_validation_errors_without_accept_header(): void
    {
        $this->post(self::LOGIN_ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Dữ liệu gửi lên không hợp lệ.')
            ->assertJsonStructure(['message', 'errors' => ['email', 'password']]);
    }

    public function test_login_is_limited_to_five_attempts_per_email_and_ip_per_minute(): void
    {
        $this->createUser();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(self::LOGIN_ENDPOINT, [
                'email' => ' LOGIN@EXAMPLE.COM ',
                'password' => 'WrongPassword123',
            ])->assertUnauthorized();
        }

        $this->postJson(self::LOGIN_ENDPOINT, $this->credentials())
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Bạn đã đăng nhập quá nhiều lần. Vui lòng thử lại sau.');
    }

    public function test_each_successful_login_creates_a_separate_device_token(): void
    {
        $user = $this->createUser();

        $firstToken = $this->postJson(self::LOGIN_ENDPOINT, $this->credentials())
            ->assertOk()
            ->json('data.token');
        $secondToken = $this->postJson(self::LOGIN_ENDPOINT, $this->credentials())
            ->assertOk()
            ->json('data.token');

        $this->assertNotSame($firstToken, $secondToken);
        $this->assertSame(2, $user->tokens()->count());
    }

    private function createUser(UserStatus $status = UserStatus::Active): User
    {
        $user = new User([
            'full_name' => 'Login User',
            'email' => 'login@example.com',
            'phone' => '0901234567',
            'password' => 'Seafood123',
        ]);
        $user->role_id = Role::query()->where('code', RoleCode::Farmer->value)->value('id');
        $user->status = $status;
        $user->save();

        return $user;
    }

    private function credentials(): array
    {
        return [
            'email' => 'login@example.com',
            'password' => 'Seafood123',
        ];
    }
}
