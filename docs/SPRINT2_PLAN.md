# Kế hoạch triển khai Sprint 2 – Hộ nuôi và Nguồn cung (SC-Lobster)

> **Loại tài liệu:** Kế hoạch triển khai chi tiết Sprint 2 (chỉ lập kế hoạch, chưa viết code/migration).
> **Trạng thái:** Đã được chủ dự án phê duyệt phân rã 12 lát (2.1–2.12), `ADR-0003`, `ADR-0004`, và **đã chốt toàn bộ `S2-Q1` đến `S2-Q8`** (chờ lệnh triển khai chính thức của chủ dự án để bắt đầu Lát 2.1).
> **Ngày cập nhật:** 11/12/2026
> **Nguồn đối chiếu:** `CONVENTIONS.md`, `AI_WORKFLOW.md`, `docs/ROADMAP.md`, `docs/PROGRESS.md`, `docs/API_AUTH.md`, `docs/adr/0001-javascript-frontend.md`, `docs/adr/0002-auth-token-local-storage.md`, `docs/adr/0003-sprint2-file-storage-and-upload-policy.md`, `docs/adr/0004-farm-listing-moderation-and-location-privacy.md`, `docs/PRD_SC-Lobster_v1.1.docx`, `docs/SDPS_SC-Lobster_v1.1.docx`, `docs/database/sc_lobster_schema.sql`, và mã nguồn hiện có (`backend/routes/api.php`, `backend/bootstrap/app.php`, `backend/app/Providers/AppServiceProvider.php`, `backend/app/Http/Middleware/*`, `backend/app/Services/User/ProfileService.php`, `backend/app/Support/VietnamesePhoneNumber.php`, `backend/config/filesystems.php`, `backend/tests/TestCase.php`, `backend/tests/Feature/User/Concerns/ProfileTestSupport.php`, `frontend/src/App.jsx`, `frontend/src/features/dashboard/`).
> **Quy ước hệ mã:** Dùng hệ mã yêu cầu của **PRD v1.1** (`US05–US09`, `US23–US24`, `FR07–FR18`, `FR48–FR50`, `BR04–BR08`, `BR23–BR24`, `NFR04`, `NFR05`, `NFR14`, `NFR15`, `AC03–AC07`, `AC18`).

---

## 0. Tóm tắt hạ tầng hiện có cần tái sử dụng (không tạo trùng)

| Thành phần đã có | Vị trí | Cách tái sử dụng ở Sprint 2 |
|---|---|---|
| Middleware xác thực & vai trò | `backend/bootstrap/app.php`, `EnsureActiveAccount`, `EnsureUserHasRole` | Dùng chuỗi `['auth:sanctum', 'active', 'role:FARMER']` hoặc `['auth:sanctum', 'active', 'role:ADMIN']`. Lưu ý: `role` KHÔNG miễn trừ mặc định cho `ADMIN`, phải liệt kê tường minh. |
| Chuẩn hóa & kiểm tra SĐT Việt Nam | `backend/app/Support/VietnamesePhoneNumber.php` | Tái sử dụng cho `farms.phone`. |
| Xử lý ngoại lệ JSON tập trung | `backend/bootstrap/app.php` | Bổ sung map exception nghiệp vụ (`InvalidStatusTransitionException`, `BusinessConflictException` → `409`; `AuthorizationException` → `403`; `ModelNotFoundException` → `404`) theo định dạng tiếng Việt thống nhất, không `try/catch` rải rác trong Controller. |
| Rate limiter đặt tên | `backend/app/Providers/AppServiceProvider.php` | Theo mẫu `throttle:login` và `throttle:registration`, bổ sung `throttle:verification-upload` và `throttle:supply-image-upload` trả về `429` tiếng Việt. Bật `Model::preventLazyLoading(! $this->app->isProduction())` theo `CONVENTIONS.md` mục 2.3. |
| Disk lưu trữ | `backend/config/filesystems.php` | Disk `public` đã có (`storage/app/public`, `APP_URL/storage`, cần chạy `php artisan storage:link`). **Bắt buộc bổ sung** disk riêng tên `'private'` (`root => storage_path('app/private')`, `'serve' => false`, `'visibility' => 'private'`) để khớp cột `verification_documents.storage_disk = 'private'` và tắt cơ chế tự phục vụ signed route của disk `local` mặc định Laravel 12 (`'serve' => true`). |
| Hạ tầng test | `backend/tests/TestCase.php`, `ProfileTestSupport.php` | `TestCase` đã seed `RoleSeeder` 1 lần sau `migrate:fresh` để tránh tràn `roles.id` (`TINYINT UNSIGNED`). Mở rộng trait test dùng chung cho tạo user/farm/danh mục bằng `insertOrIgnore` và dùng `Storage::fake('private')`, `Storage::fake('public')` trong mọi test upload. |
| Policy phân quyền đối tượng | *(chưa có thư mục `app/Policies/`)* | Tạo mới `app/Policies/` cho chống IDOR theo đối tượng (`FarmPolicy`, `RaftPolicy`, `VerificationRequestPolicy`, `VerificationDocumentPolicy`, `SupplyListingPolicy`, `SupplyImagePolicy`). |
| Frontend Router & Dashboard | `frontend/src/App.jsx`, `ProtectedRoute`, `RoleDashboardPage`, `httpClient.js` | Nối các trang mới của hộ nuôi dưới route bảo vệ `/ho-nuoi/*` (`allowedRoles={[ROLE_CODES.FARMER]}`), giữ đúng cấu trúc `frontend/src/features/<feature>/` bằng JavaScript/JSX (ADR-0001) và token từ `DESIGN.md`. |

---

## 1. Đánh giá & phản biện 5 quyết định mặc định của chủ dự án

| # | Quyết định mặc định | Đánh giá & phản biện kỹ thuật |
|---|---|---|
| 1 | **1 chủ tài khoản = 1 hộ nuôi** (giữ `UNIQUE owner_user_id`) | **Đồng ý.** Khớp `uq_farms_owner` trong `sc_lobster_schema.sql`. **Lưu ý biên:** vì `farms` có `deleted_at`, ràng buộc `UNIQUE(owner_user_id)` trong MySQL vẫn khóa cả dòng đã xóa mềm. Do đó ở Sprint 2 **không** mở API xóa hộ nuôi (chỉ tạo/xem/sửa), tránh kẹt không tạo lại được hộ nuôi. |
| 2 | **Ảnh tin đăng lưu disk `public` Laravel** (chưa dùng Cloudinary); **tài liệu xác minh luôn ở disk `private`**, tải qua endpoint kiểm quyền | **Đồng ý.** Phù hợp MVP và giảm phụ thuộc ngoài. **Hai điểm cần lưu ý:** (a) Giữ nguyên cột `supply_images.cloudinary_public_id` (để `NULL`) đúng schema để sau này mở rộng không phải sửa bảng; lưu **đường dẫn tương đối** trong `supply_images.url` (ví dụ `supply-images/12/uuid.jpg`) và sinh URL đầy đủ trong `SupplyImageResource` qua `Storage::disk('public')->url(...)` để không gắn cứng `APP_URL` trong DB. (b) Khai báo disk `'private'` với `'serve' => false` trong `config/filesystems.php` như đã nêu ở mục 0. |
| 3 | **Tin đăng `draft -> pending_review -> open`; Admin duyệt/từ chối qua API (chưa làm giao diện Admin); ghi `listing_reviews` và `audit_logs`** | **Đồng ý.** Giảm tải Sprint 2 mà vẫn khép kín luồng kiểm duyệt (`BR05`, `FR18`, `FR49`, `NFR14`). Khuyến nghị ghi chú rõ trong `PROGRESS.md` rằng giao diện Admin (`S2-14` trong `ROADMAP.md`) được dời khỏi Sprint 2 sang giai đoạn phù hợp (ví dụ đầu Sprint 6 hoặc khi cần vận hành trên UI). |
| 4 | **Hộ nuôi chưa xác minh vẫn được tạo và gửi duyệt tin; xác minh chỉ gắn trạng thái tăng tin cậy** | **Đồng ý.** Giảm rào cản cho hộ nuôi mới đăng ký. **Ràng buộc kỹ thuật bắt buộc:** hộ nuôi vẫn phải khai báo **hồ sơ hộ nuôi (`farms`)** trước khi tạo bè hoặc tạo tin đăng vì `rafts.farm_id` và `supply_listings.farm_id` là `NOT NULL`. |
| 5 | **Tài liệu xác minh: `jpg, png, pdf`; tối đa 5 MB/file; tối đa 5 file/lần gửi; kiểm MIME thật; đổi tên file khi lưu** | **Đồng ý và chặt chẽ.** Đề xuất bổ sung quy tắc tương tự cho **ảnh tin đăng (`supply_images`)**: chỉ nhận `jpg, jpeg, png, webp` (cấm tuyệt đối `svg`), tối đa 5 MB/ảnh, tối đa 8 ảnh/tin, kiểm MIME thật + `getimagesize()`, đổi tên UUID. |
| + | **Dữ liệu danh mục (`areas`, `lobster_species`, `size_grades`) do chủ dự án cung cấp; không bịa dữ liệu địa lý/tọa độ** | **Đồng ý tuyệt đối.** Seeder Lát 2.1 chỉ nạp đúng danh sách do chủ dự án cung cấp; khu vực chưa có tọa độ tâm xác thực sẽ để `latitude = NULL, longitude = NULL`. |

---

## 2. Phân rã lát cắt Sprint 2 (theo thứ tự phụ thuộc)

**Lý do điều chỉnh nhẹ so với gợi ý 7 lát backend:**
1. Tách hạ tầng `audit_logs` thành lát nhỏ `2.4` (`S`) trước các lát xác minh & kiểm duyệt để `2.5`, `2.6`, `2.9` tái sử dụng chung, không lặp code và không làm phình kích thước lát.
2. Tách **ảnh tin đăng (`2.8`)** khỏi **CRUD + số lượng + trạng thái tin đăng (`2.7`)** vì nếu gộp chung 1 lát sẽ vượt xa ngưỡng `<= ~400 dòng/PR` của `CONVENTIONS.md` mục 8 và trộn rủi ro upload tệp với máy trạng thái tin đăng.
3. Không đưa giao diện Admin (`S2-14` trong `ROADMAP.md`) vào Sprint 2 theo Quyết định #3.

**Tổng quan thứ tự phụ thuộc:**

```text
[2.1 Danh mục] ──▶ [2.2 Hồ sơ hộ nuôi] ──▶ [2.3 Bè nuôi] ──▶ [2.7 Tin đăng CRUD & trạng thái] ──▶ [2.8 Ảnh tin đăng]
                         │                                                    │
                         ▼                                                    ▼
[2.4 Audit Logs] ──▶ [2.5 Gửi xác minh] ──▶ [2.6 Admin duyệt xác minh]   [2.9 Admin duyệt tin]

Frontend (sau API tương ứng):
[2.3 + 6C] ──▶ [2.10 UI Hộ nuôi & Bè] ──▶ [2.11 UI Xác minh (cần 2.5)]
[2.7 + 2.8] ──▶ [2.12 UI Quản lý tin đăng & ảnh]
```

---

### Lát 2.1 (ROADMAP: S2-01) — Danh mục nền tảng (`areas`, `lobster_species`, `size_grades`)

- **Yêu cầu:** `FR09`, `FR16`, `FR20–FR23` (nền tảng danh mục), `FR50` (phần đọc công khai).
- **Phụ thuộc:** Lát 7B (`Xong`); `S2-Q1` **đã chốt đầy đủ** tại `docs/data/sprint2_catalog_proposal.json` (5 ĐVHC 2025, 2 loài MVP, 8 hạng kích cỡ Phương án B; tọa độ `NULL`). Sẵn sàng triển khai khi có lệnh chính thức của chủ dự án.
- **Migration cần tạo (khớp `sc_lobster_schema.sql`, kèm bổ sung `areas.sort_order` đã được chủ dự án duyệt):**
  1. `create_areas_table`: `id` (`INT UNSIGNED`), `parent_id` (`INT UNSIGNED NULL`, FK self), `code` (`VARCHAR(30) UNIQUE`), `name` (`VARCHAR(120)`), `level` (`VARCHAR(20) DEFAULT 'ward'`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `sort_order` (`SMALLINT NOT NULL DEFAULT 0`), `is_active` (`TINYINT(1) DEFAULT 1`). *(Ghi chú: schema không có `CHECK` trên `level`, giữ chuẩn cột và validate enum `AreaLevel: district|ward|zone` ở ứng dụng.)*
  2. `create_lobster_species_table`: `id` (`SMALLINT UNSIGNED`), `code` (`VARCHAR(30) UNIQUE`), `name` (`VARCHAR(100)`), `scientific_name` (`VARCHAR(150) NULL`), `description` (`VARCHAR(500) NULL`), `sort_order` (`SMALLINT DEFAULT 0`), `is_active` (`TINYINT(1) DEFAULT 1`).
  3. `create_size_grades_table`: `id` (`SMALLINT UNSIGNED`), `code` (`VARCHAR(30) UNIQUE`), `name` (`VARCHAR(100)`), `min_weight_g` (`INT UNSIGNED NULL`), `max_weight_g` (`INT UNSIGNED NULL`), `sort_order` (`SMALLINT DEFAULT 0`), `is_active` (`TINYINT(1) DEFAULT 1`), `CHECK ck_size_range (max_weight_g IS NULL OR min_weight_g IS NULL OR max_weight_g >= min_weight_g)`.
  - Seeder riêng `CatalogSeeder` thiết kế **idempotent dùng `code` làm khóa nhận diện** (`updateOrCreate` / `insertOrIgnore`), nạp dữ liệu chính thức S2-Q1 gồm `sort_order` 1..5 cho 5 khu vực; tọa độ chưa xác minh để `NULL`.
- **Endpoint:**
  - `GET /api/v1/areas` — Công khai (không cần đăng nhập) — Trả danh sách khu vực đang `is_active = 1`, sắp xếp mặc định `sort_order ASC, id ASC` (trả `sort_order`, không trả `is_active`), hỗ trợ lọc `?level=...`, `?parent_id=...`, phân trang mặc định 20 / tối đa 100. Mã: `200`, `422` (tham số lọc/phân trang sai).
  - `GET /api/v1/lobster-species` — Công khai — Danh sách loại tôm `is_active = 1`, sắp xếp theo `sort_order, id`. Mã: `200`.
  - `GET /api/v1/size-grades` — Công khai — Danh sách phân hạng kích cỡ `is_active = 1`, sắp xếp theo `sort_order, id`. Mã: `200`.
- **Quyền & chống IDOR:** Dữ liệu danh mục công khai, chỉ đọc; ẩn bản ghi `is_active = 0` khỏi API công khai; dùng Resource tường minh.
- **Test cần có:**
  - SchemaTest: bảng, FK `parent_id`, `UNIQUE code`, `CHECK ck_size_range` (từ chối `max_weight_g < min_weight_g`).
  - Seeder chạy 2 lần idempotent, không lỗi trùng.
  - API công khai trả `200`, đúng thứ tự `sort_order`, không trả mục `is_active = 0`, trả `latitude/longitude = null` khi chưa có tọa độ.
- **Cố ý không làm:** API Admin CRUD danh mục (`FR50` phần ghi — thuộc Sprint 6 `S6-02`), dữ liệu bản đồ chi tiết (`S3-03`), không bịa dữ liệu khu vực/tọa độ.
- **Rủi ro:** Chậm nếu chưa có bộ danh mục chính thức từ chủ dự án; chú ý `SMALLINT UNSIGNED` khi chạy test lặp nhiều lần (dùng `insertOrIgnore` theo `code`).
- **Độ lớn ước lượng:** **M** (~250–320 dòng).

---

### Lát 2.2 (ROADMAP: S2-02) — Hồ sơ hộ nuôi (`farms`)

- **Yêu cầu:** `US05`, `FR07`, `FR12` (trạng thái ban đầu `unsubmitted`), `AC03`.
- **Phụ thuộc:** Lát 2.1 (`areas`).
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_farms_table`: `id`, `owner_user_id` (`BIGINT UNSIGNED UNIQUE`, FK `users.id`), `name` (`VARCHAR(160)`), `representative_name` (`VARCHAR(120)`), `phone` (`VARCHAR(20)`), `address` (`VARCHAR(255)`), `area_id` (`INT UNSIGNED`, FK `areas.id`), `description` (`TEXT NULL`), `verification_status` (`VARCHAR(20) DEFAULT 'unsubmitted'`), `verified_at` (`DATETIME NULL`), `timestamps`, `softDeletes`; index `idx_farms_area`, `idx_farms_verif`; `CHECK ck_farms_verif (verification_status IN ('unsubmitted','pending','verified','rejected'))`.
- **Endpoint:**
  - `GET /api/v1/farmer/farm` — `auth:sanctum`, `active`, `role:FARMER` — Xem hồ sơ hộ nuôi của chính tài khoản đăng nhập. Mã: `200` (hoặc `404` nếu chưa khai báo — thống nhất trả `404` kèm thông báo `"Chưa khai báo hồ sơ hộ nuôi."` để frontend phân biệt rõ trạng thái chưa tạo).
  - `POST /api/v1/farmer/farm` — `auth:sanctum`, `active`, `role:FARMER` — Khai báo hồ sơ hộ nuôi lần đầu (`verification_status` ép cứng `'unsubmitted'`). Mã: `201`, `401`, `403`, `409` (đã có hộ nuôi rồi — 1 user = 1 farm), `422` (dữ liệu sai, `area_id` không tồn tại hoặc `is_active = 0`).
  - `PATCH /api/v1/farmer/farm` — `auth:sanctum`, `active`, `role:FARMER` — Cập nhật hồ sơ hộ nuôi của chính mình (cập nhật từng phần; chuẩn hóa `phone` qua `VietnamesePhoneNumber`). Mã: `200`, `401`, `403`, `404` (chưa tạo hộ), `422`.
- **Quyền & chống IDOR:**
  - Route cố định theo người dùng đang đăng nhập (`/farmer/farm`), kết hợp `FarmPolicy` (`view`, `create`, `update`) để sẵn sàng dùng lại khi truy cập theo đối tượng ở các lát sau.
  - `owner_user_id`, `verification_status`, `verified_at` KHÔNG nằm trong `$fillable`; bỏ qua mọi cố gắng gửi kèm từ client.
  - Chỉ `FARMER` được truy cập; `TRADER`, `CUSTOMER`, `ADMIN` đều nhận `403`. Tài khoản `locked` nhận `403`.
- **Test cần có:**
  - `FARMER` tạo thành công (`201`, `verification_status = unsubmitted`, `verified_at = null`, chuẩn hóa SĐT); tạo lần 2 trả `409`.
  - `FARMER` xem & cập nhật từng phần thành công (`200`); gửi body rỗng/không có trường hợp lệ trả `422`.
  - `area_id` không tồn tại hoặc `is_active = 0` trả `422`.
  - Client gửi `owner_user_id`, `verification_status = verified`, `verified_at` bị bỏ qua (không leo quyền).
  - `TRADER`, `CUSTOMER`, `ADMIN` bị chặn `403`; chưa đăng nhập `401`; tài khoản `locked` bị chặn `403`.
  - IDOR: Farmer B gọi `GET`/`PATCH /api/v1/farmer/farm` không bao giờ thấy hoặc sửa được farm của Farmer A.
- **Cố ý không làm:** Xóa hộ nuôi (do ràng buộc `UNIQUE owner_user_id` + soft delete), API xem hộ nuôi công khai (thuộc Sprint 3), đa hộ nuôi trên 1 tài khoản.
- **Rủi ro & lưu ý đã chốt (`ADR-0004`, `S2-Q2`, `S2-Q8`):**
  - Khi hộ nuôi đã ở trạng thái `verified` mà cập nhật thông tin định danh (`name`, `representative_name`, `address`, `area_id`), vẫn giữ nguyên `verified` nhưng **bắt buộc ghi `audit_logs`** với action `farm.updated_after_verified` (`old_values`/`new_values`); nối vào `FarmService` sau khi Lát 2.4 (`audit_logs`) và Lát 2.6 hoàn tất.
  - Khi `farm.area_id` thay đổi, các tin chưa `closed` thuộc hộ nuôi đó mà **không gắn bè (`raft_id IS NULL`)** phải được đồng bộ `supply_listings.area_id` trong cùng transaction (nối và kiểm thử đầy đủ tại Lát 2.7 khi bảng `supply_listings` ra đời).
- **Độ lớn ước lượng:** **M** (~280–340 dòng).

---

### Lát 2.3 (ROADMAP: S2-03) — Bè nuôi (`rafts`) & riêng tư tọa độ

- **Yêu cầu:** `US06`, `FR08`, `FR09`, `BR24`, `NFR15`, `AC04`, `AC18` (phần vị trí).
- **Phụ thuộc:** Lát 2.2 (`farms`). *(Đã chốt theo `ADR-0004` (`S2-Q5`, `S2-Q6`): không cung cấp API xóa bè, dùng `active/inactive`; cho phép ngừng sử dụng bè đang gắn tin hiện có, nhưng các tin đang `open` gắn bè đó phải tự chuyển về `pending_review` trong cùng transaction (nối tại Lát 2.7), tin đã `closed` giữ nguyên và không cho phép dùng bè `inactive` khi tạo hoặc cập nhật tin đăng mới; khóa cứng `location_visibility = 'area_only'` ở API MVP.)*
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_rafts_table`: `id`, `farm_id` (`BIGINT UNSIGNED`, FK `farms.id`), `code` (`VARCHAR(30)`), `name` (`VARCHAR(120) NULL`), `area_id` (`INT UNSIGNED`, FK `areas.id`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `location_visibility` (`VARCHAR(15) DEFAULT 'area_only'`), `status` (`VARCHAR(15) DEFAULT 'active'`), `note` (`VARCHAR(500) NULL`), `timestamps`, `softDeletes`; `UNIQUE uq_rafts_farm_code (farm_id, code)`; `KEY idx_rafts_area (area_id)`; `CHECK ck_rafts_vis`, `CHECK ck_rafts_status`, `CHECK ck_rafts_exact`.
- **Endpoint:**
  - `GET /api/v1/farmer/rafts` — `auth:sanctum`, `active`, `role:FARMER` — Danh sách bè nuôi của hộ (phân trang, lọc `?status=active|inactive`, `?area_id=...`). Mã: `200`, `409` (chưa có hồ sơ hộ nuôi).
  - `POST /api/v1/farmer/rafts` — `auth:sanctum`, `active`, `role:FARMER` — Thêm bè nuôi mới (kiểm tra `code` duy nhất trong phạm vi `farm_id`; kiểm tra phạm vi hợp lệ của `latitude` `[-90, 90]`, `longitude` `[-180, 180]`, phải nhập đủ cả cặp nếu có nhập tọa độ). Mã: `201`, `409` (chưa có farm), `422` (trùng `code` trong cùng hộ, tọa độ sai/thiếu cặp, `area_id` không hợp lệ).
  - `GET /api/v1/farmer/rafts/{raft}` — `auth:sanctum`, `active`, `role:FARMER` + `RaftPolicy::view` — Xem chi tiết bè của chính mình (có tọa độ riêng tư do chính chủ nhập). Mã: `200`, `403` (IDOR), `404`.
  - `PATCH /api/v1/farmer/rafts/{raft}` — `auth:sanctum`, `active`, `role:FARMER` + `RaftPolicy::update` — Cập nhật tên, mã, khu vực, tọa độ, ghi chú. Mã: `200`, `403`, `404`, `422`.
  - `POST /api/v1/farmer/rafts/{raft}/deactivate` — `auth:sanctum`, `active`, `role:FARMER` + `RaftPolicy::update` — Chuyển `active -> inactive` ("ngừng sử dụng" theo `FR08`). Mã: `200`, `403`, `409` (đã `inactive`).
  - `POST /api/v1/farmer/rafts/{raft}/activate` — `auth:sanctum`, `active`, `role:FARMER` + `RaftPolicy::update` — Kích hoạt lại `inactive -> active`. Mã: `200`, `403`, `409` (đã `active`).
- **Quyền & chống IDOR:**
  - `RaftPolicy` bắt buộc kiểm tra `$raft->farm->owner_user_id === $user->id`.
  - Tách 2 Resource ngay từ đầu: `RaftOwnerResource` (chỉ dùng cho endpoint `/farmer/rafts*`) và `RaftPublicSummaryResource` (dùng khi nhúng vào tin đăng công khai sau này — **tuyệt đối không có `latitude`, `longitude`, `location_visibility`**).
- **Test cần có:**
  - CRUD bè thành công; 2 hộ nuôi khác nhau được phép dùng cùng mã bè `BE-01`, cùng 1 hộ trùng mã trả `422`.
  - Ràng buộc tọa độ: chỉ nhập `latitude` mà thiếu `longitude` trả `422`; ngoài biên `[-90..90]`, `[-180..180]` trả `422`.
  - Chuyển `active -> inactive -> active`; gọi `deactivate` lần 2 trả `409`.
  - IDOR: Farmer B gọi `GET`/`PATCH`/`deactivate`/`activate` với `{raft}` của Farmer A → `403`; `TRADER`/`CUSTOMER`/`ADMIN` → `403`.
  - Test riêng xác nhận `RaftPublicSummaryResource` không chứa `latitude`/`longitude`.
- **Cố ý không làm:** Bản đồ công khai (`S3-03`, `S3-06`), xóa mềm/xóa cứng bè qua API (dùng `deactivate` để bảo toàn tham chiếu tin đăng); đồng bộ `supply_listings.area_id` khi đổi khu vực bè và chuyển các tin `open` sang `pending_review` khi bè `deactivate` sẽ được nối và kiểm thử tại Lát 2.7 khi bảng `supply_listings` tồn tại.
- **Rủi ro:** Lộ tọa độ nếu dùng nhầm `RaftOwnerResource` ở endpoint công khai; cần test tự động khóa chặt.
- **Độ lớn ước lượng:** **M** (~320–380 dòng).

---

### Lát 2.4 (ROADMAP: S2-04) — Hạ tầng nhật ký kiểm toán (`audit_logs`)

- **Yêu cầu:** `NFR14` (lưu hoạt động quan trọng: xác minh, duyệt/ẩn tin…).
- **Phụ thuộc:** Lát 7B đã xác nhận `Xong`.
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_audit_logs_table`: `id`, `actor_user_id` (`BIGINT UNSIGNED NULL`, FK `users.id`), `action` (`VARCHAR(60)`), `entity_type` (`VARCHAR(60)`), `entity_id` (`BIGINT UNSIGNED`), `old_values` (`JSON NULL`), `new_values` (`JSON NULL`), `ip_address` (`VARCHAR(45) NULL`), `created_at` (`TIMESTAMP NULL`); index `idx_audit_entity (entity_type, entity_id, created_at)`, `idx_audit_actor (actor_user_id, created_at)`.
- **Thành phần:**
  - Model `AuditLog` (chỉ tạo mới, bất biến, `$timestamps = false`, tự gán `created_at`).
  - Enum/hằng `AuditAction` (tránh magic string theo `CONVENTIONS.md` mục 1.7).
  - DTO `AuditLogEntry` + Service `AuditLogService::record(...)` (không đọc `request()` trực tiếp trong Service — nhận `ipAddress` truyền vào từ DTO theo `CONVENTIONS.md` mục 2.1).
  - Bộ lọc làm sạch metadata (tự động loại trừ trường nhạy cảm như `password`, `token`, `storage_path` nếu lỡ truyền vào).
- **Endpoint:** Không có endpoint HTTP riêng ở lát này (là hạ tầng dùng chung trong backend).
- **Quyền & chống IDOR:** Không lộ ra API công khai; `AuditLog` không cho sửa/xóa.
- **Test cần có:**
  - SchemaTest kiểm tra cột, FK, index.
  - Unit/Feature test `AuditLogService`: ghi đủ trường, hỗ trợ `actor_user_id = null` (hành động hệ thống), lưu JSON `old_values`/`new_values`, kiểm tra không lưu trường bí mật bị lọc.
- **Cố ý không làm:** Giao diện hoặc API Admin xem nhật ký (không thuộc phạm vi Sprint 2).
- **Rủi ro:** Thấp.
- **Độ lớn ước lượng:** **S** (~150–200 dòng).

---

### Lát 2.5 (ROADMAP: S2-05) — Gửi hồ sơ xác minh hộ nuôi & lưu trữ tài liệu riêng tư

- **Yêu cầu:** `US07`, `FR10`, `FR12`, `BR23`, `NFR05`, `AC18` (phần tài liệu xác minh).
- **Phụ thuộc:** Lát 2.2 (`farms`), Lát 2.4 (`audit_logs`). *(Đã chốt `S2-Q8`: yêu cầu tối thiểu 1, tối đa 5 tệp thuộc `id_card`, `license`, `raft_photo`, `other`; chưa bắt buộc đủ từng loại.)*
- **Cấu hình hạ tầng:**
  - Thêm disk `'private'` vào `backend/config/filesystems.php` (`driver => 'local'`, `root => storage_path('app/private')`, `serve => false`, `visibility => 'private'`).
  - Đăng ký `RateLimiter::for('verification-upload', ...)` trong `AppServiceProvider`.
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  1. `create_verification_requests_table`: `id`, `farm_id` (`BIGINT UNSIGNED`, FK `farms.id`), `status` (`VARCHAR(15) DEFAULT 'pending'`), `submitted_at` (`DATETIME`), `reviewed_by` (`BIGINT UNSIGNED NULL`, FK `users.id`), `reviewed_at` (`DATETIME NULL`), `review_note` (`VARCHAR(500) NULL`), `pending_farm_id` (`BIGINT UNSIGNED GENERATED ALWAYS AS (IF(status = 'pending', farm_id, NULL)) STORED`), `timestamps`; `UNIQUE uq_verif_one_pending (pending_farm_id)`; `KEY idx_verif_queue (status, submitted_at)`; `CHECK ck_verif_status (status IN ('pending','approved','rejected'))`.
  2. `create_verification_documents_table`: `id`, `request_id` (`BIGINT UNSIGNED`, FK `verification_requests.id`), `doc_type` (`VARCHAR(30)`), `storage_disk` (`VARCHAR(20) DEFAULT 'private'`), `storage_path` (`VARCHAR(500)`), `original_name` (`VARCHAR(255) NULL`), `mime_type` (`VARCHAR(100) NULL`), `size_bytes` (`INT UNSIGNED NULL`), `created_at` (`TIMESTAMP NULL`); `KEY idx_vdoc_request (request_id)`.
- **Endpoint:**
  - `GET /api/v1/farmer/verification` — `auth:sanctum`, `active`, `role:FARMER` — Trả trạng thái xác minh hiện tại của hộ (`farms.verification_status`, `verified_at`), hồ sơ mới nhất (kèm `review_note` nếu bị từ chối và danh sách metadata tài liệu — **không trả `storage_path`**) và lịch sử các lần gửi (phân trang). Mã: `200`, `409` (chưa khai báo hồ sơ hộ nuôi).
  - `POST /api/v1/farmer/verification-requests` — `auth:sanctum`, `active`, `role:FARMER`, `throttle:verification-upload` — Gửi hồ sơ xác minh (`multipart/form-data`: `documents[]` 1–5 tệp, `doc_types[]` tương ứng thuộc `id_card|license|raft_photo|other`). Validate MIME thật (`image/jpeg`, `image/png`, `application/pdf`), dung lượng `<= 5 MB/tệp`, đổi tên tệp dạng `verification/{farm_id}/{request_id}/{uuid}.{ext}` trên disk `private`. Thực hiện trong `DB::transaction` + `lockForUpdate()` trên dòng `farms`: tạo request (`pending`), lưu documents, cập nhật `farms.verification_status = 'pending'`, ghi `audit_logs`; nếu DB lỗi phải dọn file đã ghi trên disk `private` (không để file rác). Mã: `201`, `409` (chưa có farm / đã có hồ sơ `pending` / hộ đã `verified`), `422` (sai định dạng, vượt 5 MB, vượt 5 tệp, 0 tệp), `429`.
  - `GET /api/v1/verification-documents/{document}/download` — `auth:sanctum`, `active`, `role:FARMER,ADMIN` + `VerificationDocumentPolicy::download` — Tải xuống/xem tài liệu từ disk `private` với header `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, `Content-Disposition: attachment; filename="..."`. Mã: `200` (stream file), `401`, `403` (IDOR / sai vai trò), `404`.
- **Quyền & chống IDOR:**
  - `VerificationDocumentPolicy::download`: chỉ cho phép khi `$user->hasRole(RoleCode::Admin)` HOẶC `$document->request->farm->owner_user_id === $user->id`.
  - Resource chỉ trả `download_url` (hoặc `id`), tuyệt đối không lộ `storage_path` hay `storage_disk`.
- **Test cần có:**
  - Gửi thành công 1–5 tệp (`jpg`, `png`, `pdf`) → `201`, lưu đúng disk `private` với tên đã đổi (không chứa `original_name`), `farms.verification_status` chuyển `pending`, có dòng `audit_logs`.
  - Gửi file giả mạo đuôi (`.jpg` nhưng nội dung là text/PHP/SVG) → `422`; file > 5 MB → `422`; 6 file hoặc 0 file → `422`.
  - Đã có hồ sơ `pending` gửi thêm → `409` (kiểm tra cả ràng buộc `uq_verif_one_pending`); hộ đã `verified` gửi thêm → `409`; hộ bị `rejected` được phép gửi hồ sơ mới → `201`.
  - Chủ hộ tải tài liệu của mình → `200`; Admin tải → `200`; Farmer B tải tài liệu Farmer A → `403`; Trader/Customer/Guest → `403`/`401`.
  - Rate limit upload vượt ngưỡng → `429`.
  - Xác nhận file không tồn tại trên disk `public`.
- **Cố ý không làm:** Quét virus bằng ClamAV (không cài công cụ ngoài), ký URL công khai, cho phép xóa/sửa hồ sơ đã gửi.
- **Rủi ro:** File rác nếu transaction DB rollback sau khi lưu file (xử lý bằng `try/catch` xóa danh sách file vừa lưu khi rollback); kiểm tra giới hạn `upload_max_filesize`/`post_max_size` trên PHP dev.
- **Độ lớn ước lượng:** **L** (~350–400 dòng).

---

### Lát 2.6 (ROADMAP: S2-06) — Admin duyệt / từ chối hồ sơ xác minh hộ nuôi

- **Yêu cầu:** `US23`, `FR11`, `FR48`, `BR04`, `NFR05`, `NFR14`, `AC05`, `AC18`.
- **Phụ thuộc:** Lát 2.5, Lát 7A (tài khoản Admin).
- **Migration cần tạo:** Không cần (đã có `verification_requests`, `farms`, `audit_logs`).
- **Endpoint:**
  - `GET /api/v1/admin/verification-requests` — `auth:sanctum`, `active`, `role:ADMIN` — Danh sách hồ sơ xác minh (phân trang, lọc `?status=pending|approved|rejected`, mặc định ưu tiên `pending`, sắp xếp theo `submitted_at ASC` theo `idx_verif_queue`). Mã: `200`, `401`, `403`, `422`.
  - `GET /api/v1/admin/verification-requests/{verificationRequest}` — `auth:sanctum`, `active`, `role:ADMIN` — Xem chi tiết hồ sơ (thông tin hộ nuôi, danh sách tài liệu kèm link tải qua `/api/v1/verification-documents/{document}/download`). Mã: `200`, `403`, `404`.
  - `POST /api/v1/admin/verification-requests/{verificationRequest}/approve` — `auth:sanctum`, `active`, `role:ADMIN` — Duyệt hồ sơ (`review_note` tùy chọn). Trong transaction + `lockForUpdate()` trên `verification_requests` và `farms`: chuyển request `pending -> approved`, đặt `reviewed_by`, `reviewed_at`; cập nhật `farms.verification_status = 'verified'`, `farms.verified_at = now()`; ghi `audit_logs`. Mã: `200`, `403`, `404`, `409` (hồ sơ không ở trạng thái `pending`).
  - `POST /api/v1/admin/verification-requests/{verificationRequest}/reject` — `auth:sanctum`, `active`, `role:ADMIN` — Từ chối hồ sơ (`review_note` **bắt buộc**, 5–500 ký tự). Trong transaction + `lockForUpdate()`: chuyển request `pending -> rejected`, đặt `reviewed_by`, `reviewed_at`, `review_note`; cập nhật `farms.verification_status = 'rejected'`, `farms.verified_at = null`; ghi `audit_logs`. Mã: `200`, `403`, `404`, `409` (không ở `pending`), `422` (thiếu/sai `review_note`).
- **Quyền & chống IDOR:** Chỉ `ADMIN` (kiểm tra bởi `role:ADMIN` ở server theo `BR04`). `FARMER` (kể cả chủ hộ), `TRADER`, `CUSTOMER` nhận `403`. Khi Admin tải tài liệu xác minh qua endpoint Lát 2.5, ghi `audit_logs` (`verification.document.view`). Đồng thời hoàn thiện kết nối ghi `audit_logs` (`farm.updated_after_verified`) khi hộ đã `verified` cập nhật thông tin định danh theo `S2-Q8`.
- **Test cần có:**
  - Admin liệt kê và lọc hàng đợi `pending/approved/rejected` có phân trang.
  - Admin duyệt hồ sơ `pending` → `200`, `farms.verification_status = verified`, `verified_at != null`, `pending_farm_id = null`, có `audit_logs`.
  - Admin từ chối hồ sơ `pending` kèm `review_note` → `200`, `farms.verification_status = rejected`, `verified_at = null`, `pending_farm_id = null`, có `audit_logs`; từ chối thiếu `review_note` → `422`.
  - Duyệt/từ chối lại hồ sơ đã `approved` hoặc `rejected` → `409`.
  - Sau khi bị từ chối, hộ nuôi gửi lại được hồ sơ mới thành công (`201`) nhờ `pending_farm_id` đã được giải phóng.
  - `FARMER`, `TRADER`, `CUSTOMER` gọi mọi endpoint `/admin/verification-requests*` → `403`; tài khoản Admin bị `locked` → `403`.
- **Cố ý không làm:** Giao diện Admin (Quyết định #3), gửi thông báo cho hộ nuôi (Sprint 6 `S6-06`), thu hồi trạng thái `verified` thủ công (chưa có trong PRD Sprint 2).
- **Rủi ro:** Hai Admin duyệt cùng lúc 1 hồ sơ → xử lý bằng `lockForUpdate()` trong transaction để người thứ hai nhận `409`.
- **Độ lớn ước lượng:** **M** (~260–320 dòng).

---

### Lát 2.7 (ROADMAP: S2-07 + S2-09) — Tin đăng nguồn cung phía Hộ nuôi (CRUD, số lượng, chuyển trạng thái)

- **Yêu cầu:** `US08`, `US09`, `FR13`, `FR14`, `FR15`, `FR16` (phần thông tin sản phẩm & giá tham khảo), `FR17`, `BR05`, `BR06`, `BR07`, `BR08`, `AC06`, `AC07`.
- **Phụ thuộc:** Lát 2.3 (`rafts`). *(Đã chốt theo `ADR-0004` (`S2-Q2`, `S2-Q3`, `S2-Q4`, `S2-Q5`): server tự suy `area_id`, đồng bộ các tin chưa `closed` trong cùng transaction khi `raft.area_id` đổi VÀ khi `farm.area_id` đổi đối với các tin không gắn bè `raft_id IS NULL`; khi bè chuyển `inactive`, các tin đang `open` gắn bè đó tự chuyển về `pending_review` trong cùng transaction kèm ghi nhận lịch sử/audit, tin `closed` giữ nguyên, cấm dùng bè `inactive` khi tạo/cập nhật tin; sửa số lượng/ngày thu hoạch giữ trạng thái, sửa nội dung cốt lõi chuyển `pending_review`; `available_quantity_kg = 0` tự chuyển `sold_out`, ràng buộc `available_quantity_kg <= expected_quantity_kg`; chỉ xóa mềm khi `draft`.)*
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_supply_listings_table`: đủ toàn bộ cột `id`, `farm_id`, `raft_id` (`NULL`), `species_id`, `size_grade_id`, `area_id`, `title` (`VARCHAR(200)`), `description` (`TEXT NULL`), `reference_price` (`DECIMAL(15,0) NULL`), `expected_quantity_kg` (`DECIMAL(12,3)`), `available_quantity_kg` (`DECIMAL(12,3)`), `expected_harvest_date` (`DATE NULL`), `status` (`VARCHAR(20) DEFAULT 'draft'`), `rejected_reason` (`VARCHAR(500) NULL`), `published_at` (`DATETIME NULL`), `closed_at` (`DATETIME NULL`), `timestamps`, `softDeletes`; các index `idx_listing_search`, `idx_listing_qty`, `idx_listing_farm`, `FULLTEXT KEY ft_listing_text (title, description) WITH PARSER ngram`; 5 FK; `CHECK ck_listing_status`, `CHECK ck_listing_qty (expected_quantity_kg > 0 AND available_quantity_kg >= 0)`, `CHECK ck_listing_price (reference_price IS NULL OR reference_price >= 0)`.
- **Endpoint (tất cả thuộc `auth:sanctum`, `active`, `role:FARMER`):**
  - `GET /api/v1/farmer/supply-listings` — Danh sách tin của chính hộ nuôi (phân trang, lọc `?status=...`, `?species_id=...`). Mã: `200`, `409` (chưa có farm).
  - `POST /api/v1/farmer/supply-listings` — Tạo tin đăng mới (mặc định `status = 'draft'`; `area_id` tự suy từ bè nếu có `raft_id`, ngược lại từ `farm.area_id`; hộ chưa xác minh vẫn được tạo theo QĐ #4; `raft_id` nếu truyền phải thuộc chính hộ và đang `active`). Mã: `201`, `409` (chưa có farm), `422` (số lượng âm/`<= 0`, giá âm, `raft_id` của hộ khác hoặc `inactive`, `species_id`/`size_grade_id` không tồn tại hoặc `is_active = 0`).
  - `GET /api/v1/farmer/supply-listings/{listing}` — Xem chi tiết tin của mình (`SupplyListingPolicy::view`). Mã: `200`, `403`, `404`.
  - `PATCH /api/v1/farmer/supply-listings/{listing}` — Cập nhật thông tin tin đăng (`SupplyListingPolicy::update`). Nếu đang `draft`/`rejected`: sửa thẳng; nếu đang `open`/`sold_out`: sửa trường số lượng hoặc `expected_harvest_date` giữ nguyên trạng thái (riêng `available_quantity_kg = 0` tự chuyển `sold_out`), còn sửa nội dung cốt lõi (`title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price`) sẽ tự chuyển về `pending_review` (`S2-Q3`); cấm sửa khi `pending_review`, `closed`, `hidden` (`409`). Mã: `200`, `403`, `404`, `409`, `422`.
  - `PATCH /api/v1/farmer/supply-listings/{listing}/quantity` — Cập nhật nhanh `available_quantity_kg` (và tùy chọn `expected_quantity_kg`) cho tin `open`/`sold_out`/`draft` (BR06, BR07; không âm; bắt buộc `available_quantity_kg <= expected_quantity_kg`; khi tin `open` cập nhật về `0` tự chuyển `sold_out` theo `S2-Q4`). Mã: `200`, `403`, `409`, `422`.
  - `POST /api/v1/farmer/supply-listings/{listing}/submit` — Gửi duyệt (`draft -> pending_review` hoặc `rejected -> pending_review`; yêu cầu `available_quantity_kg > 0`; xóa `rejected_reason`). Mã: `200`, `403`, `409`, `422`.
  - `POST /api/v1/farmer/supply-listings/{listing}/mark-sold-out` — Đánh dấu tạm hết (`open -> sold_out`). Mã: `200`, `403`, `409`.
  - `POST /api/v1/farmer/supply-listings/{listing}/reopen` — Mở lại khi có hàng (`sold_out -> open`, yêu cầu `available_quantity_kg > 0` hoặc nhận số lượng mới `> 0`). Mã: `200`, `403`, `409`, `422`.
  - `POST /api/v1/farmer/supply-listings/{listing}/close` — Kết thúc tin (`open|sold_out|draft|rejected|hidden -> closed`, đặt `closed_at = now()`). Mã: `200`, `403`, `409`.
  - `DELETE /api/v1/farmer/supply-listings/{listing}` — Xóa mềm chỉ khi `status = 'draft'` (chưa từng công khai). Mã: `204`, `403`, `409`.
- **Quyền & chống IDOR:**
  - `SupplyListingPolicy` kiểm tra `$listing->farm->owner_user_id === $user->id`.
  - Không cho truyền `raft_id` thuộc hộ nuôi khác (validate sở hữu trong FormRequest/Service → `422` hoặc `403`, tránh IDOR chéo bè!).
  - `status`, `farm_id`, `rejected_reason`, `published_at`, `closed_at` KHÔNG nằm trong `$fillable`.
  - Giá `reference_price` lưu `DECIMAL(15,0)`, khối lượng `DECIMAL(12,3)` — không dùng float PHP (dùng chuỗi thập phân/`bcmath` nếu cần so sánh).
- **Test cần có:**
  - Tạo tin (có và không có `raft_id`, có và không có `reference_price`), xác nhận hộ chưa xác minh tạo & gửi duyệt được; xác nhận `area_id` suy ra đúng từ bè/hộ; xác nhận đồng bộ `area_id` trong transaction khi `raft.area_id` thay đổi (tin gắn bè chưa `closed`) VÀ khi `farm.area_id` thay đổi (tin không gắn bè `raft_id IS NULL` chưa `closed`), tin `closed` giữ nguyên.
  - Khi bè chuyển sang `inactive`: tin `open` gắn bè đó tự chuyển `pending_review` và ghi lịch sử/audit, tin `closed` giữ nguyên; không cho dùng bè `inactive` khi tạo mới hoặc cập nhật `raft_id` của tin (`422`).
  - Validate `BR07`: `expected_quantity_kg <= 0`, `available_quantity_kg < 0`, `available_quantity_kg > expected_quantity_kg`, `reference_price < 0` → `422`; `CHECK` DB từ chối số âm.
  - Đầy đủ ca chuyển trạng thái hợp lệ và bất hợp lệ (`409`, ví dụ `draft -> open` bị cấm, `closed -> open` bị cấm, `pending_review -> open` phía farmer bị cấm).
  - IDOR: Farmer B không xem/sửa/gửi duyệt/đóng/xóa được tin của Farmer A (`403`); Farmer A không gắn được `raft_id` của Farmer B vào tin của mình.
  - Không ai khác ngoài `FARMER` gọi được `/farmer/supply-listings*` (`403`).
- **Cố ý không làm:** Tìm kiếm/lọc công khai (`S3-01`), chi tiết công khai (`S3-02`), upload ảnh (`2.8`), Admin duyệt tin (`2.9`).
- **Rủi ro:** Số thập phân khối lượng 3 chữ số lẻ (`DECIMAL(12,3)`) cần so sánh chính xác bằng `bcmath`/chuỗi thập phân (không dùng float PHP); đồng bộ `area_id` khi bè đổi khu vực phải bọc trong cùng `DB::transaction` (`S2-Q2`).
- **Độ lớn ước lượng:** **L** (~360–400 dòng).

---

### Lát 2.8 (ROADMAP: S2-08) — Ảnh tin đăng nguồn cung (`supply_images`)

- **Yêu cầu:** `FR16` (lưu hình ảnh nguồn cung), `NFR04`, `NFR05`.
- **Phụ thuộc:** Lát 2.7 (`supply_listings`). *(Đã chốt `S2-Q3`, `S2-Q7`: `JPG/JPEG/PNG/WEBP`, cấm `SVG`, tối đa 5 MB/ảnh và 8 ảnh/tin, lưu đường dẫn tương đối trên disk `public`, đổi tên UUID, kiểm MIME thật & nội dung ảnh ở server; thay đổi ảnh trên tin `open`/`sold_out` tự chuyển tin về `pending_review` để Admin duyệt lại.)*
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_supply_images_table`: `id`, `listing_id` (`BIGINT UNSIGNED`, FK `supply_listings.id ON DELETE CASCADE`), `url` (`VARCHAR(500)`), `cloudinary_public_id` (`VARCHAR(255) NULL`), `sort_order` (`SMALLINT DEFAULT 0`), `is_cover` (`TINYINT(1) DEFAULT 0`), `created_at` (`TIMESTAMP NULL`); `KEY idx_simg_listing (listing_id, sort_order)`.
- **Endpoint (tất cả thuộc `auth:sanctum`, `active`, `role:FARMER` + `SupplyListingPolicy::update`):**
  - `POST /api/v1/farmer/supply-listings/{listing}/images` (`throttle:supply-image-upload`) — Tải lên 1 hoặc nhiều ảnh (`multipart/form-data`), kiểm MIME thật (`image/jpeg`, `image/png`, `image/webp`) + `getimagesize()`, đổi tên UUID lưu đường dẫn tương đối vào disk `public` (`supply-images/{listing_id}/{uuid}.{ext}`). Ảnh đầu tiên của tin tự động đặt `is_cover = true`; tổng số ảnh của tin `<= 8`, mỗi ảnh `<= 5 MB`. Nếu tin đang `open`/`sold_out`, tự chuyển về `pending_review` trong cùng transaction (`S2-Q3`). Mã: `201`, `403`, `404`, `409` (tin đang `pending_review`/`closed`/`hidden`), `422` (sai định dạng/SVG, vượt dung lượng, vượt 8 ảnh), `429`.
  - `PATCH /api/v1/farmer/supply-listings/{listing}/images/{image}` — Đặt làm ảnh bìa (`is_cover = true` tự bỏ cờ `is_cover` các ảnh khác trong transaction) và/hoặc đổi `sort_order`; nếu tin đang `open`/`sold_out`, tự chuyển về `pending_review` (`S2-Q3`). Mã: `200`, `403`, `404` (`image` không thuộc `listing`), `409`, `422`.
  - `DELETE /api/v1/farmer/supply-listings/{listing}/images/{image}` — Xóa bản ghi DB trong transaction rồi xóa file vật lý trên disk `public`; nếu xóa ảnh đang là `is_cover`, tự chuyển `is_cover = true` sang ảnh kế tiếp theo `sort_order`; nếu tin đang `open`/`sold_out`, tự chuyển về `pending_review` (`S2-Q3`). Mã: `204`, `403`, `404`, `409`.
- **Quyền & chống IDOR:**
  - Kiểm tra cả sở hữu `$listing->farm->owner_user_id === $user->id` lẫn ràng buộc `$image->listing_id === $listing->id` (tránh IDOR sửa/xóa ảnh của tin khác qua đường dẫn lồng nhau).
- **Test cần có:**
  - Upload `jpg`/`png`/`webp` thành công trên `Storage::fake('public')`, tên file được đổi thành UUID, ảnh đầu tiên tự `is_cover = true`, `cloudinary_public_id = null`.
  - Từ chối SVG, PDF, PHP giả mạo đuôi `.jpg`, ảnh vượt 5 MB, vượt giới hạn số ảnh/tin (`422`).
  - Đổi ảnh bìa đảm bảo chỉ đúng 1 ảnh có `is_cover = true`; xóa ảnh bìa tự bầu ảnh kế tiếp và xóa file trên disk `public`.
  - IDOR: Farmer B không upload/đổi bìa/xóa ảnh tin Farmer A (`403`); truyền `image_id` thuộc tin khác của cùng Farmer → `404`.
  - Rate limit → `429`.
- **Cố ý không làm:** Tích hợp Cloudinary (Quyết định #2), xử lý cắt/nén ảnh bằng thư viện bên ngoài (chưa cài thư viện xử lý ảnh).
- **Rủi ro:** File rác nếu DB lỗi (dọn trong `catch`); quên chạy `php artisan storage:link` khi chạy thật trên dev (ghi rõ trong hướng dẫn chạy thử).
- **Độ lớn ước lượng:** **M** (~280–340 dòng).

---

### Lát 2.9 (ROADMAP: S2-10) — Admin kiểm duyệt tin đăng (`listing_reviews`)

- **Yêu cầu:** `US24`, `FR18`, `FR49`, `BR05`, `NFR14`, `AC16` (phần kiểm duyệt tin).
- **Phụ thuộc:** Lát 2.7 (`supply_listings`), Lát 2.4 (`audit_logs`), Lát 7A (Admin).
- **Migration cần tạo (khớp `sc_lobster_schema.sql`):**
  - `create_listing_reviews_table`: `id`, `listing_id` (`BIGINT UNSIGNED`, FK `supply_listings.id`), `admin_id` (`BIGINT UNSIGNED`, FK `users.id`), `action` (`VARCHAR(15)`), `reason` (`VARCHAR(500) NULL`), `created_at` (`TIMESTAMP NULL`); `KEY idx_lrev_listing (listing_id, created_at)`; `CHECK ck_lrev_action (action IN ('approve','reject','hide','unhide'))`.
- **Endpoint (tất cả thuộc `auth:sanctum`, `active`, `role:ADMIN`):**
  - `GET /api/v1/admin/supply-listings` — Hàng đợi & danh sách tin đăng cho Admin (phân trang, lọc `?status=...`, `?farm_id=...`, `?species_id=...`, `?area_id=...`). Mã: `200`, `403`, `422`.
  - `GET /api/v1/admin/supply-listings/{listing}` — Chi tiết tin đăng kèm ảnh, thông tin hộ nuôi, bè và lịch sử `listing_reviews`. Mã: `200`, `403`, `404`.
  - `POST /api/v1/admin/supply-listings/{listing}/approve` — Duyệt tin (`pending_review -> open`; đặt `published_at = now()`, xóa `rejected_reason`; ghi `listing_reviews(action='approve')` + `audit_logs`). Mã: `200`, `403`, `404`, `409`.
  - `POST /api/v1/admin/supply-listings/{listing}/reject` — Từ chối tin (`pending_review -> rejected`; `reason` **bắt buộc** 5–500 ký tự; lưu `rejected_reason`; ghi `listing_reviews(action='reject')` + `audit_logs`). Mã: `200`, `403`, `404`, `409`, `422`.
  - `POST /api/v1/admin/supply-listings/{listing}/hide` — Ẩn tin vi phạm (`open|sold_out -> hidden`; `reason` **bắt buộc** 5–500 ký tự; ghi `listing_reviews(action='hide')` + `audit_logs`). Mã: `200`, `403`, `404`, `409`, `422`.
  - `POST /api/v1/admin/supply-listings/{listing}/unhide` — Gỡ ẩn (`hidden -> open` nếu `available_quantity_kg > 0`, hoặc `hidden -> sold_out` nếu `available_quantity_kg = 0`; ghi `listing_reviews(action='unhide')` + `audit_logs`). Mã: `200`, `403`, `404`, `409`.
- **Quyền & chống IDOR:** Chỉ `ADMIN` (middleware `role:ADMIN`). Mọi thao tác bọc `DB::transaction` + `lockForUpdate()` trên dòng `supply_listings` và ghi đồng thời `listing_reviews` + `audit_logs`.
- **Test cần có:**
  - Admin duyệt `pending_review -> open` → ghi `published_at`, tạo `listing_reviews` + `audit_logs`.
  - Admin từ chối `pending_review -> rejected` có lý do → lưu `rejected_reason`, ghi `listing_reviews` + `audit_logs`; thiếu lý do → `422`.
  - Admin ẩn `open/sold_out -> hidden` có lý do; gỡ ẩn `hidden -> open` (khi `qty > 0`) và `hidden -> sold_out` (khi `qty = 0`).
  - Chuyển trạng thái sai (`draft -> approve`, `closed -> hide`, `open -> approve`) → `409`.
  - `FARMER`, `TRADER`, `CUSTOMER`, tài khoản `locked` bị chặn `403`; chưa đăng nhập `401`.
- **Cố ý không làm:** Giao diện Admin (Quyết định #3), thông báo tới hộ nuôi (Sprint 6), tìm kiếm công khai (Sprint 3).
- **Rủi ro:** Xung đột khi Admin duyệt đúng lúc hộ nuôi đóng tin → giải quyết bằng `lockForUpdate()`.
- **Độ lớn ước lượng:** **M** (~280–340 dòng).

---

### Lát 2.10 (ROADMAP: S2-11) — UI Hộ nuôi: Hồ sơ hộ nuôi & Quản lý bè nuôi

- **Yêu cầu:** `US05`, `US06`, `FR07`, `FR08`, `FR09`, `BR24`, `NFR07`, `NFR09`, `NFR15`, `AC03`, `AC04`.
- **Phụ thuộc:** Lát 2.3 (API hộ nuôi & bè), Lát 6C (đã xong).
- **Phạm vi giao diện (React JSX, `frontend/src/features/farm/`):**
  - Cập nhật thẻ chức năng trên `/ho-nuoi` dẫn tới `/ho-nuoi/ho-so-ho-nuoi` và `/ho-nuoi/be-nuoi`.
  - Màn hình **Hồ sơ hộ nuôi**: tải dữ liệu `GET /farmer/farm` + `GET /areas`; nếu chưa có thì hiển thị biểu mẫu khai báo lần đầu (`POST`), đã có thì cho cập nhật (`PATCH`); hiển thị nhãn trạng thái xác minh (`Chưa gửi / Chờ duyệt / Đã xác minh / Bị từ chối`) kèm nút dẫn sang màn hình xác minh.
  - Màn hình **Quản lý bè nuôi**: danh sách bè (lọc theo trạng thái, phân trang), biểu mẫu thêm/sửa bè (mã, tên, khu vực từ `GET /areas`, ghi chú, tọa độ tùy chọn kèm ghi chú rõ "tọa độ chính xác luôn ở chế độ riêng tư, không hiển thị công khai"), nút ngừng sử dụng / kích hoạt lại có bước xác nhận.
  - Đủ 4 trạng thái: đang tải, rỗng, lỗi (có nút thử lại), có dữ liệu; validate client + lỗi `422` server + chuyển focus vào ô lỗi đầu tiên; chạy Impeccable (`audit`, `harden`, `polish`, `detect` source & trang chạy) + rà checklist **UI/UX Pro Max**.
- **Test cần có (Vitest + Testing Library):** khai báo hộ lần đầu, sửa hộ, báo lỗi `422`, thêm/sửa/ngừng sử dụng bè, cảnh báo khi chưa có hồ sơ hộ nuôi mà vào trang bè, kiểm tra chỉ `FARMER` vào được route.
- **Cố ý không làm:** Bản đồ tương tác chọn tọa độ (Sprint 3), giao diện cho các vai trò khác.
- **Độ lớn ước lượng:** **M** (~350–400 dòng).

---

### Lát 2.11 (ROADMAP: S2-12) — UI Hộ nuôi: Gửi hồ sơ xác minh & xem trạng thái

- **Yêu cầu:** `US07`, `FR10`, `FR12`, `BR23`, `NFR05`, `NFR07`, `NFR09`.
- **Phụ thuộc:** Lát 2.5 (API xác minh), Lát 2.10 (UI hộ nuôi).
- **Phạm vi giao diện (`frontend/src/features/farm/` hoặc `verification/`):**
  - Route `/ho-nuoi/xac-minh` (chỉ `FARMER`).
  - Hiển thị trạng thái xác minh hiện tại bằng chữ + biểu tượng (không chỉ bằng màu — `CONVENTIONS` 6.5 #3): `Chưa gửi`, `Đang chờ duyệt`, `Đã xác minh`, `Bị từ chối` (kèm hiển thị rõ `review_note` lý do từ chối).
  - Khi ở trạng thái `Chưa gửi` hoặc `Bị từ chối`: biểu mẫu chọn tối đa 5 tệp (`jpg, png, pdf`, `<= 5 MB/tệp`), chọn `doc_type` cho từng tệp, kiểm tra loại/dung lượng ngay ở client trước khi gửi, vô hiệu nút gửi khi đang tải lên.
  - Hiển thị lịch sử các lần gửi và nút tải lại tài liệu đã gửi qua endpoint kiểm quyền (gửi kèm Bearer token qua `httpClient`, tạo blob URL tạm rồi giải phóng).
  - Chạy Impeccable + rà checklist **UI/UX Pro Max**.
- **Test cần có:** trạng thái `unsubmitted`/`pending`/`verified`/`rejected`, chặn gửi khi vượt 5 file hoặc quá 5 MB hoặc sai định dạng, gửi thành công cập nhật UI sang `pending`, hiển thị lý do từ chối và cho gửi lại, chống gửi đôi.
- **Cố ý không làm:** Giao diện Admin duyệt xác minh (Quyết định #3).
- **Độ lớn ước lượng:** **M** (~300–360 dòng).

---

### Lát 2.12 (ROADMAP: S2-13) — UI Hộ nuôi: Quản lý tin đăng nguồn cung & ảnh

- **Yêu cầu:** `US08`, `US09`, `FR13–FR17`, `BR06–BR08`, `NFR07`, `NFR09`, `AC06`, `AC07`.
- **Phụ thuộc:** Lát 2.7, Lát 2.8, Lát 2.10.
- **Phạm vi giao diện (`frontend/src/features/supply/`):**
  - Routes `/ho-nuoi/nguon-cung`, `/ho-nuoi/nguon-cung/tao-moi`, `/ho-nuoi/nguon-cung/:id/chinh-sua` (chỉ `FARMER`).
  - Danh sách tin của tôi: lọc theo trạng thái (`Nháp`, `Chờ duyệt`, `Đang mở`, `Tạm hết`, `Kết thúc`, `Bị từ chối`, `Bị ẩn`), phân trang, hiển thị rõ lý do từ chối nếu `rejected`.
  - Biểu mẫu tạo/sửa tin: chọn loại tôm (`GET /lobster-species`), kích cỡ (`GET /size-grades`), bè nuôi đang hoạt động (tùy chọn), tiêu đề, mô tả, số lượng dự kiến & còn lại (kg), ngày dự kiến thu hoạch, **giá tham khảo (VNĐ/kg — hiển thị rõ nhãn "Giá tham khảo, giá cuối cùng do hai bên thương lượng" theo `BR08`/`AC07`)**.
  - Khu vực quản lý ảnh tin đăng: tải lên (`jpg/png/webp`), đặt ảnh bìa, đổi thứ tự, xóa ảnh (có xác nhận).
  - Các nút chuyển trạng thái theo đúng máy trạng thái (`Gửi duyệt`, `Cập nhật số lượng`, `Đánh dấu tạm hết`, `Mở bán lại`, `Kết thúc tin` có xác nhận, `Xóa bản nháp` có xác nhận).
  - Chạy Impeccable + rà checklist **UI/UX Pro Max**.
- **Test cần có:** tạo tin nháp, hiển thị nhãn giá tham khảo, validate số lượng không âm, gửi duyệt, cập nhật số lượng, đánh dấu tạm hết/mở lại/kết thúc, upload/đặt ảnh bìa/xóa ảnh, hiển thị lý do bị từ chối, cảnh báo khi chưa có hồ sơ hộ nuôi.
- **Cố ý không làm:** Trang tìm kiếm/lọc công khai (`S3-04`), trang chi tiết công khai (`S3-05`), giao diện Admin duyệt tin (Quyết định #3).
- **Độ lớn ước lượng:** **L** (~380–450 dòng; nếu vượt 400 dòng khi vào bước Đặc tả sẽ tách thành `2.12A` danh sách + form tin đăng và `2.12B` quản lý ảnh + hành động trạng thái).

---

## 3. Máy trạng thái chi tiết & cơ chế đồng bộ nhất quán

### 3.1. Bảng chuyển trạng thái `verification_requests.status`

| Từ trạng thái | Sang trạng thái | Ai được chuyển | Endpoint | Điều kiện & Tác dụng phụ |
|---|---|---|---|---|
| *(chưa có)* | `pending` | `FARMER` (chủ hộ) | `POST /api/v1/farmer/verification-requests` | Hộ đã tạo `farms`; `farms.verification_status IN ('unsubmitted', 'rejected')`; có 1–5 tệp hợp lệ. Gán `submitted_at = now()`; `pending_farm_id = farm_id` (DB đảm bảo duy nhất); đồng bộ `farms.verification_status = 'pending'`; ghi `audit_logs`. |
| `pending` | `approved` | `ADMIN` | `POST /api/v1/admin/verification-requests/{id}/approve` | `review_note` tùy chọn. Gán `reviewed_by`, `reviewed_at`; `pending_farm_id` tự về `NULL`; đồng bộ `farms.verification_status = 'verified'`, `farms.verified_at = now()`; ghi `audit_logs`. |
| `pending` | `rejected` | `ADMIN` | `POST /api/v1/admin/verification-requests/{id}/reject` | `review_note` **bắt buộc** (5–500 ký tự). Gán `reviewed_by`, `reviewed_at`; `pending_farm_id` tự về `NULL`; đồng bộ `farms.verification_status = 'rejected'`, `farms.verified_at = NULL`; ghi `audit_logs`. |

- **Các chuyển trạng thái BỊ CẤM (trả `409`):** mọi chuyển đổi từ `approved` hoặc `rejected` sang bất kỳ trạng thái nào (mỗi bản ghi `verification_requests` sau khi xử lý là bất biến; gửi lại bằng cách tạo bản ghi `verification_requests` mới).

### 3.2. Máy trạng thái `farms.verification_status` & cơ chế giữ nhất quán với `verification_requests`

| Từ `farms.verification_status` | Sang `farms.verification_status` | Tác nhân kích hoạt | Giá trị `farms.verified_at` |
|---|---|---|---|
| *(tạo hộ mới)* | `unsubmitted` | `FARMER` tạo `farms` | `NULL` |
| `unsubmitted` | `pending` | `FARMER` gửi `verification_requests` | `NULL` |
| `rejected` | `pending` | `FARMER` gửi `verification_requests` mới | `NULL` |
| `pending` | `verified` | `ADMIN` duyệt request `pending` | `now()` |
| `pending` | `rejected` | `ADMIN` từ chối request `pending` | `NULL` |

**Cơ chế bảo đảm nhất quán tuyệt đối (không lệch giữa cột cache `farms.verification_status` và bảng `verification_requests`):**
1. **Một cửa ghi duy nhất (`Single Writer`):** Chỉ duy nhất `VerificationService` (khi gửi/duyệt/từ chối) được phép ghi `farms.verification_status` và `farms.verified_at`. `FarmService::update()` không chạm 2 cột này; cả 2 cột không nằm trong `Farm::$fillable`.
2. **Giao dịch + Khóa hàng (`Transaction + Row Lock`):** Mọi thao tác gửi, duyệt, từ chối đều bọc trong `DB::transaction(...)` và khóa bi quan `Farm::whereKey($farmId)->lockForUpdate()->firstOrFail()` (kèm `lockForUpdate()` trên `verification_requests` khi duyệt/từ chối). Nếu một trong hai bảng lỗi, toàn bộ rollback.
3. **Bảo vệ ở tầng CSDL:** Cột sinh `pending_farm_id` kết hợp `UNIQUE KEY uq_verif_one_pending (pending_farm_id)` ngăn hoàn toàn khả năng tồn tại 2 hồ sơ `pending` đồng thời kể cả khi có 2 request song song; nếu có race condition vượt qua lớp kiểm tra ứng dụng, lỗi `UniqueConstraintViolationException` được bắt và chuyển thành `409`.
4. **Hộ đã `verified` không thể tự gửi hồ sơ mới:** Chặn trả `409` ở tầng Service để tránh ghi đè ngược `verified -> pending`.

### 3.3. Bảng chuyển trạng thái `supply_listings.status`

| Từ trạng thái | Sang trạng thái | Ai được chuyển | Endpoint | Điều kiện & Tác dụng phụ |
|---|---|---|---|---|
| *(chưa có)* | `draft` | `FARMER` (chủ hộ) | `POST /api/v1/farmer/supply-listings` | Hộ đã có `farms`; `expected_quantity_kg > 0`, `0 <= available_quantity_kg <= expected_quantity_kg` (`S2-Q4`). |
| `draft` | `pending_review` | `FARMER` (chủ tin) | `POST /api/v1/farmer/supply-listings/{id}/submit` | `available_quantity_kg > 0`; xóa `rejected_reason`. |
| `rejected` | `pending_review` | `FARMER` (chủ tin) | `POST /api/v1/farmer/supply-listings/{id}/submit` | Sau khi hộ nuôi sửa tin; `available_quantity_kg > 0`; xóa `rejected_reason`. |
| `pending_review` | `open` | `ADMIN` | `POST /api/v1/admin/supply-listings/{id}/approve` | Đặt `published_at = now()`, xóa `rejected_reason`; ghi `listing_reviews(approve)` + `audit_logs`. |
| `pending_review` | `rejected` | `ADMIN` | `POST /api/v1/admin/supply-listings/{id}/reject` | `reason` **bắt buộc**; lưu `rejected_reason`; ghi `listing_reviews(reject)` + `audit_logs`. |
| `open`, `sold_out` | `pending_review` | `FARMER` (chủ tin) | `PATCH /api/v1/farmer/supply-listings/{id}` hoặc `POST/PATCH/DELETE .../images*` | *(Đã chốt `ADR-0004`, `S2-Q3`)* Tự chuyển khi sửa nội dung cốt lõi (`title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price`) hoặc thay đổi hình ảnh để đảm bảo `BR05`. |
| `open` | `pending_review` | `FARMER` (chủ bè) | `POST /api/v1/farmer/rafts/{raft}/deactivate` | *(Đã chốt `ADR-0004`)* Khi bè chuyển `inactive`, mọi tin đang `open` gắn bè đó tự chuyển về `pending_review` trong cùng transaction (kèm ghi nhận lịch sử/audit) để Admin kiểm tra lại; tin đã `closed` giữ nguyên. |
| `open` | `sold_out` | `FARMER` (chủ tin) | `POST .../mark-sold-out` hoặc tự động qua `PATCH .../quantity` khi `available_quantity_kg = 0` | *(Đã chốt `S2-Q4`)* `BR06`, `BR07`. |
| `sold_out` | `open` | `FARMER` (chủ tin) | `POST /api/v1/farmer/supply-listings/{id}/reopen` | Yêu cầu `available_quantity_kg > 0` (giữ hoặc truyền số lượng mới `> 0`). |
| `open`, `sold_out` | `hidden` | `ADMIN` | `POST /api/v1/admin/supply-listings/{id}/hide` | `reason` **bắt buộc**; ghi `listing_reviews(hide)` + `audit_logs`. |
| `hidden` | `open` hoặc `sold_out` | `ADMIN` | `POST /api/v1/admin/supply-listings/{id}/unhide` | Về `open` nếu `available_quantity_kg > 0`, ngược lại về `sold_out`; ghi `listing_reviews(unhide)` + `audit_logs`. |
| `draft`, `rejected`, `open`, `sold_out`, `hidden` | `closed` | `FARMER` (chủ tin) | `POST /api/v1/farmer/supply-listings/{id}/close` | Đặt `closed_at = now()`. Trạng thái kết thúc (terminal). |

- **Trạng thái công khai (Sprint 3):** Chỉ duy nhất `status = 'open'` (và `deleted_at IS NULL`) được hiển thị cho người mua tìm kiếm (`BR05`).
- **Chuyển đổi BỊ CẤM (trả `409`):** `closed -> bất kỳ trạng thái nào`; `FARMER` tự chuyển `draft -> open` hoặc `hidden -> open`; `ADMIN` gọi `approve`/`reject` trên tin không ở `pending_review`; `ADMIN` gọi `hide` trên tin `draft`/`closed`.

---

## 4. Các điểm mơ hồ / mâu thuẫn giữa PRD, SDPS, Schema và Quy ước

| # | Điểm mơ hồ / mâu thuẫn | Nguồn liên quan | Hướng xử lý / Quyết định |
|---|---|---|---|
| 1 | **`area_id` xuất hiện ở cả 3 bảng `farms`, `rafts`, `supply_listings`:** Schema ghi `supply_listings.area_id` là denormalize từ bè/hộ, nhưng chưa chốt khi tin chọn `raft_id` thì client có được gửi `area_id` tự do không, và khi bè (hoặc hộ) đổi `area_id` thì các tin đã tạo có tự cập nhật không. | `sc_lobster_schema.sql` (dòng 114, 135, 198), `FR09`, `FR23` | **Đã chốt (`ADR-0004`, `S2-Q2`):** Server tự suy ra `listing.area_id` (`raft.area_id` nếu có `raft_id`, ngược lại `farm.area_id`), không cho client ghi đè. Đồng bộ `area_id` cho các tin chưa `closed` trong cùng transaction khi `raft.area_id` đổi (tin gắn bè) **và** khi `farm.area_id` đổi (tin không gắn bè `raft_id IS NULL`); giữ nguyên tin `closed` như lịch sử. |
| 2 | **Sửa tin đang `open` / `sold_out`:** `FR14` cho phép sửa tin, nhưng `BR05` bắt buộc chỉ tin được duyệt mới công khai. Nếu cho sửa thẳng tiêu đề/mô tả/loại tôm/giá khi đang `open`, người bán có thể lách kiểm duyệt. | `PRD FR14, FR15, BR05, BR06` | **Đã chốt (`S2-Q3`):** (a) Các trường số lượng và `expected_harvest_date` sửa thẳng không mất trạng thái `open`/`sold_out`. (b) Sửa nội dung cốt lõi (`title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price`) hoặc thay đổi hình ảnh khi tin đang `open`/`sold_out` sẽ tự chuyển về `pending_review` để Admin duyệt lại. Cấm sửa nội dung tin `pending_review`/`closed`/`hidden`. |
| 3 | **`available_quantity_kg = 0` và quan hệ với `expected_quantity_kg`:** Schema chỉ kiểm `expected_quantity_kg > 0 AND available_quantity_kg >= 0`, không ràng buộc `available_quantity_kg <= expected_quantity_kg` và chưa nêu khi cập nhật về `0` có tự chuyển `sold_out` không. | `sc_lobster_schema.sql` (dòng 223), `FR15`, `FR17`, `BR06`, `BR07` | **Đã chốt (`S2-Q4`):** Khi tin `open` được cập nhật `available_quantity_kg = 0`, tự chuyển `sold_out` (muốn mở lại phải có `available_quantity_kg > 0`). Ràng buộc ở tầng ứng dụng `available_quantity_kg <= expected_quantity_kg`. |
| 4 | **Hạn chế của `FULLTEXT KEY ft_listing_text (title, description) WITH PARSER ngram`:** MySQL 8 hỗ trợ `ngram`, nhưng tìm kiếm tiếng Việt không dấu/có dấu có thể nhạy cảm với `ngram_token_size=2` và collation; ngoài ra trên SQLite (nếu ai đó đổi driver test) sẽ lỗi cú pháp. | `sc_lobster_schema.sql` (dòng 216), `FR19`, `NFR02` | **Giữ đúng schema & theo dõi ở Sprint 3:** Giữ nguyên `FULLTEXT ... WITH PARSER ngram` trong migration Lát 2.7 đúng schema (dự án test trực tiếp trên MySQL 8 `sc_lobster_test`). Kiểm nghiệm `EXPLAIN` và xử lý dấu tiếng Việt tại Sprint 3 (`S3-01`, `S3-07`). |
| 5 | **Quyền Admin xem/tải `verification_documents`:** Cần làm rõ phạm vi tải tệp xác minh của Admin và việc ghi vết khi xem tài liệu nhạy cảm. | `BR23`, `NFR05`, `NFR14`, `CONVENTIONS.md` mục 3 | **Thống nhất theo QĐ #2 & NFR05:** Chỉ chủ hộ sở hữu và `ADMIN` được tải qua `GET /api/v1/verification-documents/{document}/download`. Mọi lượt tải của Admin đều ghi `audit_logs` (`verification.document.view`, không lưu nội dung tệp hay `storage_path`). |
| 6 | **Xóa mềm (`deleted_at`) với dữ liệu đang có tham chiếu (`farms`, `rafts`, `supply_listings`):** Bảng `farms` có `UNIQUE(owner_user_id)` và `rafts` có `UNIQUE(farm_id, code)` sẽ va chạm với bản ghi đã xóa mềm; xóa mềm bè đang gắn tin `open` hoặc xóa mềm tin đã công khai làm đứt tham chiếu. | `sc_lobster_schema.sql` (dòng 120–122, 143–145, 211), `FR08` | **Đã chốt (`ADR-0004`, `S2-Q5`):** (a) Không mở API xóa `farms` ở Sprint 2. (b) Không mở API xóa `rafts`, dùng `active`/`inactive`; khi bè chuyển `inactive`, các tin đang `open` gắn bè đó tự chuyển về `pending_review` trong cùng transaction (kèm ghi nhận lịch sử/audit), tin `closed` giữ nguyên, và cấm dùng bè `inactive` khi tạo/cập nhật tin mới. (c) Với `supply_listings`: chỉ cho xóa mềm khi `status = 'draft'`; tin đã công khai chỉ được chuyển `closed`. |
| 7 | **`rafts.location_visibility` (`area_only \| exact`) mâu thuẫn nhẹ giữa schema và `CONVENTIONS.md`:** Schema cho phép giá trị `'exact'`, `NFR15` nói "nếu chưa được chủ sở hữu cho phép và chưa có chính sách phù hợp", trong khi `CONVENTIONS.md` mục 3 cấm tuyệt đối trả `rafts.latitude/longitude` ra Resource công khai. | `sc_lobster_schema.sql` (dòng 138, 149), `CONVENTIONS.md` mục 3, `BR24`, `NFR15` | **Đã chốt (`S2-Q6`):** Khóa cứng `location_visibility = 'area_only'` ở tầng API trong MVP (vẫn giữ cột và `CHECK` đúng schema; chủ hộ được quản lý tọa độ riêng tư nhưng tuyệt đối không trả tọa độ chính xác qua API công khai). |
| 8 | **Tên disk `private` trong schema vs `config/filesystems.php`:** Schema dùng `DEFAULT 'private'`, còn Laravel 12 mặc định chỉ có disk `local` (`root => storage/app/private`, `serve => true`). | `sc_lobster_schema.sql` (dòng 178), `backend/config/filesystems.php` | **Thống nhất theo QĐ #2:** Thêm disk `'private'` với `'root' => storage_path('app/private')`, `'serve' => false`, `'visibility' => 'private'`. |
| 9 | **Định dạng lưu `supply_images.url` khi không dùng Cloudinary:** Nếu lưu nguyên URL tuyệt đối `http://localhost:8000/storage/...` vào DB, khi đổi domain/HTTPS sẽ vỡ toàn bộ ảnh cũ. | `sc_lobster_schema.sql` (dòng 230–231), Quyết định #2 | **Đã chốt (`S2-Q7`):** Lưu đường dẫn tương đối (`supply-images/{listing_id}/{uuid}.jpg`) trong cột `url`, giữ `cloudinary_public_id = NULL`, và ghép URL đầy đủ tại `SupplyImageResource` bằng `Storage::disk('public')->url(...)`. |
| 10 | **Hộ nuôi đã `verified` sửa thông tin định danh (`name`, `representative_name`, `address`, `area_id`):** PRD/Schema không nói rõ sửa xong có bị mất dấu `verified` hay không. | `PRD FR07, FR10–FR12` | **Đã chốt (`S2-Q8`):** Giữ nguyên `verified` và bắt buộc ghi `audit_logs` với action `farm.updated_after_verified` kèm `old_values`/`new_values`. |
| 11 | **Bộ loại tài liệu bắt buộc khi gửi xác minh (`doc_type`):** PRD mục 11 ghi "chưa quyết định"; schema chỉ chú thích `id_card \| license \| raft_photo \| other`. | `PRD` mục 11, `sc_lobster_schema.sql` (dòng 177) | **Đã chốt (`S2-Q8`):** Validate `doc_type` thuộc 4 mã `id_card \| license \| raft_photo \| other`, yêu cầu tối thiểu 1 và tối đa 5 tệp/lần gửi; chưa bắt buộc phải có đủ từng loại. |
| 12 | **Khác biệt SDPS vs PRD v1.1 (hệ mã FR & bật/tắt kiểm duyệt):** SDPS mục 4.2/21 nhắc chế độ bật/tắt kiểm duyệt và bảng `system_settings`; SDPS dùng mã FR lệch PRD từ FR04 trở đi. | `SDPS` mục 4.2, 21, Phụ lục D3; `PRD v1.1`; `ROADMAP.md` Q6 | **Đã giải quyết theo QĐ #3:** MVP luôn kiểm duyệt mọi tin đăng (không tạo `system_settings`) và thống nhất dùng hệ mã **PRD v1.1** cho toàn bộ kế hoạch, code và test. |

---

## 5. Trạng thái quyết định `S2-Q1` – `S2-Q8` & mẫu dữ liệu danh mục

### 5.1. Bảng quyết định chính thức

| Mã | Trạng thái | Quyết định đã chốt / Hiện trạng | Chặn lát |
|---|---|---|---|
| **S2-Q1** | **Đã chốt** | Chốt đủ 3 bảng tại `docs/data/sprint2_catalog_proposal.json` (và phân tích nguồn tại `docs/data/SPRINT2_CATALOG_RESEARCH.md`): (1) `areas`: 5 ĐVHC cấp xã 2025 (`PHUONG_XUAN_DAI`, `PHUONG_SONG_CAU`, `XA_XUAN_THO`, `XA_XUAN_CANH`, `XA_XUAN_LOC`), `level='ward'`, `parent_code=NULL`, `latitude/longitude=NULL`, không có `SONG_CAU` cấp huyện và chưa đưa tiểu vùng nuôi; (2) `lobster_species`: 2 loài chủ lực MVP (`TOM_HUM_BONG`, `TOM_HUM_XANH`); (3) `size_grades`: **Phương án B (8 hạng liên tiếp theo gram)**: `UNDER_200G` (1–199), `G200_299` (200–299), `G300_399` (300–399), `G400_499` (400–499), `G500_699` (500–699), `G700_999` (700–999), `G1000_1999` (1000–1999), `G2000_UP` (≥ 2000, `max=NULL`). | Không còn chặn (`2.1`) |
| **S2-Q2** | **Đã chốt (`ADR-0004`)** | Server tự suy `supply_listings.area_id` từ bè nếu có `raft_id`, ngược lại lấy từ `farms.area_id`; không cho client ghi đè. Đồng bộ các tin chưa `closed` trong cùng transaction khi `raft.area_id` thay đổi (tin gắn bè) **và** khi `farm.area_id` thay đổi (tin không gắn bè `raft_id IS NULL`). | Không còn chặn (`2.2`, `2.7`) |
| **S2-Q3** | **Đã chốt (`ADR-0004`)** | Tin `open`/`sold_out` sửa trực tiếp các trường số lượng và `expected_harvest_date`. Sửa `title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price` hoặc thay đổi hình ảnh thì tự chuyển về `pending_review` để Admin duyệt lại. Cấm sửa nội dung tin `pending_review`, `closed`, `hidden`. | Không còn chặn (`2.7`, `2.8`) |
| **S2-Q4** | **Đã chốt (`ADR-0004`)** | Khi `available_quantity_kg = 0`, tin `open` tự chuyển `sold_out`. Muốn mở lại (`reopen`) phải có `available_quantity_kg > 0`. Ràng buộc `available_quantity_kg <= expected_quantity_kg` ở tầng ứng dụng. | Không còn chặn (`2.7`) |
| **S2-Q5** | **Đã chốt (`ADR-0004`)** | Không cung cấp API xóa bè; dùng `active`/`inactive`. Khi bè chuyển `inactive`, các tin đang `open` gắn bè đó phải chuyển về `pending_review` trong cùng transaction (kèm lịch sử/audit); tin đã `closed` giữ nguyên; không cho phép dùng bè `inactive` để tạo hoặc cập nhật tin đăng mới. Tin đăng chỉ xóa mềm khi `draft`; tin đã công khai chỉ chuyển `closed`. | Không còn chặn (`2.3`, `2.7`) |
| **S2-Q6** | **Đã chốt (`ADR-0004`)** | Khóa cứng `rafts.location_visibility = 'area_only'` trong MVP. Chủ hộ được quản lý tọa độ riêng tư nhưng tuyệt đối không trả tọa độ chính xác qua API công khai. | Không còn chặn (`2.3`) |
| **S2-Q7** | **Đã chốt (`ADR-0003`)** | Ảnh tin đăng (`supply_images`) nhận `JPG/JPEG/PNG/WEBP`, tối đa **5 MB/ảnh** và **8 ảnh/tin**, cấm `SVG`; lưu disk `public`, đổi tên UUID, lưu đường dẫn tương đối; kiểm MIME thật và nội dung ảnh ở server. | Không còn chặn (`2.8`) |
| **S2-Q8** | **Đã chốt (`ADR-0004`)** | Hộ đã `verified` sửa thông tin định danh vẫn giữ `verified`, nhưng bắt buộc ghi `audit_logs` với action `farm.updated_after_verified`. Hồ sơ xác minh yêu cầu tối thiểu 1, tối đa 5 tệp thuộc `id_card`, `license`, `raft_photo`, `other`; chưa bắt buộc phải có đủ từng loại. | Không còn chặn (`2.2`, `2.5`, `2.6`) |

### 5.2. Mẫu biểu dữ liệu `S2-Q1` chờ chủ dự án điền và xác nhận (trước Lát 2.1)

> **Lưu ý:** Các dòng dưới đây là **khung mẫu trống** (KHÔNG phải dữ liệu chính thức). Bạn có thể điền trực tiếp tại 3 bảng này hoặc điền vào file JSON mẫu [`docs/data/sprint2_catalog_template.json`](./data/sprint2_catalog_template.json) rồi xác nhận để AI nạp đúng nguyên văn vào `CatalogSeeder` (idempotent theo `code`). Khu vực nào chưa có tọa độ tâm xác thực bắt buộc để `NULL`.

#### Bảng A — `areas` (Khu vực nuôi thuộc Sông Cầu)
- Quy tắc cột: `code` (`VARCHAR(30)`, duy nhất, chữ IN HOA không dấu + `_`); `name` (`VARCHAR(120)`); `level` (`district` | `ward` | `zone`); `parent_code` (`code` của khu vực cha hoặc để trống nếu cấp cao nhất); `latitude` (`DECIMAL(10,7)` hoặc `NULL`); `longitude` (`DECIMAL(10,7)` hoặc `NULL`).

| code | name | level | parent_code | latitude | longitude |
|---|---|---|---|---|---|
| `<MA_KHU_VUC_CHA>` | `<Tên khu vực cấp trên>` | `district` | *(trống)* | `NULL` | `NULL` |
| `<MA_PHUONG_XA_1>` | `<Tên phường/xã/vịnh/đầm 1>` | `ward` / `zone` | `<MA_KHU_VUC_CHA>` | `NULL` | `NULL` |
| `<MA_PHUONG_XA_2>` | `<Tên phường/xã/vịnh/đầm 2>` | `ward` / `zone` | `<MA_KHU_VUC_CHA>` | `NULL` | `NULL` |

#### Bảng B — `lobster_species` (Loại tôm hùm)
- Quy tắc cột: `code` (`VARCHAR(30)`, duy nhất); `name` (`VARCHAR(100)`); `scientific_name` (`VARCHAR(150)` hoặc `NULL`); `description` (`VARCHAR(500)` hoặc `NULL`); `sort_order` (số nguyên tăng dần: `1, 2, ...`).

| code | name | scientific_name | description | sort_order |
|---|---|---|---|---|
| `<MA_LOAI_1>` | `<Tên loại tôm 1>` | `<Tên khoa học hoặc NULL>` | `<Mô tả ngắn hoặc NULL>` | `1` |
| `<MA_LOAI_2>` | `<Tên loại tôm 2>` | `<Tên khoa học hoặc NULL>` | `<Mô tả ngắn hoặc NULL>` | `2` |

#### Bảng C — `size_grades` (Phân hạng kích cỡ)
- Quy tắc cột: `code` (`VARCHAR(30)`, duy nhất); `name` (`VARCHAR(100)`, nhãn hiển thị cho hộ nuôi & người mua); `min_weight_g` (gram, số nguyên `>= 0` hoặc `NULL`); `max_weight_g` (gram, `>= min_weight_g` hoặc `NULL` cho hạng lớn nhất); `sort_order` (`1, 2, ...`).

| code | name | min_weight_g | max_weight_g | sort_order |
|---|---|---|---|---|
| `<MA_SIZE_1>` | `<Tên hiển thị kích cỡ 1>` | `<số gram hoặc NULL>` | `<số gram hoặc NULL>` | `1` |
| `<MA_SIZE_2>` | `<Tên hiển thị kích cỡ 2>` | `<số gram hoặc NULL>` | `<số gram hoặc NULL>` | `2` |
| `<MA_SIZE_3>` | `<Tên hiển thị kích cỡ 3>` | `<số gram hoặc NULL>` | `NULL` | `3` |

---

## 6. Kiểm soát bảo mật riêng của Sprint 2

### 6.1. Upload tệp an toàn (Tài liệu xác minh & Ảnh tin đăng — xem `ADR-0003`)
- **Kiểm tra MIME thật & nội dung tệp ở phía server:** Kiểm tra nội dung thực tế qua `finfo` (`mimetypes:image/jpeg,image/png,application/pdf` cho xác minh; `mimetypes:image/jpeg,image/png,image/webp` + kiểm tra nội dung ảnh qua `getimagesize()` cho ảnh tin đăng và ảnh xác minh), **không** dựa vào phần mở rộng hay header `Content-Type` từ client. Cấm tuyệt đối `image/svg+xml`, `text/html`, file thực thi hoặc tệp giả mạo đuôi.
- **Đổi tên tệp & tách thư mục:** Tên tệp lưu trên đĩa sinh bằng `Str::uuid()` + phần mở rộng chuẩn hóa từ MIME thật; không dùng `original_name` để tạo đường dẫn (chống Path Traversal). `original_name` được lọc ký tự điều khiển và chỉ dùng cho metadata / header `Content-Disposition: attachment`.
- **Phân tách lưu trữ & kiểm quyền bắt buộc (`NFR05`):**
  - Tài liệu xác minh: disk `'private'` (`storage/app/private`, `'serve' => false`), KHÔNG đặt trong `public/`. Lưu ý: `'serve' => false` chỉ là lớp phòng vệ hạ tầng, **không thay thế** việc kiểm tra xác thực (`auth:sanctum`, `active`) và phân quyền (`FARMER` chỉ xem tài liệu hộ mình; `ADMIN` xem theo quyền quản trị và bắt buộc ghi `audit_logs`) tại endpoint tải xuống kèm header `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`.
  - Ảnh tin đăng: disk `'public'` (`storage/app/public/supply-images/...`), lưu đường dẫn tương đối trong DB.
- **Giới hạn kích thước, số lượng & cấu hình PHP (`ADR-0003`):**
  - Tài liệu xác minh: `<= 5 MB/tệp`, `1–5 tệp/lần gửi`. Ảnh tin đăng: `<= 5 MB/ảnh`, tối đa `8 ảnh/tin`.
  - Cấu hình PHP bắt buộc: `upload_max_filesize >= 5M` (khuyến nghị `6M`), `post_max_size >= 50M` (đủ tải đồng thời 8 ảnh × 5 MB + overhead multipart; không dùng `30M`), `max_file_uploads >= 8`.

### 6.2. Ma trận kiểm thử chống IDOR & phân quyền (bắt buộc có test tự động cho từng endpoint)

| Endpoint | Quyền hợp lệ | Ca test IDOR / leo quyền bắt buộc |
|---|---|---|
| `GET/POST/PATCH /api/v1/farmer/farm` | `FARMER` | Farmer B không thấy/sửa farm Farmer A; client gửi `owner_user_id`/`verification_status`/`verified_at` bị bỏ qua; `TRADER`/`CUSTOMER`/`ADMIN` → `403`; `locked` → `403`. |
| `GET/PATCH/POST /api/v1/farmer/rafts/{raft}*` | `FARMER` (chủ bè) | Farmer B truy cập/sửa/ngừng dùng bè Farmer A → `403`; `TRADER`/`CUSTOMER`/`ADMIN` → `403`. |
| `GET/POST /api/v1/farmer/verification*` | `FARMER` (chủ hộ) | Farmer B không thấy trạng thái/lịch sử hộ Farmer A; không gửi đè lên hộ người khác; `TRADER`/`CUSTOMER`/`ADMIN` → `403`. |
| `GET /api/v1/verification-documents/{document}/download` | Chủ hộ sở hữu HOẶC `ADMIN` | Farmer B tải tài liệu Farmer A → `403`; `TRADER`/`CUSTOMER` → `403`; Guest → `401`; `locked` → `403`. |
| `GET/POST /api/v1/admin/verification-requests*` | `ADMIN` | `FARMER` (kể cả chủ hồ sơ), `TRADER`, `CUSTOMER` → `403`; Admin `locked` → `403`. |
| `GET/POST/PATCH/DELETE /api/v1/farmer/supply-listings/{listing}*` | `FARMER` (chủ tin) | Farmer B xem/sửa/gửi duyệt/đóng/xóa tin Farmer A → `403`; Farmer A gắn `raft_id` của Farmer B khi tạo/sửa tin → bị chặn (`422`/`403`); Farmer cố đặt `status=open` trực tiếp → bị bỏ qua/chặn. |
| `POST/PATCH/DELETE /api/v1/farmer/supply-listings/{listing}/images*` | `FARMER` (chủ tin) | Farmer B upload/đổi bìa/xóa ảnh tin Farmer A → `403`; Farmer A truyền `image_id` thuộc tin khác của mình → `404`. |
| `GET/POST /api/v1/admin/supply-listings*` | `ADMIN` | `FARMER`, `TRADER`, `CUSTOMER` → `403`; Admin `locked` → `403`. |

### 6.3. Bảo vệ riêng tư tọa độ bè & tài liệu xác minh trong Resource
- Mọi Resource dùng chung/công khai (`RaftPublicSummaryResource`, `AreaResource`, `SupplyListingPublicResource` ở Sprint 3) **tuyệt đối không** đưa `rafts.latitude`, `rafts.longitude`, `verification_documents`, `storage_path`.
- Có test tự động `assertJsonMissingPath` kiểm tra không rò rỉ `storage_path`, `storage_disk`, `latitude`, `longitude` ở các Resource tương ứng.

### 6.4. Rate Limit & Nhật ký kiểm toán (`NFR14`)
- **Rate limit (tách riêng 2 luồng upload, cấu hình được qua `config/` — `ADR-0003`):**
  - `throttle:verification-upload`: cấu hình khởi điểm đề xuất **10 yêu cầu / 15 phút / tài khoản** (có thể điều chỉnh theo tải thực tế qua config/env).
  - `throttle:supply-image-upload`: cấu hình khởi điểm đề xuất **30 yêu cầu / 10 phút / tài khoản** (có thể điều chỉnh theo tải thực tế qua config/env).
  - Trả `429` JSON tiếng Việt thống nhất như `throttle:login`.
- **Audit (`audit_logs`):** Ghi vết đầy đủ `actor_user_id`, `action`, `entity_type`, `entity_id`, `old_values`, `new_values`, `ip_address` cho: `farm.verification.submit`, `farm.verification.approve`, `farm.verification.reject`, `farm.verification.document.view` (bắt buộc mọi lần Admin tải), `farm.updated_after_verified`, `raft.deactivated` / `listing.returned_to_pending_review` (khi bè chuyển `inactive` làm tin `open` quay về `pending_review`), `listing.approve`, `listing.reject`, `listing.hide`, `listing.unhide`. Không log token, mật khẩu, nội dung tệp hay SĐT đầy đủ vào log hệ thống.
