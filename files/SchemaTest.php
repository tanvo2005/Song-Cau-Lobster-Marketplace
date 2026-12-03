<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $override = []): User
    {
        $this->seed(RoleSeeder::class);

        $user = new User(array_merge([
            'full_name' => 'Nguyen Van A',
            'email' => 'a@example.com',
            'phone' => '0901234567',
            'password' => 'secret1234',
        ], $override));
        $user->role_id = Role::where('code', 'FARMER')->value('id');
        $user->save();

        return $user;
    }

    public function test_cac_bang_lat_1_ton_tai(): void
    {
        foreach (['roles', 'users', 'trader_profiles'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Thiếu bảng $table");
        }
    }

    public function test_seeder_tao_du_4_vai_tro(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class); // chạy lại không bị trùng

        $this->assertSame(
            ['ADMIN', 'CUSTOMER', 'FARMER', 'TRADER'],
            Role::orderBy('code')->pluck('code')->all()
        );
    }

    public function test_tai_khoan_moi_mac_dinh_active_va_mat_khau_duoc_bam(): void
    {
        $user = $this->makeUser()->fresh();

        $this->assertSame('active', $user->status->value);
        $this->assertNotSame('secret1234', $user->password);
    }

    public function test_email_phai_duy_nhat(): void
    {
        $this->makeUser();

        $this->expectException(QueryException::class);
        $dup = new User(['full_name' => 'B', 'email' => 'a@example.com', 'phone' => '0902222222', 'password' => 'x12345678']);
        $dup->role_id = Role::where('code', 'TRADER')->value('id');
        $dup->save();
    }

    public function test_status_ngoai_danh_sach_bi_tu_choi(): void
    {
        $user = $this->makeUser();

        $this->expectException(QueryException::class);
        \DB::table('users')->where('id', $user->id)->update(['status' => 'banned']);
    }
}
