# Kế hoạch Sprint 4 — các lát API còn lại (S4-02 → S4-06)

> **Loại tài liệu:** KẾ HOẠCH (không code, không migration, không sửa test/spec). Mọi quyết định nghiệp vụ mới nằm ở Mục 9 và **chờ chủ dự án chốt**; sau khi chốt sẽ ghi ADR-0006 (CONVENTIONS mục 12) rồi mới bắt đầu lát đầu tiên.
> Cập nhật: 17/12/2026 · Cơ sở: `S4-01` đã `Xong` (`c0b89ad`, `814b753`, `4062edd`).

---

## 0. Nguồn đã đọc và ghi chú về phạm vi đọc

| Nguồn | Phạm vi đã đọc |
|---|---|
| `CONVENTIONS.md` | Mục 0–3 đầy đủ (code sạch, backend, DB/Eloquent, API, lỗi/log, bảo mật), mục 11–12 (ADR). Mục 4–10 (frontend/UI/test) không đọc lại vì kế hoạch này chỉ về API |
| `AI_WORKFLOW.md` | Mục 1–4 (quy tắc vàng, chu trình, sự cố, DoD), mục 5–6 (PROGRESS, mẫu báo cáo) |
| `docs/PROGRESS.md`, `docs/ROADMAP.md`, `docs/API_RFQ.md` | Đầy đủ |
| Code | `RfqService`, `StoreRfqRequest`, `RfqResource`, `Rfq`, `AuditLogService`, `AuditLogEntry`, `AdminSupplyListingService` (mẫu khóa hàng + chuyển trạng thái + audit), `SupplyListingPolicy`, `DecimalQuantity`, `bootstrap/app.php` (map exception → HTTP), `routes/api.php`, `routes/console.php`, `AppServiceProvider` (rate limiter), `config/rfq.php`, `EnsureUserHasRole`; tên action audit tải tài liệu trong `VerificationService` |
| PRD v1.1 | `US13–US18`, `FR26–FR32`, `BR09–BR13`, `BR23`, `AC09`, `AC10` (trích từ docx) |
| SDPS v1.1 | Mục 11.4 (API RFQ/Quotation), 11.5 (Order), Phụ lục B4 (trạng thái RFQ/báo giá) |
| Schema | `rfqs`, `quotations`, `orders` (chỉ đầu ra của `S4-06`), `audit_logs` — `docs/database/sc_lobster_schema.sql` |
| Đặc tả UI | `ui_spec_sprint4_*` (đọc hết), `ui_spec_sprint5_*` (đọc hết), `ui_spec_sprint6_*` (chỉ đọc phần liên quan RFQ/thông báo/tải tài liệu bằng tìm kiếm từ khóa, không đọc toàn bộ) |

**Lưu ý đường dẫn:** yêu cầu ghi `docs/ui-specs/ui_spec_sprint4_*.md`, thực tế 3 file nằm ở `docs/ui_spec_sprint{4,5,6}_*.md` (không có thư mục `ui-specs`). Kế hoạch dùng đường dẫn thực tế.

---

## 1. Hiện trạng nền (sự thật đã kiểm chứng trong repo)

1. `rfqs` đã có (migration `2026_12_16_000001`), RFQ tạo thẳng `sent`, `expires_at = sent_at + 7 ngày`. **Chưa** có bảng `quotations`, không có enum/model báo giá.
2. **Schema không có bảng "thỏa thuận" (agreement).** Thỏa thuận = một dòng `quotations` có `status='accepted'` + `rfqs.status='accepted'`. `orders.quotation_id` có `UNIQUE (uq_orders_quotation)` nên "một thỏa thuận → một đơn" đã được DB bảo vệ ở Sprint 5. `S4-06` **không cần bảng mới**.
3. `quotations` **không có `updated_at`**, có `responded_by/responded_at/status` → "bất biến" nghĩa là **nội dung thương mại bất biến** (đơn giá, số lượng, điều khoản, ghi chú, ngày giao, hạn hiệu lực, người gửi, `version_no`); chỉ 3 cột vòng đời (`status`, `responded_by`, `responded_at`) được đổi đúng một lần khi bên nhận phản hồi. Model phải chặn sửa/xóa các cột còn lại (cùng cách `AuditLog`/`ListingReview`).
4. `quotations` **không có cột lý do từ chối**, `rfqs` không có cột lý do hủy/từ chối. Spec S4-09 có Modal "nhập lý do từ chối" → cần quyết định lưu ở đâu (Q-S4-9).
5. Mẫu kiến trúc sẵn có để tái dùng: `DB::transaction` + `lockForUpdate()` + `BusinessConflictException` (→ 409) + `ResourceNotFoundException` (→ 404) + `AuditLogService::record()` (actor có thể `null` cho hệ thống) + `DecimalQuantity` (bcmath) + `Policy` + `RateLimiter::for()` trong `AppServiceProvider` + cấu hình qua `config/rfq.php`.
6. **Quy ước IDOR hiện có là 403** (Policy) cho bè/tin đăng của người khác; kế hoạch đề xuất RFQ dùng **404** cho người ngoài cuộc (Q-S4-8).
7. `routes/console.php` chưa có lịch nào → `S4-05b` là lần đầu dùng scheduler.
8. Test chạy trong transaction bọc (RefreshDatabase) → `lockForUpdate()` **không thể chứng minh bằng PHPUnit**. Kế hoạch bổ sung bước "chạy thử thật song song" cho các lát có tranh chấp (Mục 5.3).

---

## 2. Quyết định đã chốt và phản biện

| Quyết định | Nội dung | Ghi chú |
|---|---|---|
| **Q9** | RFQ 7 ngày, báo giá 3 ngày, cấu hình qua `config/rfq.php` | Đã có `rfq_validity_days`, `quotation_validity_days`. Ngữ nghĩa chi tiết khi hai hạn chồng nhau: Q-S4-11 |
| **Q2** (đề xuất mặc định, được phản biện) | Bên **nhận** đề xuất mới nhất chấp nhận là đủ; bên vừa gửi **không** tự chấp nhận; một thỏa thuận → một đơn (đơn tạo ở Sprint 5) | **Đồng ý, kèm 3 điều kiện** — xem 2.1 |
| Thương lượng theo lượt | Mỗi phiên bản là một dòng `quotations` bất biến, `version_no` tăng dần | Đồng ý; thêm khóa DB phòng thủ (Q-S4-10) |
| Chuyển trạng thái | Chỉ ở Service, `DB::transaction` + `lockForUpdate` trên `rfqs`, ghi `audit_logs`, xung đột → 409 | Đồng ý; thứ tự khóa ở Mục 5.1 |

### 2.1 Phản biện Q2: đồng ý, nhưng cần ba điều kiện

BR09 yêu cầu giá cuối "được **hai bên** thương lượng và xác nhận". Mô hình theo lượt thỏa BR09 vì: (a) mỗi phiên bản là một hành vi **chủ động** của bên gửi (đồng ý với điều kiện đó), (b) bên nhận bấm chấp nhận đúng phiên bản đó. Hai bên đều đã bày tỏ ý chí về **cùng một bộ điều kiện**, nên bắt bên gửi xác nhận thêm lần nữa là thừa. Điều kiện kèm theo:

1. **Ghi nhận cả hai ý chí:** thỏa thuận lưu `proposed_by` (bên đề xuất) và `responded_by` (bên chấp nhận); audit ghi cả hai `user_id`.
2. **Chấp nhận chỉ áp dụng cho phiên bản mới nhất còn hiệu lực** (`status='sent'`, đúng `version_no` lớn nhất, chưa quá `valid_until`) — chống chấp nhận phiên bản cũ/đã bị đề xuất lại.
3. **Không giữ chỗ hàng:** chấp nhận không trừ `available_quantity_kg` (Q1 = trừ khi tạo đơn ở `S5-01`). Vì vậy `S4-06` phải kiểm tra tin đăng còn bán được ở thời điểm chấp nhận và `S5-01` kiểm tra lại dưới khóa (rủi ro hai thỏa thuận cùng tranh một lượng hàng, Mục 11).

> Cần chủ dự án **chốt chính thức Q1 và Q2** (ROADMAP ghi hai quyết định này chặn `S4-06`).

---

## 3. Tổng quan các lát (thứ tự phụ thuộc)

Cỡ: **S** ≤ ~150 dòng code nghiệp vụ, **M** ≤ ~300, **L** ≤ ~400 (không tính test). Mỗi lát đi đủ `AI_WORKFLOW` (đặc tả → chờ xác nhận → test đỏ → code → hồi quy → chạy thử thật → Pint/Larastan → review → PROGRESS → commit → báo cáo → dừng).

| Thứ tự | Mã | Nội dung | Phụ thuộc | Cỡ | Chặn bởi (Mục 9) |
|---|---|---|---|---|---|
| 0 | ADR-0006 | Ghi quyết định đã chốt (doc-only, commit `docs(adr)`) | Chủ dự án trả lời Q | — | tất cả Q |
| 1 | **S4-01b** *(đã Xong)* | Chống RFQ trùng: mỗi thương lái 1 RFQ đang hoạt động / tin | S4-01 | S | ~~Q-S4-1~~ (ADR-0006) |
| 2 | **S4-02a** *(đã Xong)* | `GET /rfqs` danh sách theo vai trò (`TRADER`, `FARMER`; Admin dời sang `S6-03`) | S4-01 | M | ~~Q-S4-8, Q-S4-13~~ (ADR-0006) |
| 3 | **S4-02b** *(đã Xong)* | `GET /rfqs/{rfq}` chi tiết + `viewer_side`/`turn` (`TRADER`, `FARMER`) | S4-02a | S | ~~Q-S4-8, Q-S4-13~~ (ADR-0006) |
| 4 | **S4-03a** *(đã Xong)* | Migration `quotations` + enum + model bất biến + config | S4-02b | S | ~~Q-S4-9, Q-S4-10~~ (ADR-0006) |
| 5 | **S4-03b** *(đã Xong)* | `POST /rfqs/{rfq}/quotations` — báo giá V1 của hộ nuôi | S4-03a | M | ~~Q-S4-2, Q-S4-5, Q-S4-6, Q-S4-11~~ (ADR-0006) |
| 6 | **S4-04** *(hết bị chặn)* | `POST /quotations/{quotation}/counter` — đề xuất điều chỉnh nhiều vòng | S4-03b | M | ~~Q-S4-3, Q-S4-12, Q-S4-16~~ (ADR-0006) |
| 7 | **S4-05a** | `reject` báo giá, `reject` RFQ, `cancel` RFQ | S4-04 | M | Q-S4-4, Q-S4-15 |
| 8 | **S4-05b** *(hết câu hỏi chặn nghiệp vụ)* | Lệnh `rfq:expire-stale` + scheduler, idempotent | S4-05a | M | ~~Q-S4-11~~ (ADR-0006; chỉ còn Q13 cho cron triển khai) |
| 9 | **S4-06a** *(hết bị chặn sau S4-05b)* | `POST /quotations/{quotation}/confirm` — chốt thỏa thuận | S4-05b | L | ~~Q1, Q2, Q-S4-5~~ (ADR-0006) |
| 10 | **S4-06b** | Khối `agreement`, lộ thông tin liên hệ sau thỏa thuận, bộ test ma trận trạng thái, hợp nhất `API_RFQ.md` | S4-06a | M | Q-S4-7 |
| 11 | **S4-H** *(việc đã hẹn)* | Củng cố đồng thời: `DB::transaction` retry + ánh xạ `503` JSON tiếng Việt + log warning mỗi lần retry + side-effect sau commit | S4-06b | S | — (đã chốt Phương án D ở ADR-0006) |

> Vì sao thêm `S4-01b`/tách `a`/`b`: ROADMAP gộp "S4-02 đến S4-06" nhưng mỗi lát vượt ~400 dòng nếu gộp (đặc biệt `S4-05` có 3 endpoint + lệnh lịch, `S4-06` có chốt + lộ liên hệ). Nếu chủ dự án bác `S4-01b` (Q-S4-1) thì bỏ hàng 1, các hàng còn lại không đổi.

---

## 4. Bảng trạng thái

### 4.1 Ngữ nghĩa đề xuất của các trạng thái RFQ

RFQ trạng thái phản ánh **"đến lượt ai"** — suy ra được từ phiên bản mới nhất, giúp lọc hộp thư "việc cần xử lý" đúng với spec S4-08 (lọc `sent`+`responding`).

| `rfqs.status` | Ý nghĩa | Đến lượt | Ghi chú |
|---|---|---|---|
| `new` | RFQ đã lưu nhưng chưa gửi (nháp) | — | **Hiện không dùng**: S4-01 tạo thẳng `sent`. Giữ trong `CHECK` theo schema; không có đường chuyển nào dẫn tới `new` |
| `sent` | Đã gửi tới hộ nuôi, **chưa có** báo giá nào | Hộ nuôi | Hộ nuôi: gửi báo giá V1 hoặc từ chối RFQ |
| `quoted` | Phiên bản mới nhất do **hộ nuôi** gửi, chờ thương lái | Thương lái | Thương lái: chấp nhận / đề xuất lại / từ chối |
| `responding` | Phiên bản mới nhất do **thương lái** gửi (đề xuất điều chỉnh), chờ hộ nuôi | Hộ nuôi | Hộ nuôi: chấp nhận / đề xuất lại / từ chối |
| `accepted` | Đã có thỏa thuận (kết thúc đàm phán) | — | Terminal. `quotations.status='accepted'` |
| `rejected` | Một bên từ chối đề xuất/RFQ (kết thúc) | — | Terminal |
| `expired` | Quá hạn không ai phản hồi | — | Terminal, do hệ thống |
| `cancelled` | Thương lái hủy RFQ | — | Terminal |

### 4.2 `rfqs.status`: từ → sang

| Từ | Sang | Ai làm | Endpoint | Lát |
|---|---|---|---|---|
| *(tạo)* | `sent` | TRADER | `POST /rfqs` | S4-01 ✔ |
| `sent` | `quoted` | Hộ nuôi (chủ `seller_farm`) | `POST /rfqs/{rfq}/quotations` (V1) | S4-03b |
| `quoted` | `responding` | Thương lái | `POST /quotations/{q}/counter` | S4-04 |
| `responding` | `quoted` | Hộ nuôi | `POST /quotations/{q}/counter` | S4-04 |
| `quoted` | `accepted` | Thương lái (bên nhận) | `POST /quotations/{q}/confirm` | S4-06a |
| `responding` | `accepted` | Hộ nuôi (bên nhận) | `POST /quotations/{q}/confirm` | S4-06a |
| `quoted` / `responding` | `rejected` | Bên nhận phiên bản mới nhất | `POST /quotations/{q}/reject` | S4-05a |
| `sent` | `rejected` | Hộ nuôi (từ chối RFQ khi chưa báo giá) | `POST /rfqs/{rfq}/reject` | S4-05a |
| `sent` / `quoted` / `responding` | `cancelled` | Thương lái (chủ RFQ) | `POST /rfqs/{rfq}/cancel` | S4-05a |
| `sent` | `expired` | Hệ thống (`expires_at <= now`) | `rfq:expire-stale` | S4-05b |
| `quoted` / `responding` | `expired` | Hệ thống (báo giá mới nhất `valid_until <= now`) | `rfq:expire-stale` | S4-05b |
| `new` | `sent` | — | không có endpoint (chưa dùng) | — |
| `accepted` `rejected` `expired` `cancelled` | *(bất kỳ)* | — | **cấm** → `409` | — |

```mermaid
stateDiagram-v2
    [*] --> sent: POST /rfqs
    sent --> quoted: seller V1
    quoted --> responding: buyer counter
    responding --> quoted: seller counter
    quoted --> accepted: buyer confirm
    responding --> accepted: seller confirm
    sent --> rejected: seller reject RFQ
    quoted --> rejected: buyer reject
    responding --> rejected: seller reject
    sent --> cancelled: buyer cancel
    quoted --> cancelled: buyer cancel
    responding --> cancelled: buyer cancel
    sent --> expired: job
    quoted --> expired: job
    responding --> expired: job
```

### 4.3 `quotations.status`: từ → sang

| Từ | Sang | Ai | Endpoint / nguyên nhân | `rfqs.status` kéo theo |
|---|---|---|---|---|
| *(tạo V1)* | `sent` | Hộ nuôi | `POST /rfqs/{rfq}/quotations` | `sent → quoted` |
| *(tạo V(n+1))* | `sent` | Bên nhận V(n) | `POST /quotations/{q}/counter` | `quoted ↔ responding` |
| `sent` | `countered` | Bên nhận | cùng lúc tạo V(n+1) | (đã tính ở dòng trên) |
| `sent` | `accepted` | Bên nhận | `POST /quotations/{q}/confirm` | `→ accepted` |
| `sent` | `rejected` | Bên nhận | `POST /quotations/{q}/reject` | `→ rejected` |
| `sent` | `expired` | Hệ thống | `rfq:expire-stale` (`valid_until <= now`) | `→ expired` |
| `sent` | `rejected` | Thương lái (**hủy RFQ** khi đề xuất chờ là của hộ nuôi) | `POST /rfqs/{rfq}/cancel` | `→ cancelled` |
| `sent` | `withdrawn` | Thương lái (**hủy RFQ** khi đề xuất chờ là **của chính thương lái**) | `POST /rfqs/{rfq}/cancel` | `→ cancelled` |
| `countered` `accepted` `rejected` `expired` `withdrawn` | *(bất kỳ)* | — | **terminal**, cấm đổi | — |

- Tại một thời điểm một RFQ có **tối đa một** báo giá `sent` (phiên bản mới nhất) — Service bảo đảm dưới khóa, DB bảo vệ thêm nếu Q-S4-10 được duyệt.
- `withdrawn` **không có endpoint rút riêng** trong đề xuất (Q-S4-4): chỉ phát sinh khi thương lái hủy RFQ lúc đề xuất chờ phản hồi là của chính họ — đúng nghĩa "bên gửi rút đề xuất của mình".
- `countered` cũng là terminal: phiên bản cũ không bao giờ sống lại.

---

## 5. Đồng thời và khóa hàng

### 5.1 Quy ước khóa (cập nhật theo thực chứng InnoDB `ADR-0006` §15)

- **Ba luật khóa bắt buộc:**
  1. **Khóa dòng `rfqs` làm mutex trước tiên:** mọi thao tác GHI vào `quotations` hoặc đổi trạng thái RFQ PHẢI giữ khóa dòng `rfqs` (`WHERE id = ? ... FOR UPDATE`) TRƯỚC — kể cả lệnh hết hạn tự động `S4-05b` (xử lý từng RFQ, khóa `rfqs` rồi mới cập nhật; **cấm** `UPDATE` hàng loạt theo điều kiện trên cả bảng).
  2. **CẤM khóa đọc theo khoảng (gap lock):** `lockForUpdate()` / `sharedLock()` chỉ dùng với điều kiện bằng trên **khóa chính (PK)** hoặc **khóa duy nhất (UK)**; **cấm** kết hợp `ORDER BY`, `LIMIT` hay cột thường (tránh `supremum` gap lock trên `uq_quote_version`).
  3. **Thứ tự khóa toàn cục thống nhất (chống deadlock): `rfqs` (PK) → `supply_listings` (PK) → `quotations` (chỉ theo PK) → (Sprint 5) `orders`.** Không bao giờ khóa ngược chiều. `S4-01` chỉ khóa `supply_listings` khi chưa có `rfqs` nên không vi phạm; `S4-01b` chỉ **đọc** `rfqs` dưới khóa tin đăng.
- Mọi endpoint ghi nhận `{quotation}` trên đường dẫn: đọc cột bất biến `rfq_id` ngoài transaction → `lockForUpdate` `rfqs` theo PK → `lockForUpdate` `supply_listings` theo PK (nếu cần kiểm tin/tồn kho) → `lockForUpdate` `{quotation}` mục tiêu theo PK (`WHERE id = ? AND rfq_id = ? FOR UPDATE`) → kiểm tra bất biến `status = 'sent'` và toàn bộ điều kiện **sau** khi giữ khóa (không dùng `ORDER BY version_no DESC ... FOR UPDATE`).
- Thời điểm "bây giờ" lấy **một lần sau khi giữ khóa** (`$now = now()`) và dùng cho mọi so sánh `valid_until`/`expires_at`/`needed_by_date` trong giao dịch đó.
- Lớp bảo vệ thứ hai: `UNIQUE (rfq_id, version_no)` (`uq_quote_version`) đã có; nếu bắt được SQLSTATE `23000`/1062 → trả `409` (không 500). Hợp đồng khóa được kiểm tự động bằng `RfqLockContractTest` (`DB::listen`).

### 5.2 Ba kịch bản bắt buộc và kết quả

| # | Tình huống | Cách khóa | Kết quả |
|---|---|---|---|
| 1 | Bên A **chấp nhận** V3 trong khi bên B **đề xuất lại** (V4) cùng lúc | Cả hai khóa `rfqs`; ai giữ khóa trước thắng | Chấp nhận thắng → đề xuất lại thấy `rfqs.status='accepted'` → **409** "RFQ đã kết thúc". Đề xuất lại thắng → V3 `countered`; chấp nhận V3 thấy V3 không còn `sent`/không phải bản mới nhất → **409** "Đề xuất đã được phản hồi hoặc không còn là phiên bản mới nhất" |
| 2 | **Hết hạn trùng thời điểm** chấp nhận | Lệnh hết hạn và `confirm` đều khóa `rfqs`; so sánh `valid_until <= $now` (biên **bằng = đã hết hạn**) | Job thắng → `confirm` thấy `expired` → **409** "Đề xuất đã hết hạn". `confirm` thắng (kịp hạn) → job khóa sau, thấy `accepted`, bỏ qua (idempotent). Nếu job chưa chạy nhưng `$now >= valid_until` → `confirm` vẫn **409** (không phụ thuộc job) |
| 3 | **Hủy RFQ** lúc bên kia đang chấp nhận | Cả hai khóa `rfqs` | Hủy thắng → `confirm` thấy `cancelled` → **409** "RFQ đã bị hủy". Chấp nhận thắng → `cancel` thấy `accepted` → **409** "RFQ đã có thỏa thuận, không thể hủy" |
| 4 | Bấm đúp cùng một nút | Như 1 | Lần 2 → **409** (không trả 200 giả — CONVENTIONS 2.4); frontend tải lại trạng thái (spec S4-09 đã yêu cầu) |
| 5 | Hai báo giá V1 cùng lúc (bấm đúp) | Khóa `rfqs`; V1 chỉ khi `status='sent'` | Lần 2 → **409**; `uq_quote_version` là chốt chặn cuối |
| 6 | Admin ẩn tin đăng lúc đang chấp nhận | Khóa `rfqs` → `supply_listings` (đúng thứ tự); `confirm` đọc trạng thái tin dưới khóa | Tin đã ẩn trước → **409** "Tin đăng không còn mở". Admin ẩn sau commit → thỏa thuận hợp lệ, `S5-01` kiểm tra lại khi tạo đơn |

### 5.3 Chứng minh đồng thời

Vì PHPUnit bọc transaction, mỗi lát có tranh chấp phải thêm bước **"chạy thử thật"**: dùng `Start-Job`/hai tiến trình gọi song song API thật trên DB dev (ví dụ 2 request `confirm` + `counter` cùng lúc, lặp 20 lần) và xác nhận **đúng một** request thành công, request còn lại `409`, không có 500, không có hai phiên bản trùng `version_no`. Kết quả ghi vào báo cáo từng lát; dữ liệu thử phải dọn (`remaining=0`).

---

## 6. Hết hạn tự động (`S4-05b`)

- **Lệnh:** `php artisan rfq:expire-stale` (`final class ExpireStaleRfqsCommand`, hỗ trợ `--trigger=command|schedule`), đăng ký trong `routes/console.php`: `Schedule::command('rfq:expire-stale --trigger=schedule')->everyFiveMinutes()->withoutOverlapping(10)` (khóa cache 10 phút dùng driver `database` ở dev / shared store ở production chỉ để tránh chạy thừa; tính đúng đắn dựa vào khóa hàng PK trong DB).
- **Quét 2 nhóm** *(tuân ràng buộc `ADR-0006` `Q-S4-11` & §15: `rfqs.expires_at` chỉ chi phối RFQ ở `sent`; khi đã `quoted`/`responding` BẮT BUỘC kiểm theo `quotations.valid_until`, KHÔNG kiểm `rfqs.expires_at`; xử lý **từng RFQ riêng lẻ** trong giao dịch riêng — lấy danh sách ID ứng viên bằng `chunkById(100)`, **khóa dòng `rfqs` theo PK trước** rồi mới khóa `quotations` theo PK nếu cần và cập nhật; **cấm `UPDATE` hàng loạt theo điều kiện trên cả bảng** và **cấm `ORDER BY ... FOR UPDATE`**)*:
  1. `rfqs.status='sent'` và `expires_at <= now` → `rfqs.status='expired'`, `closed_by = NULL`, `closed_at = now`.
  2. `rfqs.status IN ('quoted','responding')` và báo giá mới nhất `status='sent'` và `valid_until <= now` → báo giá `expired` + RFQ `expired`, `closed_by = NULL`, `closed_at = now` (không xét `rfqs.expires_at`).
- **Idempotent:** điều kiện lọc chỉ chọn trạng thái chưa terminal; chạy lần 2 không đổi gì và không ghi audit thêm. Cạnh tranh với `confirm/cancel/counter/submitV1` xử lý bằng khóa ở Mục 5.
- **Audit:** `rfq.expire` và `quotation.expire` (Nhóm 2 ghi cả 2 trong cùng transaction), `actor_user_id = NULL` (hệ thống), `old_values/new_values` chỉ gồm trạng thái + id + `trigger` (`"schedule"` hoặc `"command"`).
- **Đầu ra lệnh & giám sát lỗi:** in tóm tắt `expired_rfqs`, `expired_quotations`, `skipped`, `failed`; lỗi từng bản ghi được cách ly rollback riêng, log có cấu trúc (không log nội dung ghi chú) và tiếp tục xử lý hết lô; trả **`Command::SUCCESS` (`0`) khi `failed = 0`**, trả **`Command::FAILURE` (`1`) khi `failed > 0`**. Việc giám sát cảnh báo cron lỗi lặp lại thuộc lát **`S4-H`** và giai đoạn triển khai (`R-04`/`R-05`).
- **Ranh giới không phụ thuộc scheduler & hiển thị quá hạn khi cron chưa chạy:**
  - **(i) Hiển thị tức thì trên Resource (`Phương án A`):** `RfqSummaryResource` và `RfqDetailResource` giữ nguyên `status` thật trong DB, bổ sung `is_expired` (`bool`), `display_status` (`"expired"` khi `is_expired = true`), trả `turn = null` khi `is_expired = true`, và giữ `deadline_at` đã qua (không về `null`) cho tới khi cron quét xong; bộ lọc `?status=expired` lọc theo `status` thật trong DB (độ trễ tối đa 5 phút).
  - **(ii) Xử lý từng RFQ theo luật khóa `ADR-0006` §15:** khóa dòng `rfqs` theo PK trước, không `UPDATE` hàng loạt, ghi `closed_at = $now` và `closed_by = NULL` do hệ thống đóng.
- **Triển khai (liên quan Q13/R-04):** scheduler chỉ chạy khi có tiến trình gọi `php artisan schedule:run` mỗi phút — Linux: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1` (hoặc container riêng chạy `schedule:work`); Windows dev: Task Scheduler hoặc `php artisan schedule:work`. Việc này **phải được liệt kê vào checklist R-04** (Docker/Nginx) và `README`/tài liệu bàn giao R-05; nếu không cấu hình thì RFQ/báo giá không bao giờ chuyển `expired` dù đã quá hạn.
- **Test:** đóng băng thời gian (`Carbon::setTestNow`); biên `==`; chạy hai lần; bỏ qua RFQ terminal; bỏ qua RFQ vừa `accepted` giữa chừng; lô 250 bản ghi; kiểm tra lệnh có trong `schedule:list`.

---

## 7. Chi tiết từng lát

Quy ước chung cho mọi endpoint ghi: middleware `auth:sanctum`, `active`, `role:<vai trò>` + `throttle:<limiter>`; lỗi `401/403/404/409/422/429` trả JSON tiếng Việt kể cả thiếu `Accept`; response qua API Resource; số lượng `DECIMAL(12,3)` luôn là **chuỗi** 3 chữ số lẻ; tiền là **số nguyên**; không trả tọa độ bè/SĐT/email/địa chỉ riêng tư (trừ Mục 8 `S4-06b`); mọi chuyển trạng thái nằm trong `RfqService`/`QuotationService` (không trong controller); thông báo lỗi ở `lang/vi/rfq.php`.

### S4-01b — Chống RFQ trùng *(đề xuất; chờ Q-S4-1)* — cỡ S
- **Mã:** BR10, BR11 (bổ sung hành vi S4-01). **Migration:** không. Commit riêng `feat(backend): reject duplicate active rfq per trader and listing`, test mới trong file riêng (không sửa test S4-01).
- **Hành vi:** trong `RfqService::createRfq`, sau khi đã giữ khóa tin đăng, nếu tồn tại RFQ cùng `buyer_id` + `listing_id` có `status IN ('new','sent','responding','quoted')` → `409` "Bạn đã có yêu cầu báo giá đang hoạt động cho nguồn cung này". RFQ `accepted/rejected/expired/cancelled` **không** chặn (được gửi lại).
- **Chống IDOR/riêng tư:** thông báo 409 không tiết lộ mã/ID RFQ cũ của người khác (chỉ so cùng `buyer_id` nên không có chuyện người khác).
- **Test cần có:** trùng khi `sent/quoted/responding`; không chặn sau `cancelled/expired/rejected/accepted`; không chặn khác tin / khác thương lái; hai thương lái cùng tin đều tạo được; bảo toàn 51 test S4-01.
- **Không làm:** thêm unique index DB (không thể biểu diễn "đang hoạt động" nếu không dùng cột sinh; để Q-S4-1 quyết nếu cần).
- **Rủi ro:** đọc `rfqs` sau khóa tin phải thấy bản ghi vừa commit (đọc có khóa hoặc đọc sau khi giữ khóa — kiểm bằng chạy song song thật, Mục 5.3).

### S4-02a — Danh sách RFQ theo vai trò — cỡ M (~250 dòng)
- **Mã:** US14, FR28 · **Migration:** không (chỉ có thể thêm chỉ mục nếu `EXPLAIN` yêu cầu — `idx_rfq_buyer`, `idx_rfq_seller` đã có).
- **Endpoint:** `GET /api/v1/rfqs` · quyền `TRADER`, `FARMER`, `ADMIN` (`CUSTOMER` → 403) · limiter đọc.
  - Phạm vi dữ liệu do **server** quyết định theo vai trò: TRADER → `buyer_id = tôi`; FARMER → `seller_farm_id = farm của tôi` (chưa có hộ → `200` danh sách rỗng); ADMIN → toàn bộ, chỉ đọc (Q-S4-13).
  - Query: `status` (một hoặc nhiều giá trị phân tách dấu phẩy, đều thuộc 8 trạng thái — phục vụ lọc `sent,responding` của S4-08), `listing_id`, `page`, `per_page` (mặc định 20, tối đa 100). Sắp xếp cố định `created_at DESC, id DESC`.
- **Resource (danh sách):** `id, code, status, requested_quantity_kg, target_unit_price, needed_by_date, expires_at, sent_at, listing{id,title,status}, species, size_grade, counterparty` (TRADER thấy `seller_farm{id,name,verification_status,area}`; FARMER thấy `buyer{id,full_name,business_name}`; ADMIN thấy cả hai), `viewer_side`, `turn`. `listing`/`seller_farm` nạp `withTrashed()` vì giao dịch không được "biến mất" khi tin/hộ bị xóa mềm. Eager-load, `preventLazyLoading`.
- **Chống IDOR:** lọc ở truy vấn (không lọc sau). Test: thương lái A không thấy RFQ của B; hộ nuôi X không thấy RFQ gửi hộ Y; `buyer_id`/`farm_id` gửi qua query bị bỏ qua (trừ Admin có thể thêm `buyer_id`/`seller_farm_id` làm bộ lọc).
- **Test:** phạm vi 3 vai trò + 403 CUSTOMER/khách 401/khóa; lọc `status` (đơn/nhiều/giá trị sai → 422); phân trang giới hạn; N+1; không lộ SĐT/email/tọa độ; RFQ của tin/hộ đã xóa mềm vẫn hiện.
- **Không làm:** tìm kiếm văn bản, xuất file, endpoint riêng cho Admin (để `S6-03`), báo giá mới nhất trong danh sách (thêm ở `S4-03b`).
- **Rủi ro:** thấp; cần `EXPLAIN` cho truy vấn `seller_farm_id + status`.

### S4-02b — Chi tiết RFQ — cỡ S (~180 dòng)
- **Endpoint:** `GET /api/v1/rfqs/{rfq}` · quyền như 02a. **Migration:** không.
- **Chống IDOR:** người ngoài cuộc (không phải `buyer_id`, không phải chủ `seller_farm`, không phải Admin) → **404** (Q-S4-8; nếu chủ dự án chọn 403 thì dùng `RfqPolicy::view`). Tham số không phải số nguyên dương → 404 JSON thống nhất.
- **Resource (chi tiết):** toàn bộ trường RFQ + `listing` tóm tắt (kèm `reference_price`, `available_quantity_kg`) + `species`, `size_grade`, `counterparty` như danh sách, `viewer_side` (`buyer|seller|admin`), `turn` (`seller|buyer|null` theo bảng 4.1), `agreement: null` (điền ở S4-06). **Không** có thông tin liên hệ (để S4-06b).
- **Test:** 200 cho từng bên liên quan; 404/403 cho người ngoài; Admin đọc được; tin/hộ đã xóa mềm vẫn xem được; `turn` đúng với từng `status`; không lộ dữ liệu riêng tư.
- **Không làm:** danh sách báo giá (S4-03b), hành động (các lát sau).

### S4-03a — Bảng `quotations` — cỡ S (~200 dòng)
- **Mã:** BR12, BR13 (nền tảng) · **Migration `create_quotations_table`** khớp `sc_lobster_schema.sql`: 15 cột (`id, rfq_id, version_no, proposed_by, proposer_side, unit_price DECIMAL(15,0), quantity_kg DECIMAL(12,3), delivery_terms(500), payment_terms(500), delivery_date, note(1000), valid_until, status DEFAULT 'sent', responded_by, responded_at, created_at`), `uq_quote_version`, `idx_quote_status`, 3 FK (`fk_quote_rfq`, `fk_quote_proposer`, `fk_quote_responder`), 3 CHECK (`ck_quote_side`, `ck_quote_status`, `ck_quote_vals`). **Bổ sung đề xuất (cần duyệt, sẽ đồng bộ vào file schema như đã làm với `ck_rfq_target_price`):** `response_note VARCHAR(500) NULL` (Q-S4-9) và các cột sinh `pending_rfq_id`/`accepted_rfq_id` + 2 `UNIQUE` (Q-S4-10).
- **Code:** enum `QuotationStatus` (6), `QuotationSide` (`seller|buyer`); model `Quotation` (`UPDATED_AT = null`; `$fillable` rỗng/hạn chế; chặn `update` mọi cột ngoài `status/responded_by/responded_at/response_note` và chặn `delete` bằng `LogicException`); quan hệ `Rfq::quotations()` (`version_no ASC`) và `Rfq::latestQuotation()` (`ofMany('version_no','max')`); thêm `AuditAction`/`AuditEntityType::Quotation`; mở rộng `config/rfq.php`: `max_quotation_versions` (Q-S4-3) và cấu hình rate limit đàm phán/hành động.
- **Test:** schema (cột/kiểu/index/FK/CHECK), UNIQUE `(rfq_id, version_no)`, CHECK trạng thái/giá/số lượng, model từ chối sửa nội dung & xóa, cho phép chuyển `status` hợp lệ, các cột sinh (nếu duyệt).
- **Không làm:** endpoint, service. **Rủi ro:** lệch schema so với file `.sql` → bắt buộc đồng bộ `sc_lobster_schema.sql` trong cùng lát (commit `docs(schema)` riêng).

### S4-03b — Hộ nuôi gửi báo giá đầu tiên (V1) — cỡ M (~300 dòng)
- **Mã:** US15, FR29, BR12, AC10 (một nửa).
- **Endpoint:** `POST /api/v1/rfqs/{rfq}/quotations` · quyền `FARMER` (chủ `seller_farm`) · `throttle:rfq-negotiate`.
- **Body:** `unit_price` (nguyên `1..999999999999999`), `quantity_kg` (chuỗi thập phân qua `DecimalQuantity`, `> 0`, `<=` tồn hiện tại — Q-S4-6), `delivery_terms` (≤500), `payment_terms` (≤500; chỉ mô tả, **không** xử lý tiền — BR18/BR27), `delivery_date` (nullable, `Y-m-d`, `>= hôm nay`), `note` (≤1000, trim, trắng → null). **Bị khóa/server tự đặt:** `rfq_id`, `version_no=1`, `proposed_by`, `proposer_side='seller'`, `status='sent'`, `valid_until = now + quotation_validity_days`, `responded_*`.
- **Điều kiện (dưới khóa `rfqs`):** người gọi là chủ hộ nhận RFQ; `rfqs.status='sent'`; `rfqs.expires_at > now`; tin đăng còn `open` (`Q-S4-5(a)`). Hiệu ứng: tạo V1 (`valid_until = now + quotation_validity_days`, không cắt theo `rfqs.expires_at` theo `Q-S4-11`), `rfqs.status → quoted`, audit `quotation.create`.
- **Mã lỗi:** `401`; `403` sai vai trò/khóa; `404` không phải bên liên quan hoặc không tồn tại; `409` RFQ không ở `sent` (đã có báo giá/đã kết thúc), RFQ hết hạn, tin không còn mở, trùng `version_no`; `422` dữ liệu; `429`.
- **Resource:** `QuotationResource` (`id, rfq_id, version_no, proposer_side, unit_price, quantity_kg, delivery_terms, payment_terms, delivery_date, note, valid_until, status, proposed_by{id,display}, responded_at, created_at`); thêm `quotations[]` vào chi tiết RFQ và `latest_quotation` vào danh sách (eager-load `latestQuotation`).
- **Test:** thành công (V1, `quoted`, `valid_until`, audit, tính chuỗi 3 chữ số lẻ); cấu hình `quotation_validity_days` đổi được; IDOR (hộ khác, thương lái, Customer, Admin → bị chặn); 409 cho từng trạng thái RFQ khác `sent` và RFQ hết hạn; tin `hidden/closed/sold_out`; 422 từng trường; trường bị khóa bị bỏ qua; rollback nếu audit lỗi; 429; N+1; không lộ dữ liệu riêng.
- **Không làm:** đề xuất lại, từ chối, hết hạn tự động, chấp nhận.
- **Rủi ro:** thấp–vừa (quy tắc số lượng so với tồn là quyết định nghiệp vụ mới — Q-S4-6).

### S4-04 — Thương lượng nhiều vòng — cỡ M (~300 dòng)
- **Mã:** US16, US17, FR30, BR13, AC10.
- **Endpoint:** `POST /api/v1/quotations/{quotation}/counter` · quyền `TRADER` (chủ RFQ) hoặc `FARMER` (chủ `seller_farm`) — **chỉ bên nhận** phiên bản `{quotation}` · `throttle:rfq-negotiate`.
- **Body:** như V1 (đơn giá, số lượng, điều khoản, ngày giao, ghi chú); `valid_until` do server đặt lại `now + 3 ngày`.
- **Điều kiện (thứ tự khóa `rfqs` PK → `supply_listings` PK → `{quotation}` mục tiêu PK; cấm `ORDER BY ... FOR UPDATE`):** `{quotation}` đang ở `status='sent'` (theo bất biến máy trạng thái, chỉ phiên bản mới nhất mới ở `sent`); `proposer_side` đối lập với bên gọi (bên gửi không tự đề xuất lại phiên bản của chính mình); `valid_until > now` (theo `Q-S4-11`, KHÔNG xét `rfqs.expires_at`); `rfqs.status ∈ {quoted, responding}` khớp lượt; `version_no < max_quotation_versions` (`Q-S4-3`, mặc định 10 — đạt tối đa vẫn cho `confirm`/`reject`, chỉ chặn `counter`); tin không ở `hidden`/`closed`/xóa mềm và hộ chưa xóa mềm (`Q-S4-5(b)`); `quantity_kg <= available_quantity_kg` (`Q-S4-6`); đề xuất không giống hệt phiên bản mục tiêu trên 5 trường thương mại (`Q-S4-12`, bỏ qua `note`).
- **Hiệu ứng (một giao dịch):** phiên bản mục tiêu → `countered` (+`responded_by/at`); tạo `V(n+1)` (`version_no = target.version_no + 1`, `proposer_side` = bên gọi, `status='sent'`, `valid_until = now + quotation_validity_days`); `rfqs.status` đổi `quoted ↔ responding`; audit `quotation.counter` (`old/new`: `version_no`, `unit_price`, `quantity_kg`; **không** ghi văn bản tự do).
- **Mã lỗi:** `403/404` (IDOR); `409` theo đúng thứ tự `(i)` RFQ không còn thương lượng → `(ii)` không còn là phiên bản mới nhất (`status != sent`) → `(iii)` sai lượt → `(iv)` hết hạn → `(v)` đạt giới hạn vòng → `(vi)` tin bị ẩn/đóng/xóa mềm; `422` dữ liệu, vượt tồn kho `(vii)` hoặc đề xuất giống hệt `(viii)`; `429`.
- **Test:** chuỗi V1→V2→V3→V4→V5 đúng `version_no`, trạng thái, lượt và bất biến chỉ phiên bản mới nhất ở `sent`; bên gửi không đề xuất lại bản của mình; phản hồi phiên bản không ở `sent` (`countered/rejected/expired/withdrawn/accepted`) → 409; phiên bản cũ không bị sửa nội dung; giới hạn vòng (kể cả hạ `max_quotation_versions`); hết hạn; IDOR 6 vai/đối tượng; rollback audit; `RfqLockContractTest` (`DB::listen`); xung đột song song thật 6 kịch bản × 30 vòng.
- **Không làm:** chấp nhận/từ chối/hủy/hết hạn, rút đề xuất.
- **Rủi ro:** vừa — tuân thủ tuyệt đối 3 luật khóa `ADR-0006` §15 để không phát sinh `supremum` gap lock trên `uq_quote_version`.

### S4-05a — Từ chối và hủy — cỡ M (~350 dòng)
- **Mã:** FR31, US16/US17.
- **Endpoint:**

| Method + URL | Quyền | Điều kiện | Hiệu ứng |
|---|---|---|---|
| `POST /api/v1/quotations/{quotation}/reject` | Bên **nhận** phiên bản mới nhất (`TRADER` chủ RFQ / `FARMER` chủ `seller_farm`) | `quotation.status='sent'`, chưa hết hạn (`valid_until > now`), RFQ `quoted/responding` khớp lượt | quotation `rejected` (+`responded_by/at`, `reject_reason`), RFQ `rejected` (+`closed_by`, `close_reason = reject_reason`, `closed_at`), trả `200` + `RfqDetailResource` |
| `POST /api/v1/rfqs/{rfq}/reject` | `FARMER` chủ `seller_farm` (`Q-S4-15`) | RFQ `sent` (chưa có báo giá), chưa hết hạn (`expires_at > now`) | RFQ `rejected` (+`closed_by`, `close_reason`, `closed_at`), trả `200` + `RfqDetailResource` |
| `POST /api/v1/rfqs/{rfq}/cancel` | `TRADER` chủ RFQ | RFQ `sent/quoted/responding`, chưa hết hạn theo mốc hiện hành (`Q-S4-11`) | RFQ `cancelled` (+`closed_by`, `close_reason`, `closed_at`); nếu có báo giá `sent` đang chờ → `rejected` (nếu của hộ nuôi, `reject_reason = null`) hoặc `withdrawn` (nếu của chính thương lái) trong cùng transaction, trả `200` + `RfqDetailResource` |

- **Body:** `reason` (bắt buộc `5–500` ký tự khi từ chối — khớp spec S4-09; tùy chọn tối đa `500` ký tự khi hủy; `trim`, chuỗi trắng → `null`/lỗi `422` tương ứng). **Không** đưa lý do (văn bản tự do) vào `audit_logs` (`quotation.reject`, `rfq.reject`, `rfq.cancel`) — chỉ id + trạng thái.
- **Mã lỗi:** `401`; `403` sai vai trò/khóa; `404` người ngoài cuộc cùng vai trò / ID sai (`Q-S4-8`); `409` theo thứ tự cố định (RFQ kết thúc, quotation không ở `sent`, sai lượt, đã hết hạn); `422` thiếu/ngắn/dài lý do; `429` (`throttle:rfq-action`).
- **Test:** ma trận (vai × trạng thái) cho 3 endpoint; **bắt buộc kiểm tra khi RFQ đã đạt số phiên bản tối đa (`max_quotation_versions`), bên nhận vẫn gọi được `reject` (chỉ `counter` bị chặn — `Q-S4-3`)**; bất biến RFQ kết thúc không còn quotation `sent` (kể cả sau chuỗi nhiều vòng); `Q-S4-5(c)` cho phép dù tin `hidden`/`closed`/xóa mềm; `RfqLockContractTest` (`DB::listen`); rollback audit; đồng thời thật 7 tổ hợp × 30 vòng (`a`, `b1`, `b2`, `c`, `d`, `e1`, `e2`); 429.
- **Không làm:** endpoint rút riêng (`Q-S4-4` đã chốt không có trong MVP), hết hạn tự động (`S4-05b`), hoàn tác.
- **Rủi ro:** vừa — migration mới rút gọn (`rfqs.closed_by/close_reason/closed_at` + FK `fk_rfq_closer`, `quotations.reject_reason`) và đồng bộ `sc_lobster_schema.sql` bằng commit `docs(schema)` riêng.

### S4-05b — Hết hạn tự động — cỡ M (~250 dòng)
- Chi tiết ở **Mục 6**. **Migration:** không. Không có endpoint. **Phụ thuộc cấu hình triển khai:** scheduler (Q13).
- **Không làm:** thông báo cho người dùng khi hết hạn (S6-06), gia hạn.

### S4-06a — Chốt thỏa thuận — cỡ L (~400 dòng)
- **Mã:** US18, FR32, BR09, AC10 · **Quyết định cần có trước:** Q1, Q2 (đã phản biện), Q-S4-5.
- **Endpoint:** `POST /api/v1/quotations/{quotation}/confirm` · quyền bên **nhận** phiên bản mới nhất · `throttle:rfq-action`.
- **Điều kiện (khóa `rfqs` PK → `supply_listings` PK → `{quotation}` mục tiêu PK; cấm `ORDER BY ... FOR UPDATE`):** `{quotation}` đang ở `status='sent'`, `valid_until > now` (theo `Q-S4-11`); RFQ `quoted/responding` đúng lượt; tin đăng không ở `hidden`/`closed`/xóa mềm và hộ chưa xóa mềm (`Q-S4-5(b)`), `quantity_kg <= available_quantity_kg` (so bằng `DecimalQuantity`/bcmath, thiếu trả `409` theo `Q1(a)`).
- **Hiệu ứng:** quotation `accepted` (+`responded_by/at`), `rfqs.status='accepted'` (giữ `closed_by/close_reason/closed_at = NULL`); audit **`quotation.confirm`** (ghi `rfq_id`, `quotation_id`, `version_no`, `proposed_by`, `responded_by`, `unit_price`, `quantity_kg`, `old/new status` và `old/new rfq_status`; không lưu văn bản tự do). **Không** tạo đơn, **không** trừ `available_quantity_kg`, **không** đổi trạng thái tin đăng (`Q1`).
- **Response `200`:** `RfqDetailResource` (`ADR-0006` §18) kèm khối `agreement` suy ra trực tiếp từ dòng `quotations` `accepted` (không lưu bản sao), gồm `quotation_id`, `version_no`, `unit_price`, `quantity_kg`, `estimated_total_vnd` (tính qua `VndMoney::calculateRoundedTotal` bằng `bcmath`, không float), `delivery_terms`, `payment_terms`, `delivery_date`, `proposed_by_side`, `confirmed_by_side`, `confirmed_at` — nền cho `S5-01` sao chép sang đơn (BR15).
- **Mã lỗi:** `401`; `403` sai vai trò/khóa; `404` người ngoài cuộc/ID sai (`Q-S4-8`); `409` theo thứ tự cố định `(i)` RFQ không thương lượng → `(ii)` phiên bản không `sent` → `(iii)` sai lượt / bên gửi tự chấp nhận → `(iv)` quá hạn `valid_until <= now` (`Q-S4-11`) → `(v)` tin `hidden`/`closed`/xóa mềm hoặc hộ xóa mềm (`Q-S4-5(b)`) → `(vi)` thiếu tồn kho (`Q1(a)`); `429` (`throttle:rfq-action`).
- **Test:** chấp nhận hợp lệ cả hai chiều (`quoted` do thương lái, `responding` do hộ nuôi), khớp từng trường `agreement` với dòng `accepted`; unit test `VndMoneyTest`; **bắt buộc kiểm tra khi RFQ đã đạt số phiên bản tối đa (`max_quotation_versions`), bên nhận vẫn gọi được `confirm` (chỉ `counter` bị chặn — `Q-S4-3`)**; bên gửi bị chặn tự chấp nhận (409); phiên bản cũ; hết hạn đúng biên; tin `hidden`/`closed`/xóa mềm; số lượng vượt/bằng tồn (biên); không trừ tồn, không tạo đơn; bấm đúp (lần 2 → 409); DB `1062 uq_quote_one_accepted → 409`; audit đủ hai `user_id` + `rfq_status` cũ/mới; rollback audit; `RfqLockContractTest` (`DB::listen`); IDOR đủ vai; chạy thật song song 6 kịch bản × 30 vòng (`a`–`f`).
- **Không làm:** tạo đơn/trừ kho (`S5-01`), thông tin liên hệ (`S4-06b`).
- **Rủi ro & Câu hỏi mở cho Sprint 5:** `available_quantity_kg` chỉ được trừ khi tạo đơn ở Sprint 5 (`Q1`); giữa lúc chốt thỏa thuận và lúc tạo đơn tồn kho chưa phản ánh thỏa thuận nên hai thỏa thuận trên cùng lô hàng đều có thể qua kiểm tra. **Câu hỏi mở cần chốt khi lập kế hoạch Sprint 5:** thỏa thuận đã chốt (`accepted`) nhưng không tạo được đơn vì hết hàng ở Sprint 5 sẽ xử lý thế nào (thông báo, hủy thỏa thuận hay đàm phán lại)?

### S4-06b — Hiển thị thỏa thuận, liên hệ, ma trận trạng thái — cỡ M (~200 dòng)
- **Mã:** BR23, US18, AC10.
- **Nội dung:** (1) khối `agreement` ổn định trong chi tiết RFQ; (2) sau `accepted`, trả `contact` cho **cả hai bên** theo Q-S4-7 (đề xuất: họ tên + SĐT của đối tác; với bên mua thêm địa chỉ hộ nuôi để nhận/giao hàng; không email); trước `accepted` **không** trả; Admin chỉ đọc không cần liên hệ; (3) `RfqStateMachineMatrixTest` — kiểm bằng bảng dữ liệu mọi cặp (trạng thái RFQ × hành động × vai) ⇒ mã HTTP mong đợi (đảm bảo mọi chuyển trạng thái không hợp lệ đều `409`); (4) hợp nhất `docs/API_RFQ.md` cho toàn bộ endpoint Sprint 4.
- **Không làm:** nhắn tin/chat, thông báo.
- **Rủi ro:** vừa — lộ thông tin liên hệ là quyết định riêng tư; sai điều kiện thì rò dữ liệu → test âm bắt buộc cho mọi trạng thái trừ `accepted`.

### S4-H — Củng cố đồng thời (đặt SAU `S4-06b`, trước khi triển khai production) — cỡ M (~250 dòng)
- **Mục tiêu:** (1) áp dụng **Phương án D** xử lý deadlock MySQL (`1213`/`40001`): `DB::transaction` với tham số `attempts` thử lại, ánh xạ `503` JSON tiếng Việt khi kiệt số lần thử lại, ghi log cảnh báo mỗi lần thử lại, và bảo đảm mọi tác dụng phụ ngoài DB chạy sau commit; (2) rà soát và xử lý các điểm `lockForUpdate()` không phải PK / có nguy cơ gap lock đã phát hiện khi rà soát `backend/app` ở `S4-04`:
  - `backend/app/Services/Raft/RaftService.php:143–148` (`supply_listings` theo `raft_id` + `status` + `ORDER BY id` — nguy cơ **Trung bình–Cao**).
  - `backend/app/Services/Supply/SupplyImageService.php:43–48` (`supply_images` theo `listing_id` + `ORDER BY sort_order, id` — nguy cơ **Trung bình**, `supremum` gap lock khi 2 hộ cùng tải ảnh ở cuối bảng).
  - `backend/app/Services/Supply/SupplyImageService.php:217–222` (`supply_images` `ORDER BY sort_order, id LIMIT 1 FOR UPDATE` — nguy cơ **Thấp–Trung bình**).
  - `backend/app/Services/Farm/FarmService.php:54–57` (`farms.owner_user_id` UK chưa tồn tại — nguy cơ **Trung bình**, gap lock khi 2 hộ mới cùng tạo hồ sơ).
  - `backend/app/Services/Verification/VerificationService.php:87–90` (`farms.owner_user_id` UK trên nhánh lỗi chưa có hộ — nguy cơ **Thấp**) và đối chiếu thứ tự khóa `verification_requests` ↔ `farms` tại dòng `215–227`/`270–282`.

### S4-A1 — API Admin giám sát RFQ & báo giá chỉ đọc (đặt NGAY SAU `S4-H`; `Q-S4-13` cập nhật 20/12/2026) — cỡ M (~300 dòng)
- **Mã:** FR51 (`ADR-0006` §19).
- **Quyền & chỉ đọc:** chỉ `ADMIN` (`auth:sanctum`, `active`, `role:ADMIN`, rate limit đọc riêng); `TRADER`/`FARMER`/`CUSTOMER` → `403`, khách → `401`. Không có endpoint ghi cho Admin; thêm test hồi quy khẳng định `ADMIN` gọi `counter`/`confirm`/`reject`/`cancel`/`submit quotation` vẫn nhận `403`.
- **Endpoints:**
  - Danh sách RFQ: phân trang mặc định `20`, tối đa `100`; lọc theo `status`, khoảng ngày, tìm theo mã `code`; sắp xếp mới cập nhật trước (`updated_at DESC, id DESC`). **Không** ghi `audit_logs`.
  - Chi tiết RFQ: toàn bộ phiên bản báo giá theo `version_no` (giá, số lượng, điều kiện giao nhận/thanh toán, ngày giao, ghi chú, lý do từ chối/hủy, hạn, `display_status`/`is_expired`, dòng thời gian suy từ dữ liệu và `audit_logs`, khối `agreement` nếu đã chốt). Ghi 1 bản ghi `audit_logs` (`rfq.admin.view`, chỉ lưu `rfq_id` và `admin_id`, không lưu nội dung).
- **Resource & riêng tư:** dùng **Resource riêng cho Admin** (không tái dùng Resource của hai bên); **không** trả SĐT, email, địa chỉ, tọa độ bè, `closed_by`/user id nội bộ; chỉ trả tên hiển thị hai bên (tên hộ nuôi; tên thương lái theo hồ sơ). Eager-load chống N+1 (`preventLazyLoading`); kiểm `EXPLAIN` danh sách, nếu thiếu chỉ mục toàn bảng theo trạng thái & ngày thì đề xuất migration mới `idx_rfq_admin (status, created_at)` (không sửa migration đã commit).
- **Test:** ma trận quyền `401`/`403`, Admin gọi endpoint ghi → `403`, không lộ liên hệ, audit chỉ ghi khi xem chi tiết (không ghi khi xem danh sách), lọc & phân trang, chi tiết đủ mọi phiên bản kể cả RFQ `expired`/`cancelled`/`accepted`, Admin xem tất cả trong khi người dùng thường vẫn giữ `404` trên API hai bên, toàn bộ test S4 cũ giữ xanh.

### S4-A2 — Giao diện Admin `/admin/giao-dich` (tab "Yêu cầu báo giá", chỉ đọc; đặt NGAY SAU `S2-14b`) — cỡ M
- **Mã:** FR51 (`ADR-0006` §19). Phụ thuộc `S4-A1` và `S2-14b` (cần `AdminWorkspaceLayout`). `S6-03` và `S6-07` sau này chỉ mở rộng thêm tab **Đơn hàng**, không làm lại phần RFQ.
- **Nội dung:** lối vào `"Giám sát giao dịch"` trên thanh bên Admin; bảng Desktop, thẻ Mobile, bộ lọc, đủ 4 trạng thái; chi tiết dạng dòng thời gian các phiên bản (bên gửi, giá, số lượng, điều kiện, ghi chú, trạng thái, thời điểm), nhãn `"Chỉ xem"` rõ ràng, **không** có bất kỳ nút ghi nào; tuân thủ `CONVENTIONS.md` mục 6 (Impeccable, UI/UX Pro Max, 360/768/1280px).
- **Minh bạch người dùng (gắn vào `S4-07`, `S4-08`, `S4-09`):** thêm dòng nhắc dưới ô ghi chú ở RFQ và báo giá (chuỗi tập trung ở file nội dung): *"Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại."*

---

## 8. Đối chiếu đặc tả giao diện với schema/API và bản vá đề xuất

> **Không sửa file spec trong lát này.** Bản vá dưới đây là danh sách đề xuất; chủ dự án duyệt rồi mới sửa (commit `docs(ui-spec)` riêng) hoặc tạo migration.

| # | Điểm lệch | Spec nói | Schema/API thực tế | Đề xuất |
|---|---|---|---|---|
| **1** | Form tạo RFQ (S4-07) | `expected_delivery_date`, `delivery_location` (tùy chọn), `note` tối đa **500**; không có `target_unit_price` | Cột `needed_by_date`; **không có** `delivery_location`; `note` tối đa **1000**; có `target_unit_price` (số nguyên > 0, tùy chọn); `size_grade_id` bắt buộc khớp tin; API S4-01 **không** nhận trường lạ | **Sửa spec** (không thêm migration): đổi tên → `needed_by_date`; **bỏ** `delivery_location` (nếu cần, thương lái ghi vào `note`); `note` 1000; thêm ô "Đơn giá mong muốn (VNĐ/kg)"; kích cỡ hiển thị chỉ-đọc kế thừa từ tin; ngày nhận `>= hôm nay`. *Chỉ khi chủ dự án muốn địa điểm giao nhận có cấu trúc* → migration mới `rfqs.delivery_location VARCHAR(255) NULL` + đồng bộ schema |
| **2** | Form báo giá (S4-08) | Một ô `terms`/`note` ≤1000 | `delivery_terms`(500) + `payment_terms`(500) + `delivery_date` + `note`(1000) + `valid_until`; `valid_until` **do server đặt** (3 ngày), không cho nhập | **Sửa spec:** tách 4 ô; thêm "Ngày giao dự kiến"; hiển thị chỉ-đọc "Hiệu lực đến dd/mm/yyyy HH:mm"; nhắc `payment_terms` chỉ là mô tả ngoại tuyến |
| **3** | Công thức đối soát (S5-08) | `Giá trị cuối = Khối lượng thực tế × Đơn giá cuối` | `final_amount = ROUND(actual_weight_kg × final_unit_price, 0) + adjustment_amount` (cột sinh ra, `adjustment_amount` có thể âm, có `adjustment_note` ≤500) | **Sửa spec:** thêm ô "Điều chỉnh đã thỏa thuận (VNĐ, có thể âm)" + "Lý do điều chỉnh"; công thức hiển thị đủ; UI **không tự tính** số chính thức, chỉ hiển thị giá trị server trả về (ví dụ test `25 × 850.000 = 21.250.000` vẫn đúng khi điều chỉnh = 0); làm rõ quy tắc làm tròn của MySQL |
| **4** | Lịch sử phiên bản đối soát (S5-08) | Liệt kê các phiên bản đối soát trước (bất biến) | `order_settlements` là **1-1 với đơn**, chỉ giữ revision hiện tại (`revision_no`); revision cũ chỉ còn trong `order_events.payload` (JSON) và quyết định của từng revision nằm ở `settlement_confirmations` | **Quyết định ở lúc lập kế hoạch Sprint 5** (không chặn Sprint 4). Đề xuất: **không thêm bảng**; `S5-03/S5-04` bắt buộc ghi `payload` chứa **bản chụp đầy đủ** mỗi revision (`actual_weight_kg, final_unit_price, adjustment_amount, adjustment_note, final_amount, revision_no`) và cung cấp API dẫn xuất `GET /orders/{id}/settlement/revisions`; sửa spec nói rõ nguồn dữ liệu. Phương án thay thế (cần migration): bảng `order_settlement_revisions` bất biến |
| **5** | Ghi nhật ký khi tải tài liệu xác minh (S6) | Tên action `verification.document.view` | **Đã ghi audit đúng** cho ADMIN (`VerificationService`, S2.5), nhưng tên thật là `farm.verification.document.view` (`AuditAction::FarmVerificationDocumentView`); ADR-0003 cũng ghi `verification.document.view` | **Không cần sửa code/migration.** Sửa **chữ** trong spec Sprint 6 và ADR-0003 sang `farm.verification.document.view`; ghi chú: chỉ lượt tải của ADMIN được audit (hộ nuôi tải tệp của chính mình không audit — đúng ADR-0003) |
| 6 | Endpoint phản hồi báo giá (S4-07 `rfqApi.js`) | `POST /quotations/{id}/responses` (theo SDPS 11.4) | Kế hoạch dùng hành động tường minh `counter` / `reject` / `confirm` (CONVENTIONS 2.4: không dùng endpoint "phản hồi" chung) | **Sửa spec** (và ghi chú lệch SDPS trong ADR-0006): thay `/responses` bằng 3 endpoint trên |
| 7 | Tabs/lọc của thương lái (S4-07) và hộ nuôi (S4-08) | Tab thương lái "Chờ hộ nuôi phản hồi"; hộ nuôi lọc mặc định `sent`/`responding` | Với ngữ nghĩa lượt ở Mục 4.1: hộ nuôi cần xử lý = `sent`+`responding` ✔ khớp; **thương lái "đang chờ hộ nuôi" = `sent`+`responding`**, còn `quoted` = **đến lượt thương lái** | **Sửa spec** tab thương lái: "Chờ hộ nuôi phản hồi" = `sent,responding`; "Đến lượt bạn" = `quoted` (dùng tham số `status=sent,responding`) |
| 8 | Nhãn/giá trị Sprint 5 | Phương thức `bank_transfer_offline`; nhãn đơn `in_progress` = "Đang thực hiện"; endpoint `PUT /orders/{id}/actual-data` | CHECK schema: `cash\|bank_transfer\|other`; SDPS B5 `in_progress` = "Đang xử lý"; CONVENTIONS 2.4 yêu cầu hành động rõ nghĩa thay vì `PUT` chung | Ghi để xử lý khi lập kế hoạch Sprint 5 (không thuộc Sprint 4): **sửa spec** theo schema/SDPS |
| 9 | Spec S6-07 "Giám sát giao dịch" (RFQ) | Có tab RFQ chỉ đọc cho Admin | Chưa có endpoint admin riêng cho RFQ | Hoặc `S4-02a` cho Admin đọc toàn bộ (Q-S4-13) và `S6-03` chỉ thêm đơn hàng/thống kê; hoặc `S6-03` tạo `GET /admin/rfqs` |

---

## 9. Điểm mơ hồ và câu hỏi cần chủ dự án quyết

Mỗi mục có **đề xuất** (mặc định nếu anh chấp nhận). "Chặn" = lát chưa được bắt đầu khi chưa chốt.

| Mã | Câu hỏi | Đề xuất | Chặn |
|---|---|---|---|
| **Q-S4-1** | Chống RFQ trùng? | **Có.** Mỗi thương lái chỉ 1 RFQ ở `new/sent/responding/quoted` cho mỗi tin đăng; kiểm trong service dưới khóa tin đăng; không đổi schema; RFQ `accepted/rejected/expired/cancelled` không chặn gửi lại. Bác đề xuất thì bỏ `S4-01b` | S4-01b |
| **Q-S4-2** | Ngữ nghĩa `new` / `responding` / `quoted`, và "từ chối" có kết thúc RFQ không? | **Đã chốt (ADR-0006):** `sent`+`responding` = lượt hộ nuôi, `quoted` = lượt thương lái, `new` không dùng; từ chối = RFQ `rejected` (kết thúc); mọi trạng thái kết thúc là ĐIỂM CUỐI không quay đầu. | ~~S4-03b trở đi~~ (ADR-0006) |
| **Q-S4-3** | Giới hạn số vòng thương lượng? | **Đã chốt (ADR-0006):** mặc định **10 phiên bản/RFQ** (tính cả V1), cấu hình `rfq.max_quotation_versions`; vượt thì `counter` trả `409`; khi đạt tối đa bên nhận **vẫn được `confirm`/`reject`**. | ~~S4-04~~ (ADR-0006) |
| **Q-S4-4** | Ai được rút (withdraw) đề xuất của mình khi đối tác chưa phản hồi? | **Đã chốt (ADR-0006 §16):** **KHÔNG** có endpoint `withdraw` trong MVP (giữ nguyên tắc điểm cuối); `withdrawn` chỉ phát sinh khi thương lái hủy RFQ lúc đề xuất chờ là của chính họ. Rủi ro gõ nhầm giá được chấp nhận có ý thức, giảm nhẹ bằng xác nhận tóm tắt/cảnh báo lệch giá ở `S4-08`/`S4-09` và điểm mở `Q3` Sprint 5 (hủy đơn `pending_confirmation` không phạt). | ~~S4-05a~~ (ADR-0006) |
| **Q-S4-5** | Tin đăng hết hàng/ẩn/đóng khi đang đàm phán hoặc lúc chấp nhận? | **Đã chốt & điều chỉnh (ADR-0006):** (a) gửi V1 bắt buộc tin `open`; (b) `counter`/`confirm` CHỈ chặn `409` khi `hidden`/`closed`/xóa mềm (tin hoặc hộ), KHÔNG chặn `open`/`pending_review`/`sold_out`/`rejected`; (c) từ chối/hủy/hết hạn luôn cho phép; (d) bảo vệ tồn bằng `Q-S4-6` & `Q1(a)`. | ~~S4-03b, S4-04, S4-06a~~ (ADR-0006) |
| **Q-S4-6** | Số lượng trong báo giá có được vượt tồn? | **Đã chốt (ADR-0006):** Không — `quantity_kg <= available_quantity_kg` hiện tại cho mọi phiên bản báo giá (vượt → `422` nêu lượng còn lại, so bằng `DecimalQuantity`); RFQ ban đầu vẫn được vượt; `S4-06a` kiểm lại (thiếu → `409`). | ~~S4-03b~~ (ADR-0006) |
| **Q-S4-7** | Ai thấy liên hệ đối tác, khi nào (BR23)? | Trước thỏa thuận: chỉ tên doanh nghiệp/tên hộ nuôi + khu vực. **Sau `accepted`**: hai bên thấy họ tên + SĐT của nhau; thương lái thấy thêm địa chỉ hộ nuôi (để nhận hàng). Không lộ email, tọa độ bè. Admin không cần | S4-06b |
| **Q-S4-8** | Người ngoài cuộc truy cập `GET /rfqs/{id}`: 403 hay 404? | **404** (không tiết lộ RFQ tồn tại; `id` tuần tự dễ dò). Khác tiền lệ bè nuôi (403) nên cần anh xác nhận | S4-02a/b |
| **Q-S4-9** | Lưu **lý do** từ chối/hủy ở đâu? | **Migration bổ sung nhỏ:** `quotations.response_note VARCHAR(500) NULL` (trong S4-03a) và `rfqs.closed_note VARCHAR(500) NULL` (trong S4-05a); đồng bộ `sc_lobster_schema.sql`. Phương án B (chỉ audit) không cho đối tác xem lý do → trái spec S4-09 | S4-03a, S4-05a |
| **Q-S4-10** | Khóa phòng thủ ở DB cho "tối đa 1 báo giá chờ" và "tối đa 1 thỏa thuận" mỗi RFQ? | **Có** (cột sinh `pending_rfq_id`, `accepted_rfq_id` + `UNIQUE`, cùng kiểu `verification_requests.pending_farm_id` đã làm ở Sprint 2). Service vẫn là lớp chính | S4-03a |
| **Q-S4-11** | Hai hạn (RFQ 7 ngày, báo giá 3 ngày) chồng nhau xử lý thế nào? | **Đã chốt Phương án A (ADR-0006, RÀNG BUỘC):** `rfqs.expires_at` chỉ chi phối RFQ ở trạng thái `sent`; khi tạo báo giá, `valid_until = now + quotation_validity_days` (không cắt theo `rfqs.expires_at`, không sửa `rfqs.expires_at`). Khi RFQ đã `quoted`/`responding`, `S4-04`/`S4-05b`/`S4-06a` BẮT BUỘC kiểm theo `quotation.valid_until`. | ~~S4-05b~~ (ADR-0006) |
| **Q-S4-12** | Đề xuất lại giống hệt phiên bản trước? | **Đã chốt (ADR-0006):** chặn **422** so trên 5 trường thương mại (`unit_price`, `quantity_kg`, `delivery_terms`, `payment_terms`, `delivery_date`) sau chuẩn hóa (`trim`, `""`=`null`, `DecimalQuantity`); `note` không tham gia so sánh; thông báo hướng sang "Chấp nhận". | ~~S4-04~~ (ADR-0006) |
| **Q-S4-13** | Admin xem danh sách/chi tiết RFQ ở Sprint 4? | **Đã chốt & kéo sớm (ADR-0006 §19, 20/12/2026):** giữ `S4-02a`/`S4-02b` chỉ cho `TRADER`/`FARMER`; tách 2 lát mới chỉ đọc cho Admin (FR51): **`S4-A1`** (API đọc RFQ/báo giá, ngay sau `S4-H`; audit `rfq.admin.view` chỉ khi xem chi tiết, Resource riêng không lộ liên hệ) và **`S4-A2`** (UI `/admin/giao-dich` tab "Yêu cầu báo giá", ngay sau `S2-14b`). `S6-03`/`S6-07` sau này chỉ mở rộng thêm tab Đơn hàng. | ~~S4-02a~~ (ADR-0006 §19) |
| **Q-S4-14** | Điểm móc thông báo `S6-06` | **Không tạo event/listener trong Sprint 4** (YAGNI). Mỗi chuyển trạng thái đã gom về **một điểm** trong service (nơi ghi audit); `S6-06` thêm phát event đúng điểm đó. Bảng điểm móc ở Mục 10 | S6-06 |
| **Q-S4-15** | Hộ nuôi được từ chối RFQ khi chưa báo giá? | **Đã chốt (ADR-0006 §17):** **Có** (`POST /api/v1/rfqs/{rfq}/reject`, chỉ khi `sent`); bổ sung cột lý do tối thiểu bằng migration mới theo mẫu `orders.cancelled_by/cancel_reason` + `quotations.reject_reason` và đồng bộ `sc_lobster_schema.sql`. | ~~S4-05a~~ (ADR-0006) |
| **Q-S4-16** | Đặt tên endpoint thương lượng | **Đã chốt (ADR-0006):** endpoint hành động tường minh `counter`/`reject`/`confirm` gắn với `{quotation}` (không còn mới nhất → `409`); `confirm` dẫn tới `accepted` và tách bạch `POST /orders/{order}/confirm`; đồng bộ spec UI trước `S4-07`. | ~~S4-04~~ (ADR-0006) |
| **Q1** | Ai trừ `available_quantity_kg`, khi nào? | Trừ **khi tạo đơn** (`S5-01`, trong transaction có khóa), cộng lại khi hủy đơn. **S4-06 không đổi tồn kho** | S4-06a |
| **Q2** | Ý nghĩa "hai bên xác nhận" | Đã phản biện ở Mục 2.1 — **đồng ý** với 3 điều kiện kèm theo | S4-06a |

Mặc định rate limit đề xuất (có căn cứ: bám mức đã dùng cho RFQ tạo mới, 30 lần/10 phút/người; đều cấu hình được qua `.env`, điều chỉnh khi có số liệu thật): `rfq-negotiate` (V1, counter) **30/10 phút/user**; `rfq-action` (reject, cancel, confirm) **60/10 phút/user**; đọc `rfq-read` **120/phút/user**.

---

## 10. Điểm móc thông báo cho `S6-06` (chưa cài đặt trong Sprint 4)

| Điểm móc (ghi audit trong service) | Action audit | Người nhận thông báo |
|---|---|---|
| Tạo RFQ (`S4-01`, đã có) | `rfq.create` | Chủ `seller_farm` (US14) |
| Gửi báo giá V1 | `quotation.create` *(các hành động báo giá sau cùng tiền tố `quotation.*`)* | Thương lái chủ RFQ |
| Đề xuất lại | `quotation.counter` | Bên còn lại |
| Từ chối đề xuất / từ chối RFQ | `quotation.reject`, `rfq.reject` | Bên còn lại |
| Hủy RFQ | `rfq.cancel` | Chủ `seller_farm` |
| Chốt thỏa thuận | `quotation.confirm` | Bên đề xuất bản được chấp nhận |
| Hết hạn | `rfq.expire`, `quotation.expire` | Cả hai bên |

---

## 11. Bảo mật riêng

**Ma trận IDOR theo endpoint** (mỗi ô là một test riêng bắt buộc):

| Endpoint | TRADER chủ RFQ | TRADER khác | FARMER chủ `seller_farm` | FARMER khác | CUSTOMER | ADMIN | Khách |
|---|---|---|---|---|---|---|---|
| `GET /rfqs` | chỉ RFQ của mình | chỉ của họ | chỉ gửi tới hộ mình | chỉ của họ | 403 | tất cả, đọc | 401 |
| `GET /rfqs/{rfq}` | ✔ | 404 | ✔ | 404 | 403 | ✔ đọc | 401 |
| `POST /rfqs/{rfq}/quotations` | 403 | 403 | ✔ (đúng lượt) | 404 | 403 | 403 | 401 |
| `POST /quotations/{q}/counter` | ✔ khi là bên nhận | 404 | ✔ khi là bên nhận | 404 | 403 | 403 | 401 |
| `POST /quotations/{q}/reject` | ✔ khi là bên nhận | 404 | ✔ khi là bên nhận | 404 | 403 | 403 | 401 |
| `POST /quotations/{q}/confirm` | ✔ khi là bên nhận | 404 | ✔ khi là bên nhận | 404 | 403 | 403 | 401 |
| `POST /rfqs/{rfq}/reject` | 403 | 403 | ✔ khi `sent` | 404 | 403 | 403 | 401 |
| `POST /rfqs/{rfq}/cancel` | ✔ | 404 | 403 | 404 | 403 | 403 | 401 |

*(Nếu Q-S4-8 chọn 403 thì thay mọi ô 404 bằng 403 qua `RfqPolicy`.)* Quy tắc chung: Admin **không** ghi/chuyển trạng thái RFQ; "bên gửi tự phản hồi bản của mình" luôn bị chặn ở tầng service (không chỉ UI).

- **Rate limit:** các limiter ở Mục 9; trả `429` JSON tiếng Việt như `rfq-create`.
- **Không lộ dữ liệu riêng tư:** Resource chỉ trả trường được liệt kê; không trả `phone/email/address/owner_user_id/latitude/longitude/storage_path`; thông tin liên hệ chỉ sau `accepted` (S4-06b); thông báo lỗi không nêu ID/mã của đối tượng không thuộc người gọi.
- **Audit:** mọi chuyển trạng thái ghi `audit_logs` **trong cùng giao dịch** (rollback nếu lỗi — đã có test mẫu ở S4-01); `actor_user_id = NULL` cho hệ thống; `old_values/new_values` chỉ chứa id, trạng thái, số liệu thương mại (đơn giá, số lượng), **không chứa văn bản tự do** (`note`, `reason`, điều khoản) vì có thể chứa thông tin cá nhân; `AuditMetadataSanitizer` vẫn là lớp phòng thủ.
- **Không xóa cứng** `rfqs/quotations` (CONVENTIONS 2.3); chặn `delete` ở model.
- **Tiền/khối lượng:** `unit_price` nguyên; khối lượng chuỗi `DecimalQuantity`; không `float`.
- **Nhật ký an toàn:** log không chứa SĐT đầy đủ, ghi chú, lý do.

---

## 12. Rủi ro tổng hợp và việc nằm ngoài phạm vi

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Hai thỏa thuận ở hai RFQ cùng tranh một lượng hàng (không giữ chỗ) | Cao | `S4-06a` kiểm tồn khi chấp nhận; `S5-01` kiểm lại dưới khóa và báo `409`; cân nhắc "giữ chỗ" nếu thực tế xảy ra nhiều (quyết định Sprint 5) |
| Khóa sai thứ tự hoặc khóa khoảng gây deadlock | Vừa | Áp dụng 3 luật khóa `ADR-0006` §15 (`rfqs` PK → `supply_listings` PK → `quotations` PK, cấm `ORDER BY ... FOR UPDATE`), test `RfqLockContractTest`, chạy song song thật mỗi lát và củng cố retry ở `S4-H` |
| Scheduler không chạy khi triển khai | Vừa | Endpoint tự kiểm hạn; checklist `R-04`/`R-05`; kiểm tra `schedule:list` trong test |
| Đổi schema (`response_note`, `closed_note`, cột sinh) | Vừa | Chỉ khi Q-S4-9/10 được duyệt; migration mới (không sửa migration cũ), đồng bộ file `.sql` bằng commit `docs(schema)` riêng |
| Lệch spec UI ↔ API (Mục 8) | Vừa | Vá spec trước `S4-07` (Quy tắc 8 ROADMAP: ưu tiên hợp đồng API thực tế) |
| Lộ thông tin liên hệ sớm | Cao (nếu sai) | Test âm cho mọi trạng thái trừ `accepted` |

**Ngoài phạm vi Sprint 4 API:** tạo đơn và trừ kho (`S5-01`), thông báo (`S6-06`), giao diện (`S4-07..09`), nhắn tin, đặt cọc/thanh toán, đề xuất nhiều hộ nuôi cho một RFQ.

## 13. Việc cần làm ngay sau khi anh duyệt

1. Anh trả lời Mục 9 (đặc biệt **Q1, Q2, Q-S4-1, Q-S4-8, Q-S4-9, Q-S4-10**).
2. Tôi ghi `docs/adr/0006-rfq-negotiation-and-agreement.md` (bối cảnh, quyết định, phương án đã loại, hệ quả) — commit `docs(adr)`.
3. (Tùy chọn) vá 9 điểm ở Mục 8 trong một commit `docs(ui-spec)`.
4. Bắt đầu lát đầu tiên theo Mục 3 bằng lệnh: `Làm lát S4-01b` hoặc `Làm lát S4-02a trong docs/ROADMAP.md. Thực hiện theo AI_WORKFLOW.md.`
