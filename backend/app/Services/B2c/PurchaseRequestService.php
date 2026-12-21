<?php

declare(strict_types=1);

namespace App\Services\B2c;

use App\Data\Audit\AuditLogEntry;
use App\Enums\AuditAction;
use App\Enums\AuditEntityType;
use App\Enums\PurchaseRequestStatus;
use App\Enums\RoleCode;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\Farm;
use App\Models\PurchaseRequest;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Notification\NotificationService;
use App\Support\DecimalQuantity;
use App\Support\TransactionRunner;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class PurchaseRequestService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly TransactionRunner $transactionRunner,
    ) {}

    /**
     * @param  array{
     *     listing_id: int,
     *     quantity_kg: string,
     *     contact_name: string,
     *     contact_phone: string,
     *     note: ?string
     * }  $data
     */
    public function create(User $customer, array $data, ?string $ip = null): PurchaseRequest
    {
        $qty = DecimalQuantity::normalize($data['quantity_kg']);

        /** @var PurchaseRequest $created */
        $created = $this->transactionRunner->run(function () use ($customer, $data, $qty, $ip): PurchaseRequest {
            $listing = SupplyListing::query()
                ->whereKey($data['listing_id'])
                ->lockForUpdate()
                ->first();

            if (! $listing instanceof SupplyListing) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            $farm = Farm::query()->whereKey($listing->farm_id)->first();
            if (! $farm instanceof Farm) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if ($listing->status !== SupplyListingStatus::Open) {
                throw new BusinessConflictException((string) __('b2c.listing_not_open'));
            }

            $pr = $this->persistWithUniqueCode(static function (string $code) use ($customer, $listing, $farm, $data, $qty): PurchaseRequest {
                $record = new PurchaseRequest;
                $record->code = $code;
                $record->customer_id = $customer->id;
                $record->listing_id = $listing->id;
                $record->seller_farm_id = $farm->id;
                $record->quantity_kg = $qty;
                $record->contact_name = $data['contact_name'];
                $record->contact_phone = $data['contact_phone'];
                $record->note = $data['note'];
                $record->status = PurchaseRequestStatus::New;
                $record->save();

                return $record;
            });

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::PurchaseRequestCreate,
                entityType: AuditEntityType::PurchaseRequest,
                entityId: $pr->id,
                actorUserId: $customer->id,
                newValues: ['status' => PurchaseRequestStatus::New->value, 'listing_id' => $listing->id],
                ipAddress: $ip,
            ));

            return $pr;
        }, 'b2c.purchase_request.create');

        $loaded = $this->loadRelations($created);
        $farmOwnerId = Farm::withTrashed()->whereKey($loaded->seller_farm_id)->value('owner_user_id');
        if ($farmOwnerId !== null) {
            NotificationService::sendAfterCommit(
                userId: (int) $farmOwnerId,
                type: 'b2c.purchase_request.created',
                title: 'Yêu cầu mua hàng B2C mới',
                body: sprintf(
                    'Khách hàng %s vừa gửi yêu cầu mua %s (%s kg).',
                    $loaded->contact_name,
                    $loaded->code,
                    DecimalQuantity::formatVietnamese((string) $loaded->quantity_kg),
                ),
                actionUrl: '/ho-nuoi/yeu-cau-mua',
                meta: ['purchase_request_id' => $loaded->id, 'code' => $loaded->code],
            );
        }

        return $loaded;
    }

    /**
     * @param  array{status: ?string, per_page: int}  $filters
     * @return LengthAwarePaginator<int, PurchaseRequest>
     */
    public function listForUser(User $user, array $filters): LengthAwarePaginator
    {
        $query = PurchaseRequest::query()->with($this->defaultRelations());

        if ($user->hasRole(RoleCode::Customer)) {
            $query->where('customer_id', $user->id);
        } else {
            $farmId = Farm::query()->where('owner_user_id', $user->id)->value('id');
            if ($farmId === null) {
                return new LengthAwarePaginator([], 0, $filters['per_page'], 1);
            }
            $query->where('seller_farm_id', (int) $farmId);
        }

        if ($filters['status'] !== null) {
            $query->where('status', $filters['status']);
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($filters['per_page']);
    }

    public function findForUserOrFail(User $user, string $rawId): PurchaseRequest
    {
        $id = $this->parsePositiveIdOrFail($rawId);
        $query = PurchaseRequest::query()
            ->whereKey($id)
            ->with($this->defaultRelations());

        if ($user->hasRole(RoleCode::Customer)) {
            $query->where('customer_id', $user->id);
        } else {
            $farmId = Farm::query()->where('owner_user_id', $user->id)->value('id');
            if ($farmId === null) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }
            $query->where('seller_farm_id', (int) $farmId);
        }

        $pr = $query->first();
        if (! $pr instanceof PurchaseRequest) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $pr;
    }

    public function cancelByCustomer(User $customer, string $rawId, ?string $ip = null): PurchaseRequest
    {
        $id = $this->parsePositiveIdOrFail($rawId);

        /** @var PurchaseRequest $updated */
        $updated = $this->transactionRunner->run(function () use ($customer, $id, $ip): PurchaseRequest {
            $pr = PurchaseRequest::query()->whereKey($id)->lockForUpdate()->first();
            if (! $pr instanceof PurchaseRequest || $pr->customer_id !== $customer->id) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if (! in_array($pr->status, [PurchaseRequestStatus::New, PurchaseRequestStatus::Viewed], true)) {
                throw new BusinessConflictException((string) __('b2c.cannot_cancel'));
            }

            $old = $pr->status->value;
            $pr->status = PurchaseRequestStatus::Cancelled;
            $pr->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::PurchaseRequestCancel,
                entityType: AuditEntityType::PurchaseRequest,
                entityId: $pr->id,
                actorUserId: $customer->id,
                oldValues: ['status' => $old],
                newValues: ['status' => PurchaseRequestStatus::Cancelled->value],
                ipAddress: $ip,
            ));

            return $pr;
        }, 'b2c.purchase_request.cancel');

        return $this->loadRelations($updated);
    }

    public function markViewedByFarmer(User $farmer, string $rawId): PurchaseRequest
    {
        $id = $this->parsePositiveIdOrFail($rawId);
        $farmId = Farm::query()->where('owner_user_id', $farmer->id)->value('id');
        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        /** @var PurchaseRequest $updated */
        $updated = $this->transactionRunner->run(function () use ($id, $farmId): PurchaseRequest {
            $pr = PurchaseRequest::query()->whereKey($id)->lockForUpdate()->first();
            if (! $pr instanceof PurchaseRequest || $pr->seller_farm_id !== (int) $farmId) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if ($pr->status === PurchaseRequestStatus::Viewed) {
                return $pr;
            }
            if ($pr->status !== PurchaseRequestStatus::New) {
                throw new BusinessConflictException((string) __('b2c.cannot_transition'));
            }

            $pr->status = PurchaseRequestStatus::Viewed;
            $pr->save();

            return $pr;
        }, 'b2c.purchase_request.view');

        return $this->loadRelations($updated);
    }

    public function respondByFarmer(User $farmer, string $rawId, string $responseNote, ?string $ip = null): PurchaseRequest
    {
        $id = $this->parsePositiveIdOrFail($rawId);
        $farmId = Farm::query()->where('owner_user_id', $farmer->id)->value('id');
        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        /** @var PurchaseRequest $updated */
        $updated = $this->transactionRunner->run(function () use ($farmer, $id, $farmId, $responseNote, $ip): PurchaseRequest {
            $pr = PurchaseRequest::query()->whereKey($id)->lockForUpdate()->first();
            if (! $pr instanceof PurchaseRequest || $pr->seller_farm_id !== (int) $farmId) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if (! in_array($pr->status, [PurchaseRequestStatus::New, PurchaseRequestStatus::Viewed, PurchaseRequestStatus::Responded], true)) {
                throw new BusinessConflictException((string) __('b2c.cannot_transition'));
            }

            $old = $pr->status->value;
            $pr->status = PurchaseRequestStatus::Responded;
            $pr->response_note = $responseNote;
            $pr->responded_by = $farmer->id;
            $pr->responded_at = Carbon::now();
            $pr->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::PurchaseRequestRespond,
                entityType: AuditEntityType::PurchaseRequest,
                entityId: $pr->id,
                actorUserId: $farmer->id,
                oldValues: ['status' => $old],
                newValues: ['status' => PurchaseRequestStatus::Responded->value],
                ipAddress: $ip,
            ));

            return $pr;
        }, 'b2c.purchase_request.respond');

        $loaded = $this->loadRelations($updated);
        NotificationService::sendAfterCommit(
            userId: $loaded->customer_id,
            type: 'b2c.purchase_request.responded',
            title: 'Hộ nuôi đã phản hồi yêu cầu mua hàng',
            body: sprintf('Yêu cầu mua %s đã nhận phản hồi mới từ hộ nuôi.', $loaded->code),
            actionUrl: '/khach-hang/yeu-cau-mua',
            meta: ['purchase_request_id' => $loaded->id, 'code' => $loaded->code],
        );

        return $loaded;
    }

    public function closeByFarmer(User $farmer, string $rawId, ?string $responseNote = null, ?string $ip = null): PurchaseRequest
    {
        $id = $this->parsePositiveIdOrFail($rawId);
        $farmId = Farm::query()->where('owner_user_id', $farmer->id)->value('id');
        if ($farmId === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        /** @var PurchaseRequest $updated */
        $updated = $this->transactionRunner->run(function () use ($farmer, $id, $farmId, $responseNote, $ip): PurchaseRequest {
            $pr = PurchaseRequest::query()->whereKey($id)->lockForUpdate()->first();
            if (! $pr instanceof PurchaseRequest || $pr->seller_farm_id !== (int) $farmId) {
                throw new ResourceNotFoundException((string) __('validation.not_found'));
            }

            if (! in_array($pr->status, [PurchaseRequestStatus::New, PurchaseRequestStatus::Viewed, PurchaseRequestStatus::Responded], true)) {
                throw new BusinessConflictException((string) __('b2c.cannot_transition'));
            }

            $old = $pr->status->value;
            $pr->status = PurchaseRequestStatus::Closed;
            if ($responseNote !== null) {
                $pr->response_note = $responseNote;
                $pr->responded_by = $farmer->id;
                $pr->responded_at = Carbon::now();
            }
            $pr->save();

            $this->auditLogService->record(new AuditLogEntry(
                action: AuditAction::PurchaseRequestClose,
                entityType: AuditEntityType::PurchaseRequest,
                entityId: $pr->id,
                actorUserId: $farmer->id,
                oldValues: ['status' => $old],
                newValues: ['status' => PurchaseRequestStatus::Closed->value],
                ipAddress: $ip,
            ));

            return $pr;
        }, 'b2c.purchase_request.close');

        return $this->loadRelations($updated);
    }

    /**
     * @param  callable(string): PurchaseRequest  $callback
     */
    private function persistWithUniqueCode(callable $callback): PurchaseRequest
    {
        $datePrefix = Carbon::now()->format('Ymd');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = 'PRQ-'.$datePrefix.'-'.Str::upper(Str::random(6));
            try {
                return $callback($code);
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'uq_preq_code')) {
                    continue;
                }
                throw $e;
            }
        }

        throw new BusinessConflictException('Không thể sinh mã yêu cầu mua duy nhất, vui lòng thử lại.');
    }

    /**
     * @return list<string>
     */
    private function defaultRelations(): array
    {
        return [
            'listing.species:id,name',
            'listing.sizeGrade:id,name',
            'listing.area:id,name',
            'sellerFarm:id,name,verification_status',
        ];
    }

    private function loadRelations(PurchaseRequest $pr): PurchaseRequest
    {
        return $pr->load($this->defaultRelations());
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
