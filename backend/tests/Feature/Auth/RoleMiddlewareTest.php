<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN_ENDPOINT = '/api/v1/auth/login';

    private const ROLE_ENDPOINT = '/api/_test/role-gate';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    #[DataProvider('roleAccessProvider')]
    public function test_role_middleware_allows_only_configured_roles(
        RoleCode $userRole,
        bool $isAllowed,
    ): void {
        $requiredRole = $isAllowed ? $userRole : $this->differentRole($userRole);
        $this->registerTemporaryRoleRoute($requiredRole->value);
        $token = $this->loginAs($this->createUser($userRole));

        Auth::forgetGuards();
        $response = $this->withToken($token)->get(self::ROLE_ENDPOINT);

        if ($isAllowed) {
            $response->assertOk();

            return;
        }

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'Bạn không có quyền thực hiện chức năng này.');
    }

    public static function roleAccessProvider(): array
    {
        $cases = [];

        foreach (RoleCode::cases() as $roleCode) {
            $cases[$roleCode->value.' is allowed'] = [$roleCode, true];
            $cases[$roleCode->value.' is denied'] = [$roleCode, false];
        }

        return $cases;
    }

    public function test_multiple_role_codes_in_one_parameter_are_allowed(): void
    {
        $this->registerTemporaryRoleRoute(
            RoleCode::Farmer->value.','.RoleCode::Trader->value
        );
        $token = $this->loginAs($this->createUser(RoleCode::Trader));

        Auth::forgetGuards();
        $this->withToken($token)
            ->get(self::ROLE_ENDPOINT)
            ->assertOk();
    }

    public function test_request_without_token_returns_json_unauthorized_without_redirect(): void
    {
        $this->registerTemporaryRoleRoute(RoleCode::Farmer->value);

        $this->get(self::ROLE_ENDPOINT)
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('message', 'Bạn chưa đăng nhập.');
    }

    public function test_locked_account_is_rejected_before_role_authorization(): void
    {
        $user = $this->createUser(RoleCode::Farmer);
        $token = $this->loginAs($user);
        $this->registerTemporaryRoleRoute(RoleCode::Farmer->value);

        $user->status = UserStatus::Locked;
        $user->save();

        Auth::forgetGuards();
        $this->withToken($token)
            ->get(self::ROLE_ENDPOINT)
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'Tài khoản đã bị khóa hoặc chưa được kích hoạt.'
            );
    }

    public function test_admin_is_denied_unless_explicitly_listed(): void
    {
        $this->registerTemporaryRoleRoute(
            RoleCode::Farmer->value,
            '/api/_test/farmer-only'
        );
        $this->registerTemporaryRoleRoute(
            RoleCode::Farmer->value.','.RoleCode::Admin->value,
            '/api/_test/farmer-or-admin'
        );
        $token = $this->loginAs($this->createUser(RoleCode::Admin));

        Auth::forgetGuards();
        $this->withToken($token)
            ->get('/api/_test/farmer-only')
            ->assertForbidden()
            ->assertJsonPath('message', 'Bạn không có quyền thực hiện chức năng này.');

        Auth::forgetGuards();
        $this->withToken($token)
            ->get('/api/_test/farmer-or-admin')
            ->assertOk();
    }

    public function test_unknown_role_code_throws_configuration_exception(): void
    {
        $this->registerTemporaryRoleRoute('NOT_A_ROLE');
        $token = $this->loginAs($this->createUser(RoleCode::Farmer));

        $this->assertConfigurationException($token);
    }

    public function test_missing_role_code_throws_configuration_exception(): void
    {
        $this->registerTemporaryRoleRoute('');
        $token = $this->loginAs($this->createUser(RoleCode::Farmer));

        $this->assertConfigurationException($token);
    }

    private function assertConfigurationException(string $token): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidArgumentException::class);

        Auth::forgetGuards();
        $this->withToken($token)->get(self::ROLE_ENDPOINT);
    }

    private function registerTemporaryRoleRoute(
        string $roleParameter,
        string $endpoint = self::ROLE_ENDPOINT,
    ): void {
        Route::middleware([
            'auth:sanctum',
            'active',
            'role:'.$roleParameter,
        ])->get(
            $endpoint,
            static fn (): JsonResponse => response()->json(['authorized' => true])
        );
    }

    private function createUser(RoleCode $roleCode): User
    {
        $user = new User([
            'full_name' => 'Role Test User',
            'email' => 'role-test@example.com',
            'phone' => '0901234567',
            'password' => 'Seafood123',
        ]);
        $user->role_id = Role::query()
            ->where('code', $roleCode->value)
            ->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    private function loginAs(User $user): string
    {
        return (string) $this->postJson(self::LOGIN_ENDPOINT, [
            'email' => $user->email,
            'password' => 'Seafood123',
        ])
            ->assertOk()
            ->json('data.token');
    }

    private function differentRole(RoleCode $roleCode): RoleCode
    {
        foreach (RoleCode::cases() as $candidate) {
            if ($candidate !== $roleCode) {
                return $candidate;
            }
        }

        throw new InvalidArgumentException('RoleCode must define multiple roles.');
    }
}
