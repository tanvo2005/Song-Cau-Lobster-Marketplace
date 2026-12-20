<?php

declare(strict_types=1);

namespace App\Services\Verification;

use App\Data\Audit\AuditLogEntry;
use App\Data\Verification\ListAdminVerificationFilterData;
use App\Data\Verification\ReviewVerificationData;
use App\Data\Verification\SubmitVerificationData;
use App\Data\Verification\VerificationFileDownloadData;
use App\Data\Verification\VerificationOverviewData;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\VerificationRequestStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationRequest;
use App\Services\Audit\AuditLogService;
use App\Support\TransactionRunner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class VerificationService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    public function getFarmerOverview(User $user, int $perPage): VerificationOverviewData
    {
        $farm = Farm::query()
            ->where('owner_user_id', $user->id)
            ->first();

        if (! $farm instanceof Farm) {
            throw new BusinessConflictException(__('verification.farm_required'));
        }

        $history = VerificationRequest::query()
            ->with('documents')
            ->where('farm_id', $farm->id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        if ($history->currentPage() === 1) {
            $firstItem = $history->items()[0] ?? null;
            $latestRequest = $firstItem instanceof VerificationRequest ? $firstItem : null;
        } else {
            $latestRequest = VerificationRequest::query()
                ->with('documents')
                ->where('farm_id', $farm->id)
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first();
        }

        return new VerificationOverviewData(
            farm: $farm,
            latestRequest: $latestRequest,
            history: $history,
        );
    }

    public function submitVerification(User $user, SubmitVerificationData $data): VerificationRequest
    {
        $disk = (string) config('uploads.verification.disk', 'private');
        /** @var list<string> $writtenPaths */
        $writtenPaths = [];

        // S4-H (ADR-0006 §15): tra cứu farm_id bằng đọc thường ngoài transaction để tránh gap lock trên UK owner_user_id khi chưa có hộ.
        $farmId = Farm::query()
            ->where('owner_user_id', $user->id)
            ->value('id');

        if ($farmId === null) {
            throw new BusinessConflictException(__('verification.farm_required'));
        }

        try {
            return $this->transactionRunner->run(function () use ($user, $farmId, $data, $disk, &$writtenPaths): VerificationRequest {
                $farm = Farm::query()
                    ->whereKey((int) $farmId)
                    ->where('owner_user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (! $farm instanceof Farm) {
                    throw new BusinessConflictException(__('verification.farm_required'));
                }

                if ($farm->verification_status === FarmVerificationStatus::Pending) {
                    throw new BusinessConflictException(__('verification.already_pending'));
                }

                if ($farm->verification_status === FarmVerificationStatus::Verified) {
                    throw new BusinessConflictException(__('verification.already_verified'));
                }

                $previousStatus = $farm->verification_status;
                $now = now();

                $request = new VerificationRequest([
                    'submitted_at' => $now,
                ]);
                $request->farm_id = $farm->id;
                $request->status = VerificationRequestStatus::Pending;
                $request->save();

                $docTypes = [];

                foreach ($data->documents as $uploaded) {
                    $realPath = $uploaded->file->getRealPath();
                    $contents = $realPath !== false ? file_get_contents($realPath) : false;

                    if ($contents === false) {
                        throw new RuntimeException('Unable to read uploaded verification file.');
                    }

                    $storagePath = sprintf(
                        'verification/%d/%d/%s.%s',
                        $farm->id,
                        $request->id,
                        Str::uuid()->toString(),
                        $uploaded->extension
                    );

                    $stored = Storage::disk($disk)->put($storagePath, $contents);
                    if (! $stored) {
                        throw new RuntimeException('Unable to store verification document on private disk.');
                    }

                    $writtenPaths[] = $storagePath;
                    $docTypes[] = $uploaded->docType->value;

                    VerificationDocument::query()->create([
                        'request_id' => $request->id,
                        'doc_type' => $uploaded->docType->value,
                        'storage_disk' => $disk,
                        'storage_path' => $storagePath,
                        'original_name' => $uploaded->sanitizedOriginalName,
                        'mime_type' => $uploaded->detectedMimeType,
                        'size_bytes' => strlen($contents),
                        'created_at' => $now,
                    ]);
                }

                $farm->verification_status = FarmVerificationStatus::Pending;
                $farm->verified_at = null;
                $farm->save();

                $this->auditLogService->record(new AuditLogEntry(
                    action: AuditAction::FarmVerificationSubmit,
                    entityType: AuditEntityType::VerificationRequest,
                    entityId: $request->id,
                    actorUserId: $user->id,
                    oldValues: [
                        'farm_verification_status' => $previousStatus->value,
                    ],
                    newValues: [
                        'farm_id' => $farm->id,
                        'farm_verification_status' => FarmVerificationStatus::Pending->value,
                        'document_count' => count($data->documents),
                        'doc_types' => $docTypes,
                    ],
                    ipAddress: $data->ipAddress,
                ));

                return $request->load('documents');
            }, 'verification.submit');
        } catch (UniqueConstraintViolationException) {
            $this->cleanupWrittenFiles($disk, $writtenPaths);

            throw new BusinessConflictException(__('verification.already_pending'));
        } catch (Throwable $exception) {
            $this->cleanupWrittenFiles($disk, $writtenPaths);

            throw $exception;
        }
    }

    /**
     * @return LengthAwarePaginator<int, VerificationRequest>
     */
    public function listForAdmin(ListAdminVerificationFilterData $filter): LengthAwarePaginator
    {
        $query = VerificationRequest::query()
            ->with(['farm.area', 'documents', 'reviewer']);

        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }

        return $query
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate($filter->perPage);
    }

    public function getForAdmin(VerificationRequest $verificationRequest): VerificationRequest
    {
        return $verificationRequest->loadMissing(['farm.area', 'documents', 'reviewer']);
    }

    public function approveRequest(
        User $admin,
        VerificationRequest $verificationRequest,
        ReviewVerificationData $data,
    ): VerificationRequest {
        $farmId = (int) $verificationRequest->farm_id;

        return $this->transactionRunner->run(function () use ($admin, $verificationRequest, $farmId, $data): VerificationRequest {
            // S4-H: thống nhất thứ tự khóa farms PK -> verification_requests PK (khớp chiều với submitVerification).
            $farm = Farm::query()
                ->whereKey($farmId)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRequest = VerificationRequest::query()
                ->whereKey($verificationRequest->id)
                ->where('farm_id', $farm->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== VerificationRequestStatus::Pending) {
                throw new BusinessConflictException(__('verification.not_pending'));
            }

            $previousFarmStatus = $farm->verification_status->value;
            $now = now();

            $lockedRequest->status = VerificationRequestStatus::Approved;
            $lockedRequest->reviewed_by = $admin->id;
            $lockedRequest->reviewed_at = $now;
            $lockedRequest->review_note = $data->reviewNote;
            $lockedRequest->save();

            $farm->verification_status = FarmVerificationStatus::Verified;
            $farm->verified_at = $now;
            $farm->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::FarmVerificationApprove,
                entityType: AuditEntityType::VerificationRequest,
                entityId: $lockedRequest->id,
                actorUserId: $admin->id,
                oldValues: [
                    'status' => VerificationRequestStatus::Pending->value,
                    'farm_verification_status' => $previousFarmStatus,
                ],
                newValues: [
                    'status' => VerificationRequestStatus::Approved->value,
                    'farm_id' => $farm->id,
                    'farm_verification_status' => FarmVerificationStatus::Verified->value,
                    'review_note' => $data->reviewNote,
                ],
                ipAddress: $data->ipAddress,
            ));

            return $lockedRequest->refresh()->load(['farm.area', 'documents', 'reviewer']);
        }, 'verification.approve');
    }

    public function rejectRequest(
        User $admin,
        VerificationRequest $verificationRequest,
        ReviewVerificationData $data,
    ): VerificationRequest {
        $farmId = (int) $verificationRequest->farm_id;

        return $this->transactionRunner->run(function () use ($admin, $verificationRequest, $farmId, $data): VerificationRequest {
            // S4-H: thống nhất thứ tự khóa farms PK -> verification_requests PK (khớp chiều với submitVerification).
            $farm = Farm::query()
                ->whereKey($farmId)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedRequest = VerificationRequest::query()
                ->whereKey($verificationRequest->id)
                ->where('farm_id', $farm->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== VerificationRequestStatus::Pending) {
                throw new BusinessConflictException(__('verification.not_pending'));
            }

            $previousFarmStatus = $farm->verification_status->value;
            $now = now();

            $lockedRequest->status = VerificationRequestStatus::Rejected;
            $lockedRequest->reviewed_by = $admin->id;
            $lockedRequest->reviewed_at = $now;
            $lockedRequest->review_note = $data->reviewNote;
            $lockedRequest->save();

            $farm->verification_status = FarmVerificationStatus::Rejected;
            $farm->verified_at = null;
            $farm->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::FarmVerificationReject,
                entityType: AuditEntityType::VerificationRequest,
                entityId: $lockedRequest->id,
                actorUserId: $admin->id,
                oldValues: [
                    'status' => VerificationRequestStatus::Pending->value,
                    'farm_verification_status' => $previousFarmStatus,
                ],
                newValues: [
                    'status' => VerificationRequestStatus::Rejected->value,
                    'farm_id' => $farm->id,
                    'farm_verification_status' => FarmVerificationStatus::Rejected->value,
                    'review_note' => $data->reviewNote,
                ],
                ipAddress: $data->ipAddress,
            ));

            return $lockedRequest->refresh()->load(['farm.area', 'documents', 'reviewer']);
        }, 'verification.reject');
    }

    public function prepareDownload(
        User $actor,
        VerificationDocument $document,
        ?string $ipAddress,
    ): VerificationFileDownloadData {
        $disk = $document->storage_disk;

        if (! Storage::disk($disk)->exists($document->storage_path)) {
            throw new ResourceNotFoundException(__('verification.document_missing'));
        }

        if ($actor->hasRole(RoleCode::Admin)) {
            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::FarmVerificationDocumentView,
                entityType: AuditEntityType::VerificationDocument,
                entityId: $document->id,
                actorUserId: $actor->id,
                newValues: [
                    'request_id' => $document->request_id,
                    'doc_type' => $document->doc_type->value,
                ],
                ipAddress: $ipAddress,
            ));
        }

        $safeName = self::sanitizeOriginalName(
            $document->original_name ?? 'verification-document',
            pathinfo($document->storage_path, PATHINFO_EXTENSION) ?: 'bin'
        );

        return new VerificationFileDownloadData(
            disk: $disk,
            storagePath: $document->storage_path,
            downloadFileName: $safeName,
            mimeType: $document->mime_type ?? 'application/octet-stream',
        );
    }

    public static function sanitizeOriginalName(string $originalName, string $fallbackExtension): string
    {
        $normalized = str_replace('\\', '/', $originalName);
        $base = basename($normalized);
        $cleaned = preg_replace('/[\x00-\x1F\x7F"\/\\\\;]+/', '', $base);
        $trimmed = trim(is_string($cleaned) ? $cleaned : '');

        if ($trimmed === '' || $trimmed === '.' || $trimmed === '..') {
            return 'document.'.$fallbackExtension;
        }

        return mb_substr($trimmed, 0, 255);
    }

    /**
     * @param  list<string>  $paths
     */
    private function cleanupWrittenFiles(string $disk, array $paths): void
    {
        if ($paths === []) {
            return;
        }

        Storage::disk($disk)->delete($paths);
    }
}
