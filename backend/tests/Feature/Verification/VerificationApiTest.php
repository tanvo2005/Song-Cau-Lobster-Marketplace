<?php

declare(strict_types=1);

namespace Tests\Feature\Verification;

use App\Enums\AuditAction;
use App\Enums\FarmVerificationStatus;
use App\Enums\RoleCode;
use App\Enums\UserStatus;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\Farm;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class VerificationApiTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFICATION_STATUS_ENDPOINT = '/api/v1/farmer/verification';

    private const VERIFICATION_SUBMIT_ENDPOINT = '/api/v1/farmer/verification-requests';

    private const VALID_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a8b8AAAAASUVORK5CYII=';

    private const VALID_JPG_BASE64 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';

    private const VALID_PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    public function test_farmer_without_farm_receives_409_on_view_and_submit(): void
    {
        Storage::fake('private');

        $farmer = $this->createUser(RoleCode::Farmer, 'verif-no-farm@example.test');
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->getJson(self::VERIFICATION_STATUS_ENDPOINT)
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                'documents' => [$this->validPngFile('cccd.png')],
                'doc_types' => ['id_card'],
            ])
            ->assertConflict()
            ->assertJsonStructure(['message']);
    }

    /**
     * US07, FR10, FR12, NFR05, AC18: Gửi 3 tệp hợp lệ (PNG, JPG, PDF) lưu trên disk private với tên UUID, ghi audit_logs và ẩn storage_path.
     */
    public function test_farmer_can_submit_verification_with_valid_files_stored_privately_and_audited(): void
    {
        Storage::fake('private');
        Storage::fake('public');

        [$farmer, $farm] = $this->createFarmerWithFarm('verif-submit@example.test');
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
            'documents' => [
                $this->validPngFile('../cccd_truoc.png'),
                $this->validJpgFile('anh_be.jpg'),
                $this->validPdfFile('giay_phep.pdf'),
            ],
            'doc_types' => ['id_card', 'raft_photo', 'license'],
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'farm_id',
                    'status',
                    'submitted_at',
                    'reviewed_at',
                    'review_note',
                    'documents' => [
                        '*' => [
                            'id',
                            'doc_type',
                            'original_name',
                            'mime_type',
                            'size_bytes',
                            'download_url',
                            'created_at',
                        ],
                    ],
                ],
                'message',
            ])
            ->assertJsonPath('data.farm_id', $farm->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonCount(3, 'data.documents')
            ->assertJsonMissingPath('data.documents.0.storage_path')
            ->assertJsonMissingPath('data.documents.0.storage_disk');

        $requestId = (int) $response->json('data.id');
        $docsJson = $response->json('data.documents');

        $this->assertSame('cccd_truoc.png', $docsJson[0]['original_name']);
        $this->assertStringNotContainsString('..', (string) $docsJson[0]['original_name']);
        $this->assertSame('image/png', $docsJson[0]['mime_type']);
        $this->assertSame('image/jpeg', $docsJson[1]['mime_type']);
        $this->assertSame('application/pdf', $docsJson[2]['mime_type']);
        $this->assertSame(
            '/api/v1/verification-documents/'.$docsJson[0]['id'].'/download',
            $docsJson[0]['download_url']
        );

        $this->assertSame('pending', DB::table('farms')->where('id', $farm->id)->value('verification_status'));

        $storedDocs = DB::table('verification_documents')
            ->where('request_id', $requestId)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $storedDocs);
        foreach ($storedDocs as $doc) {
            $this->assertSame('private', $doc->storage_disk);
            $this->assertStringStartsWith(sprintf('verification/%d/%d/', $farm->id, $requestId), $doc->storage_path);
            $this->assertStringNotContainsString('cccd_truoc', $doc->storage_path);
            $this->assertStringNotContainsString('anh_be', $doc->storage_path);
            $this->assertStringNotContainsString('giay_phep', $doc->storage_path);
            Storage::disk('private')->assertExists($doc->storage_path);
        }

        $this->assertSame([], Storage::disk('public')->allFiles());

        $auditRow = DB::table('audit_logs')
            ->where('action', AuditAction::FarmVerificationSubmit->value)
            ->where('entity_id', $requestId)
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertSame($farmer->id, (int) $auditRow->actor_user_id);
        $this->assertSame('verification_request', $auditRow->entity_type);
        $this->assertStringNotContainsString('storage_path', (string) $auditRow->new_values);
        $this->assertStringNotContainsString('storage_disk', (string) $auditRow->new_values);
    }

    public function test_rejected_farm_can_resubmit_verification_successfully(): void
    {
        Storage::fake('private');

        [$farmer, $farm] = $this->createFarmerWithFarm(
            'verif-resubmit@example.test',
            FarmVerificationStatus::Rejected
        );
        $this->insertVerificationRequest($farm->id, 'rejected', 'Thiếu ảnh mặt sau CCCD');
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                'documents' => [$this->validPngFile('cccd_moi.png')],
                'doc_types' => ['id_card'],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertSame('pending', DB::table('farms')->where('id', $farm->id)->value('verification_status'));
        $this->assertSame(2, DB::table('verification_requests')->where('farm_id', $farm->id)->count());
    }

    #[DataProvider('blockedFarmVerificationStatusProvider')]
    public function test_submit_returns_409_when_farm_is_pending_or_verified(FarmVerificationStatus $status): void
    {
        Storage::fake('private');

        [$farmer, $farm] = $this->createFarmerWithFarm($status->value.'-verif@example.test', $status);
        if ($status === FarmVerificationStatus::Pending) {
            $this->insertVerificationRequest($farm->id, 'pending');
        }
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                'documents' => [$this->validPngFile('cccd.png')],
                'doc_types' => ['id_card'],
            ])
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    /**
     * @return array<string, array{0: FarmVerificationStatus}>
     */
    public static function blockedFarmVerificationStatusProvider(): array
    {
        return [
            'already pending' => [FarmVerificationStatus::Pending],
            'already verified' => [FarmVerificationStatus::Verified],
        ];
    }

    /**
     * @param  callable(): array<string, mixed>  $payloadFactory
     */
    #[DataProvider('invalidSubmitPayloadProvider')]
    public function test_submit_rejects_invalid_or_spoofed_files_with_422_without_accept_header(
        callable $payloadFactory,
        string $expectedErrorPrefix,
    ): void {
        Storage::fake('private');

        [$farmer] = $this->createFarmerWithFarm('verif-invalid@example.test');
        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, $payloadFactory());

        $response->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors']);

        $errorKeys = array_keys((array) $response->json('errors'));
        $matched = false;
        foreach ($errorKeys as $key) {
            if ($key === $expectedErrorPrefix || str_starts_with($key, $expectedErrorPrefix.'.')) {
                $matched = true;
                break;
            }
        }

        $this->assertTrue($matched, sprintf('Expected error key matching [%s], got: %s', $expectedErrorPrefix, implode(', ', $errorKeys)));
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    /**
     * @return array<string, array{0: callable(): array<string, mixed>, 1: string}>
     */
    public static function invalidSubmitPayloadProvider(): array
    {
        $png = static fn (string $name): UploadedFile => UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_PNG_BASE64, true)
        );

        return [
            'zero documents' => [
                static fn (): array => ['documents' => [], 'doc_types' => []],
                'documents',
            ],
            'more than 5 documents' => [
                static fn (): array => [
                    'documents' => [$png('1.png'), $png('2.png'), $png('3.png'), $png('4.png'), $png('5.png'), $png('6.png')],
                    'doc_types' => ['id_card', 'license', 'raft_photo', 'other', 'other', 'other'],
                ],
                'documents',
            ],
            'doc_types count mismatch' => [
                static fn (): array => [
                    'documents' => [$png('1.png'), $png('2.png')],
                    'doc_types' => ['id_card'],
                ],
                'doc_types',
            ],
            'invalid doc_type value' => [
                static fn (): array => [
                    'documents' => [$png('1.png')],
                    'doc_types' => ['passport'],
                ],
                'doc_types',
            ],
            'plain text disguised as jpg' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent('fake.jpg', 'not an image at all')],
                    'doc_types' => ['id_card'],
                ],
                'documents',
            ],
            'php script disguised as png' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent('shell.png', '<?php echo "hacked"; ?>')],
                    'doc_types' => ['id_card'],
                ],
                'documents',
            ],
            'svg disguised as jpg' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent('xss.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
                    'doc_types' => ['raft_photo'],
                ],
                'documents',
            ],
            'plain text disguised as pdf' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent('fake.pdf', 'plain text pretending to be pdf')],
                    'doc_types' => ['license'],
                ],
                'documents',
            ],
            'corrupt jpeg failing getimagesize' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent('corrupt.jpg', "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00not-a-valid-image-body")],
                    'doc_types' => ['raft_photo'],
                ],
                'documents',
            ],
            'oversized pdf exceeding 5MB' => [
                static fn (): array => [
                    'documents' => [UploadedFile::fake()->createWithContent(
                        'huge.pdf',
                        self::VALID_PDF_CONTENT.str_repeat('A', (5 * 1024 * 1024) + 1024)
                    )],
                    'doc_types' => ['license'],
                ],
                'documents',
            ],
        ];
    }

    public function test_submit_cleans_up_private_files_when_database_transaction_fails(): void
    {
        Storage::fake('private');

        [$farmer, $farm] = $this->createFarmerWithFarm('verif-rollback@example.test');
        $token = $this->issueToken($farmer);

        Event::listen(
            'eloquent.creating: '.AuditLog::class,
            static function (): never {
                throw new RuntimeException('Simulated DB failure during verification submit');
            }
        );

        $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                'documents' => [$this->validPngFile('cccd.png')],
                'doc_types' => ['id_card'],
            ])
            ->assertStatus(500);

        $this->assertSame(0, DB::table('verification_requests')->where('farm_id', $farm->id)->count());
        $this->assertSame('unsubmitted', DB::table('farms')->where('id', $farm->id)->value('verification_status'));
        $this->assertSame([], Storage::disk('private')->allFiles());
    }

    public function test_farmer_can_view_verification_status_latest_request_and_paginated_history_without_n_plus_one(): void
    {
        [$farmer, $farm] = $this->createFarmerWithFarm(
            'verif-history@example.test',
            FarmVerificationStatus::Pending
        );
        $token = $this->issueToken($farmer);

        $req1 = $this->insertVerificationRequest($farm->id, 'rejected', 'Ảnh mờ lần 1', now()->subDays(3));
        $req2 = $this->insertVerificationRequest($farm->id, 'rejected', 'Thiếu giấy phép lần 2', now()->subDays(2));
        $req3 = $this->insertVerificationRequest($farm->id, 'pending', null, now()->subDay());

        $this->insertVerificationDocument($req1, 'id_card', 'verification/1/1/a.png', 'a.png', 'image/png', 100);
        $this->insertVerificationDocument($req2, 'license', 'verification/1/2/b.pdf', 'b.pdf', 'application/pdf', 200);
        $this->insertVerificationDocument($req3, 'raft_photo', 'verification/1/3/c.jpg', 'c.jpg', 'image/jpeg', 300);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->withToken($token)
            ->getJson(self::VERIFICATION_STATUS_ENDPOINT.'?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonPath('data.latest_request.id', $req3)
            ->assertJsonPath('data.latest_request.documents.0.doc_type', 'raft_photo')
            ->assertJsonMissingPath('data.latest_request.documents.0.storage_path')
            ->assertJsonMissingPath('data.latest_request.documents.0.storage_disk')
            ->assertJsonPath('data.history.meta.total', 3)
            ->assertJsonPath('data.history.meta.per_page', 2)
            ->assertJsonCount(2, 'data.history.data');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([$req3, $req2], array_column($response->json('data.history.data'), 'id'));
        $this->assertSame('Thiếu giấy phép lần 2', $response->json('data.history.data.1.review_note'));

        $docQueries = array_filter(
            $queries,
            static fn (array $entry): bool => str_contains(strtolower($entry['query']), 'from `verification_documents`')
        );
        $this->assertLessThanOrEqual(2, count($docQueries));
    }

    public function test_get_verification_rejects_invalid_pagination_parameters_with_422(): void
    {
        [$farmer] = $this->createFarmerWithFarm('verif-bad-page@example.test');
        $token = $this->issueToken($farmer);

        $this->withToken($token)
            ->get(self::VERIFICATION_STATUS_ENDPOINT.'?per_page=101')
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['per_page']]);
    }

    public function test_owner_farmer_can_download_own_document_with_security_headers(): void
    {
        Storage::fake('private');

        [$farmer, $farm] = $this->createFarmerWithFarm('verif-dl-owner@example.test');
        $requestId = $this->insertVerificationRequest($farm->id, 'pending');
        $path = sprintf('verification/%d/%d/uuid-owner.pdf', $farm->id, $requestId);
        Storage::disk('private')->put($path, self::VALID_PDF_CONTENT);
        $docId = $this->insertVerificationDocument($requestId, 'license', $path, 'giay_phep.pdf', 'application/pdf', strlen(self::VALID_PDF_CONTENT));

        $token = $this->issueToken($farmer);

        $response = $this->withToken($token)
            ->get('/api/v1/verification-documents/'.$docId.'/download');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('giay_phep.pdf', $disposition);
        $this->assertSame(self::VALID_PDF_CONTENT, $response->streamedContent());

        // Chủ hộ tự tải tài liệu của mình không tạo nhiễu audit dành cho Admin
        $this->assertSame(
            0,
            DB::table('audit_logs')
                ->where('action', AuditAction::FarmVerificationDocumentView->value)
                ->count()
        );
    }

    public function test_admin_can_download_document_and_records_audit_log_without_storage_path(): void
    {
        Storage::fake('private');

        [, $farm] = $this->createFarmerWithFarm('verif-dl-farmer@example.test');
        $admin = $this->createUser(RoleCode::Admin, 'verif-dl-admin@example.test');
        $requestId = $this->insertVerificationRequest($farm->id, 'pending');
        $path = sprintf('verification/%d/%d/uuid-admin.png', $farm->id, $requestId);
        $pngBytes = (string) base64_decode(self::VALID_PNG_BASE64, true);
        Storage::disk('private')->put($path, $pngBytes);
        $docId = $this->insertVerificationDocument($requestId, 'id_card', $path, 'cccd.png', 'image/png', strlen($pngBytes));

        $adminToken = $this->issueToken($admin);

        $response = $this->withToken($adminToken)
            ->get('/api/v1/verification-documents/'.$docId.'/download');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($pngBytes, $response->streamedContent());

        $auditRow = DB::table('audit_logs')
            ->where('action', AuditAction::FarmVerificationDocumentView->value)
            ->where('entity_id', $docId)
            ->first();

        $this->assertNotNull($auditRow);
        $this->assertSame($admin->id, (int) $auditRow->actor_user_id);
        $this->assertSame('verification_document', $auditRow->entity_type);
        $this->assertStringNotContainsString($path, (string) $auditRow->new_values);
        $this->assertStringNotContainsString('storage_path', (string) $auditRow->new_values);
    }

    public function test_download_returns_404_when_document_or_physical_file_missing(): void
    {
        Storage::fake('private');

        [$farmer, $farm] = $this->createFarmerWithFarm('verif-dl-404@example.test');
        $requestId = $this->insertVerificationRequest($farm->id, 'pending');
        $docId = $this->insertVerificationDocument(
            $requestId,
            'id_card',
            'verification/1/1/missing-on-disk.png',
            'missing.png',
            'image/png',
            100
        );
        $token = $this->issueToken($farmer);

        $missingModel = $this->withToken($token)
            ->get('/api/v1/verification-documents/999999/download')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('The route', (string) $missingModel->json('message'));

        $this->withToken($token)
            ->get('/api/v1/verification-documents/'.$docId.'/download')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_idor_role_and_status_guards_block_unauthorized_access(): void
    {
        Storage::fake('private');

        [, $farmA] = $this->createFarmerWithFarm('verif-idor-a@example.test');
        [$farmerB] = $this->createFarmerWithFarm('verif-idor-b@example.test');
        $trader = $this->createUser(RoleCode::Trader, 'verif-trader@example.test');
        $customer = $this->createUser(RoleCode::Customer, 'verif-customer@example.test');
        $admin = $this->createUser(RoleCode::Admin, 'verif-admin-guard@example.test');

        $requestId = $this->insertVerificationRequest($farmA->id, 'pending');
        $path = sprintf('verification/%d/%d/secret.pdf', $farmA->id, $requestId);
        Storage::disk('private')->put($path, self::VALID_PDF_CONTENT);
        $docId = $this->insertVerificationDocument($requestId, 'license', $path, 'secret.pdf', 'application/pdf', strlen(self::VALID_PDF_CONTENT));
        $downloadUrl = '/api/v1/verification-documents/'.$docId.'/download';

        // Unauthenticated without Accept header -> 401 JSON
        $this->get(self::VERIFICATION_STATUS_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post(self::VERIFICATION_SUBMIT_ENDPOINT)->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get($downloadUrl)->assertUnauthorized()->assertJsonStructure(['message']);

        // Farmer B IDOR download -> 403
        Auth::forgetGuards();
        $this->withToken($this->issueToken($farmerB))->get($downloadUrl)->assertForbidden()->assertJsonStructure(['message']);

        // Trader & Customer blocked on all 3 endpoints -> 403
        foreach ([$trader, $customer] as $user) {
            $token = $this->issueToken($user);
            Auth::forgetGuards();
            $this->withToken($token)->getJson(self::VERIFICATION_STATUS_ENDPOINT)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->post(self::VERIFICATION_SUBMIT_ENDPOINT)->assertForbidden();
            Auth::forgetGuards();
            $this->withToken($token)->get($downloadUrl)->assertForbidden();
        }

        // Admin cannot access farmer-only verification endpoints -> 403
        $adminToken = $this->issueToken($admin);
        Auth::forgetGuards();
        $this->withToken($adminToken)->getJson(self::VERIFICATION_STATUS_ENDPOINT)->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($adminToken)->post(self::VERIFICATION_SUBMIT_ENDPOINT)->assertForbidden();

        // Locked Admin blocked from downloading -> 403
        $admin->status = UserStatus::Locked;
        $admin->save();
        Auth::forgetGuards();
        $this->withToken($adminToken)->get($downloadUrl)->assertForbidden();
    }

    public function test_verification_upload_rate_limit_returns_429_json(): void
    {
        Storage::fake('private');
        config(['uploads.verification.rate_limit_max_attempts' => 2]);

        [$farmer] = $this->createFarmerWithFarm('verif-ratelimit@example.test');
        $token = $this->issueToken($farmer);

        for ($i = 0; $i < 2; $i++) {
            $this->withToken($token)
                ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                    'documents' => [],
                    'doc_types' => [],
                ])
                ->assertUnprocessable();
        }

        $this->withToken($token)
            ->post(self::VERIFICATION_SUBMIT_ENDPOINT, [
                'documents' => [],
                'doc_types' => [],
            ])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }

    private function validPngFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_PNG_BASE64, true)
        );
    }

    private function validJpgFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::VALID_JPG_BASE64, true)
        );
    }

    private function validPdfFile(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::VALID_PDF_CONTENT);
    }

    private function insertVerificationRequest(
        int $farmId,
        string $status,
        ?string $reviewNote = null,
        mixed $submittedAt = null,
    ): int {
        $timestamp = $submittedAt ?? now();

        return (int) DB::table('verification_requests')->insertGetId([
            'farm_id' => $farmId,
            'status' => $status,
            'submitted_at' => $timestamp,
            'reviewed_by' => null,
            'reviewed_at' => $status === 'pending' ? null : $timestamp,
            'review_note' => $reviewNote,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    private function insertVerificationDocument(
        int $requestId,
        string $docType,
        string $storagePath,
        string $originalName,
        string $mimeType,
        int $sizeBytes,
    ): int {
        return (int) DB::table('verification_documents')->insertGetId([
            'request_id' => $requestId,
            'doc_type' => $docType,
            'storage_disk' => 'private',
            'storage_path' => $storagePath,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'size_bytes' => $sizeBytes,
            'created_at' => now(),
        ]);
    }

    /**
     * @return array{0: User, 1: Farm}
     */
    private function createFarmerWithFarm(
        string $email,
        FarmVerificationStatus $status = FarmVerificationStatus::Unsubmitted,
    ): array {
        $this->seed(CatalogSeeder::class);
        $areaId = (int) Area::query()->where('code', 'PHUONG_XUAN_DAI')->value('id');

        $farmer = $this->createUser(RoleCode::Farmer, $email);

        $farm = new Farm([
            'name' => 'Hộ nuôi '.$email,
            'representative_name' => 'Nguyễn Văn Xác Minh',
            'phone' => '0905123456',
            'address' => 'Khu phố 1, Phường Xuân Đài',
            'area_id' => $areaId,
        ]);
        $farm->owner_user_id = $farmer->id;
        $farm->verification_status = $status;
        $farm->verified_at = $status === FarmVerificationStatus::Verified ? now() : null;
        $farm->save();

        return [$farmer, $farm];
    }

    private function createUser(RoleCode $roleCode, string $email): User
    {
        $user = new User([
            'full_name' => 'Verif Test '.$roleCode->value,
            'email' => $email,
            'phone' => '0905123456',
            'password' => 'Seafood123',
        ]);
        $user->role_id = (int) Role::query()->where('code', $roleCode->value)->value('id');
        $user->status = UserStatus::Active;
        $user->save();

        return $user;
    }

    private function issueToken(User $user): string
    {
        return $user->createToken('test-device')->plainTextToken;
    }
}
