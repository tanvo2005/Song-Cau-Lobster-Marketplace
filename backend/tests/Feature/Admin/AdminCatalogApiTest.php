<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\AuditAction;
use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\SizeGrade;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Order\OrderTestSupport;
use Tests\TestCase;

class AdminCatalogApiTest extends TestCase
{
    use OrderTestSupport;
    use RefreshDatabase;

    public function test_non_admin_blocked_and_admin_can_crud_areas_and_species_with_audit(): void
    {
        $farmer = $this->makeUser(RoleCode::Farmer);
        Sanctum::actingAs($farmer);
        $this->getJson('/api/v1/admin/areas')->assertForbidden();
        $this->postJson('/api/v1/admin/areas', [])->assertForbidden();

        $admin = $this->makeUser(RoleCode::Admin);
        Sanctum::actingAs($admin);

        // Areas CRUD + toggle is_active
        $createArea = $this->postJson('/api/v1/admin/areas', [
            'code' => 'TEST_WARD_01',
            'name' => 'Phường Thử Nghiệm',
            'level' => 'ward',
            'sort_order' => 99,
            'is_active' => true,
        ]);
        $createArea->assertCreated()
            ->assertJsonPath('data.code', 'TEST_WARD_01')
            ->assertJsonPath('data.is_active', true);

        $areaId = (int) $createArea->json('data.id');

        // Duplicate code rejected with 422
        $this->postJson('/api/v1/admin/areas', [
            'code' => 'TEST_WARD_01',
            'name' => 'Trùng mã',
            'level' => 'ward',
        ])->assertUnprocessable();

        // Update + deactivate
        $this->patchJson("/api/v1/admin/areas/{$areaId}", [
            'name' => 'Phường Thử Nghiệm Mới',
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Phường Thử Nghiệm Mới')
            ->assertJsonPath('data.is_active', false);

        // Admin index includes inactive items
        $listAreas = $this->getJson('/api/v1/admin/areas');
        $listAreas->assertOk();
        $this->assertContains($areaId, array_column($listAreas->json('data'), 'id'));

        // Species CRUD
        $createSpecies = $this->postJson('/api/v1/admin/lobster-species', [
            'code' => 'TEST_LOBSTER',
            'name' => 'Tôm hùm thử nghiệm',
            'scientific_name' => 'Panulirus testus',
            'sort_order' => 50,
            'is_active' => true,
        ]);
        $createSpecies->assertCreated()
            ->assertJsonPath('data.code', 'TEST_LOBSTER');

        $speciesId = (int) $createSpecies->json('data.id');

        $this->patchJson("/api/v1/admin/lobster-species/{$speciesId}", [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertTrue(
            AuditLog::query()->where('action', AuditAction::CatalogCreate->value)->where('entity_id', $areaId)->exists()
        );
        $this->assertTrue(
            AuditLog::query()->where('action', AuditAction::CatalogUpdate->value)->where('entity_id', $speciesId)->exists()
        );

        // Clean check: inactive area is hidden from public catalog
        $publicAreas = $this->getJson('/api/v1/areas');
        $publicAreas->assertOk();
        $this->assertNotContains($areaId, array_column($publicAreas->json('data'), 'id'));
    }

    public function test_size_grades_enforce_max_weight_gte_min_weight_on_create_and_update(): void
    {
        $admin = $this->makeUser(RoleCode::Admin);
        Sanctum::actingAs($admin);

        // Invalid range on create -> 422
        $this->postJson('/api/v1/admin/size-grades', [
            'code' => 'SG_BAD',
            'name' => 'Hạng lỗi',
            'min_weight_g' => 500,
            'max_weight_g' => 300,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['max_weight_g']);

        // Valid create
        $created = $this->postJson('/api/v1/admin/size-grades', [
            'code' => 'SG_TEST_01',
            'name' => 'Hạng thử 400-600g',
            'min_weight_g' => 400,
            'max_weight_g' => 600,
            'sort_order' => 20,
            'is_active' => true,
        ]);
        $created->assertCreated()
            ->assertJsonPath('data.min_weight_g', 400)
            ->assertJsonPath('data.max_weight_g', 600);

        $gradeId = (int) $created->json('data.id');

        // Partial update violating max >= min with existing min_weight_g -> 422
        $this->patchJson("/api/v1/admin/size-grades/{$gradeId}", [
            'max_weight_g' => 250,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['max_weight_g']);

        // Valid update + toggle off
        $this->patchJson("/api/v1/admin/size-grades/{$gradeId}", [
            'max_weight_g' => 700,
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.max_weight_g', 700)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/admin/size-grades')->assertOk();
        $this->patchJson('/api/v1/admin/size-grades/abc', ['name' => 'x'])->assertNotFound();

        $this->assertNotNull(SizeGrade::query()->find($gradeId));
    }
}
