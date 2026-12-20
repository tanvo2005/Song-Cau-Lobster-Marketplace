<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Area;
use App\Models\LobsterSpecies;
use App\Models\SizeGrade;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final class AdminCatalogService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @return Collection<int, Area>
     */
    public function listAreas(?bool $isActive = null): Collection
    {
        $query = Area::query()->orderBy('sort_order')->orderBy('id');
        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createArea(User $admin, array $data, ?string $ip = null): Area
    {
        /** @var Area $area */
        $area = $this->transactionRunner->run(function () use ($admin, $data, $ip): Area {
            $area = Area::query()->create([
                'parent_id' => $data['parent_id'] ?? null,
                'code' => $data['code'],
                'name' => $data['name'],
                'level' => $data['level'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogCreate,
                entityType: AuditEntityType::Area,
                entityId: $area->id,
                actorUserId: $admin->id,
                newValues: ['code' => $area->code, 'is_active' => $area->is_active],
                ipAddress: $ip,
            ));

            return $area;
        }, 'admin.catalog.area.create');

        return $area;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateArea(User $admin, string $rawId, array $data, ?string $ip = null): Area
    {
        $id = $this->parsePositiveIdOrFail($rawId);

        /** @var Area $updated */
        $updated = $this->transactionRunner->run(function () use ($admin, $id, $data, $ip): Area {
            $area = Area::query()->whereKey($id)->lockForUpdate()->first();
            if (! $area instanceof Area) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if (array_key_exists('parent_id', $data) && $data['parent_id'] !== null && (int) $data['parent_id'] === $area->id) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Khu vực cha không thể trỏ vào chính khu vực này.'],
                ]);
            }

            $old = ['code' => $area->code, 'is_active' => $area->is_active];
            $area->fill($data);
            $area->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogUpdate,
                entityType: AuditEntityType::Area,
                entityId: $area->id,
                actorUserId: $admin->id,
                oldValues: $old,
                newValues: ['code' => $area->code, 'is_active' => $area->is_active],
                ipAddress: $ip,
            ));

            return $area;
        }, 'admin.catalog.area.update');

        return $updated;
    }

    /**
     * @return Collection<int, LobsterSpecies>
     */
    public function listSpecies(?bool $isActive = null): Collection
    {
        $query = LobsterSpecies::query()->orderBy('sort_order')->orderBy('id');
        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSpecies(User $admin, array $data, ?string $ip = null): LobsterSpecies
    {
        /** @var LobsterSpecies $species */
        $species = $this->transactionRunner->run(function () use ($admin, $data, $ip): LobsterSpecies {
            $species = LobsterSpecies::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'scientific_name' => $data['scientific_name'] ?? null,
                'description' => $data['description'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogCreate,
                entityType: AuditEntityType::LobsterSpecies,
                entityId: $species->id,
                actorUserId: $admin->id,
                newValues: ['code' => $species->code, 'is_active' => $species->is_active],
                ipAddress: $ip,
            ));

            return $species;
        }, 'admin.catalog.species.create');

        return $species;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSpecies(User $admin, string $rawId, array $data, ?string $ip = null): LobsterSpecies
    {
        $id = $this->parsePositiveIdOrFail($rawId);

        /** @var LobsterSpecies $updated */
        $updated = $this->transactionRunner->run(function () use ($admin, $id, $data, $ip): LobsterSpecies {
            $species = LobsterSpecies::query()->whereKey($id)->lockForUpdate()->first();
            if (! $species instanceof LobsterSpecies) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $old = ['code' => $species->code, 'is_active' => $species->is_active];
            $species->fill($data);
            $species->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogUpdate,
                entityType: AuditEntityType::LobsterSpecies,
                entityId: $species->id,
                actorUserId: $admin->id,
                oldValues: $old,
                newValues: ['code' => $species->code, 'is_active' => $species->is_active],
                ipAddress: $ip,
            ));

            return $species;
        }, 'admin.catalog.species.update');

        return $updated;
    }

    /**
     * @return Collection<int, SizeGrade>
     */
    public function listSizeGrades(?bool $isActive = null): Collection
    {
        $query = SizeGrade::query()->orderBy('sort_order')->orderBy('id');
        if ($isActive !== null) {
            $query->where('is_active', $isActive);
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSizeGrade(User $admin, array $data, ?string $ip = null): SizeGrade
    {
        $this->assertWeightRange($data['min_weight_g'] ?? null, $data['max_weight_g'] ?? null);

        /** @var SizeGrade $grade */
        $grade = $this->transactionRunner->run(function () use ($admin, $data, $ip): SizeGrade {
            $grade = SizeGrade::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'min_weight_g' => $data['min_weight_g'] ?? null,
                'max_weight_g' => $data['max_weight_g'] ?? null,
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]);

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogCreate,
                entityType: AuditEntityType::SizeGrade,
                entityId: $grade->id,
                actorUserId: $admin->id,
                newValues: ['code' => $grade->code, 'is_active' => $grade->is_active],
                ipAddress: $ip,
            ));

            return $grade;
        }, 'admin.catalog.size_grade.create');

        return $grade;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateSizeGrade(User $admin, string $rawId, array $data, ?string $ip = null): SizeGrade
    {
        $id = $this->parsePositiveIdOrFail($rawId);

        /** @var SizeGrade $updated */
        $updated = $this->transactionRunner->run(function () use ($admin, $id, $data, $ip): SizeGrade {
            $grade = SizeGrade::query()->whereKey($id)->lockForUpdate()->first();
            if (! $grade instanceof SizeGrade) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $nextMin = array_key_exists('min_weight_g', $data) ? $data['min_weight_g'] : $grade->min_weight_g;
            $nextMax = array_key_exists('max_weight_g', $data) ? $data['max_weight_g'] : $grade->max_weight_g;
            $this->assertWeightRange($nextMin, $nextMax);

            $old = ['code' => $grade->code, 'is_active' => $grade->is_active];
            $grade->fill($data);
            $grade->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::CatalogUpdate,
                entityType: AuditEntityType::SizeGrade,
                entityId: $grade->id,
                actorUserId: $admin->id,
                oldValues: $old,
                newValues: ['code' => $grade->code, 'is_active' => $grade->is_active],
                ipAddress: $ip,
            ));

            return $grade;
        }, 'admin.catalog.size_grade.update');

        return $updated;
    }

    private function assertWeightRange(mixed $min, mixed $max): void
    {
        if ($min !== null && $max !== null && (int) $max < (int) $min) {
            throw ValidationException::withMessages([
                'max_weight_g' => ['Khối lượng tối đa phải lớn hơn hoặc bằng khối lượng tối thiểu.'],
            ]);
        }
    }

    private function parsePositiveIdOrFail(string $raw): int
    {
        if (preg_match('/^[1-9]\d*$/', $raw) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }
        $val = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($val === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return (int) $val;
    }
}
