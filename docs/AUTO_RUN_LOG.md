# Nhật ký kiểm rà & chạy tự động (AUTO_RUN_LOG)

## Phiên 2026-12-20 — Đóng S4-06a & đối chiếu bộ test `QuotationConfirmApiTest`

### 1. Xác nhận hoàn thành `S4-06a`
- Cập nhật dòng `S4-06a` trong `docs/PROGRESS.md` từ `Chờ xác nhận` → `Xong`, gắn 2 hash `8200157, d2f63ed`.
- Commit riêng: `35d0090` (`docs(progress): close s4-06a`).

---

### 2. Danh sách đầy đủ test trong `QuotationConfirmApiTest` TRƯỚC khi bổ sung (6 method / 11 ca)

1. `test_trader_and_farmer_can_confirm_latest_quotation_returning_exact_agreement_and_sanitized_audit`
2. `test_q_s4_3_confirm_still_succeeds_at_max_quotation_versions_and_when_limit_lowered`
3. `test_q_s4_5b_listing_status_and_q1a_stock_boundaries_during_confirm` (`#[DataProvider('listingStatusDuringConfirmProvider')]` — 6 ca):
   - data set `"open allowed"` (`SupplyListingStatus::Open` → `200`)
   - data set `"pending_review allowed"` (`SupplyListingStatus::PendingReview` → `200`)
   - data set `"sold_out allowed when stock sufficient"` (`SupplyListingStatus::SoldOut` → `200`)
   - data set `"rejected allowed"` (`SupplyListingStatus::Rejected` → `200`)
   - data set `"hidden blocked 409"` (`SupplyListingStatus::Hidden` → `409`)
   - data set `"closed blocked 409"` (`SupplyListingStatus::Closed` → `409`)
4. `test_q_s4_5b_soft_deleted_listing_or_farm_and_q1a_insufficient_stock_by_001_kg_return_409`
5. `test_fixed_409_error_priority_order_step_by_step`
6. `test_idor_role_status_invalid_id_double_confirm_db_1062_audit_rollback_and_429`

---

### 3. Đối chiếu từng yêu cầu đặc tả `S4-06a`

| # | Hạng mục đối chiếu | Hiện có trước kiểm rà | Thiếu / Khoảng trống phát hiện | Đã bổ sung ở `5e1fe7e` |
|---|---|---|---|---|
| 1 | Ma trận IDOR (`401`/`403`/`404` và ID sai định dạng) | Có `401` guest không `Accept`; `403` `CUSTOMER`, `ADMIN`, `locked` TRADER; `404` `trader2`, `farmer2`, `farmerNoFarm`, ID `'abc'`, `'0'`, `'-1'` | Thiếu: tài khoản `UserStatus::Pending` (TRADER & FARMER → `403`), `locked` FARMER (`403`), ID nguyên dương không tồn tại (`999999` → `404` không `Accept`) | Đã bổ sung trong `test_additional_idor_cases_pending_account_locked_farmer_nonexistent_id_no_contact_leak_and_no_duplicate_audit` |
| 2 | Chốt thành công cả hai chiều | Có `TRADER` chốt V1 (`quoted → accepted`) và `FARMER` chốt V2 (`responding → accepted`) | Chiều `FARMER` chốt chưa assert trực tiếp bản ghi `audit_logs` (`actor_user_id`, `proposed_by`, `responded_by`, `rfq_status: responding → accepted`) | Đã bổ sung kiểm tra audit chiều `FARMER` chốt trong `test_confirm_succeeds_at_default_max_version_10_of_10_while_counter_is_blocked` |
| 3 | Tự chốt / sai lượt | Có `FARMER` tự chốt V1 (`409 not_your_turn`) | Thiếu chiều ngược lại: `TRADER` tự chốt V2 do chính mình đề xuất (`responding`) | Đã bổ sung `test_trader_cannot_self_confirm_own_counter_proposal` |
| 4 | Bấm đúp | Có `200` lần 1 → `409` lần 2 | Chưa khẳng định bấm đúp trả đúng `rfq.not_in_negotiation` và không tạo thêm bản ghi `audit_logs` thứ 2 | Đã bổ sung trong `test_additional_idor_cases_pending_account_locked_farmer_nonexistent_id_no_contact_leak_and_no_duplicate_audit` |
| 5 | Thứ tự `409` `(i)..(vi)` có test riêng | Đủ 6 bậc nhưng gộp chung 1 method `test_fixed_409_error_priority_order_step_by_step`; bậc `(i)` chỉ thử `cancelled`, bậc `(ii)` chỉ thử `countered` | Cần tách **6 test riêng** cho từng bậc `(i)..(vi)`, bao phủ đủ trạng thái RFQ không thương lượng (`sent`, `accepted`, `rejected`, `expired`, `cancelled`) và trạng thái quotation khác `sent` (`countered`, `rejected`, `expired`, `withdrawn`) | Đã bổ sung 6 method riêng `test_409_priority_i_*` .. `test_409_priority_vi_*` (13 ca test) |
| 6 | Biên `valid_until == now` | Có `valid_until == now` → `409` | Bổ sung thêm biên dương `valid_until == now + 1 second` → `200 OK` | Đã bổ sung trong `test_409_priority_iv_expired_quotation_precedes_listing_and_stock_and_allows_one_second_before_expiry` |
| 7 | `rfqs.expires_at` quá khứ mà `valid_until` còn hạn vẫn chốt được | Đạt (cả `rfq1` và `rfq2` trong test 1 dùng `expires_at = t0 - 2 ngày`, `valid_until = t0 + 2 ngày`) | Đủ | Giữ nguyên + tiếp tục kiểm trên ca V10 |
| 8 | Đủ trạng thái tin đăng (`open`, `pending_review`, `sold_out`, `rejected` được; `hidden`, `closed`, xóa mềm tin, xóa mềm hộ bị chặn) | Đạt (đủ 6 ca data provider + 2 ca xóa mềm tin/hộ) | Đủ | Giữ nguyên |
| 9 | Tồn kho bằng và vượt `0.001 kg` | Đạt (`30.000 == 30.000` → `200`; `30.000 > 29.999` → `409`) | Đủ | Giữ nguyên + thêm ca `10.000 > 9.999` ở bậc `(vi)` |
| 10 | Chốt ở phiên bản cuối `10/10` | Test 2 đặt cấu hình về `3` rồi hạ `2` (V3) | **Thiếu** ca kiểm chứng trên cấu hình mặc định thực `max_quotation_versions = 10` (chốt đúng V10/10 trong khi `counter` V10 bị `409`) | Đã bổ sung `test_confirm_succeeds_at_default_max_version_10_of_10_while_counter_is_blocked` |
| 11 | `1062 uq_quote_one_accepted` | Đạt (giả lập `QueryException` 1062 `uq_quote_one_accepted` → `409`) | Đủ | Giữ nguyên |
| 12 | Audit đủ hai `user_id` và rollback nguyên tử | Đạt (chiều `TRADER` chốt + rollback khi `AuditLog::creating` ném lỗi) | Bổ sung kiểm tra chiều `FARMER` chốt | Đã bổ sung trong ca V10 |
| 13 | Không lộ liên hệ | Đã kiểm `phone` của `farmer1`, `trader1`, `farm1` và tọa độ bè `13.4512345` | Thiếu assert tường minh không lộ `email` hai bên và `address` hộ nuôi / thương lái trên cả `POST /confirm` và `GET /rfqs/{id}` | Đã bổ sung trong `test_additional_idor_cases_pending_account_locked_farmer_nonexistent_id_no_contact_leak_and_no_duplicate_audit` |
| 14 | `agreement` khớp từng trường với dòng `accepted` | Đã khớp 8 trường chính | Thiếu assert `agreement.confirmed_at` khớp chính xác `quotations.responded_at` trong DB (ISO-8601 UTC) | Đã bổ sung trong ca V10 |
| 15 | `estimated_total_vnd` | Đạt (`QuotationConfirmApiTest` test 1 + `VndMoneyTest` 4 test) | Đủ | Giữ nguyên |
| 16 | `429` | Đạt (`throttle:rfq-action`, không `Accept` → `429` JSON) | Đủ | Giữ nguyên |

---

### 4. Danh sách đầy đủ test bổ sung (commit `5e1fe7e` — `+302/-0` dòng, không sửa test cũ)

1. `test_confirm_succeeds_at_default_max_version_10_of_10_while_counter_is_blocked`
2. `test_trader_cannot_self_confirm_own_counter_proposal`
3. `test_409_priority_i_rfq_not_in_negotiation_precedes_all_other_checks` (`#[DataProvider('nonNegotiableRfqStatusProvider')]` — 5 ca: `"sent"`, `"accepted"`, `"rejected"`, `"expired"`, `"cancelled"`)
4. `test_409_priority_ii_non_sent_quotation_precedes_turn_expiry_listing_and_stock` (`#[DataProvider('nonSentQuotationStatusProvider')]` — 4 ca: `"countered"`, `"rejected"`, `"expired"`, `"withdrawn"`)
5. `test_409_priority_iii_wrong_turn_precedes_expiry_listing_and_stock`
6. `test_409_priority_iv_expired_quotation_precedes_listing_and_stock_and_allows_one_second_before_expiry`
7. `test_409_priority_v_unavailable_listing_precedes_insufficient_stock`
8. `test_409_priority_vi_insufficient_stock_blocks_when_all_prior_checks_pass`
9. `test_additional_idor_cases_pending_account_locked_farmer_nonexistent_id_no_contact_leak_and_no_duplicate_audit`

**Kết quả chạy sau bổ sung:**
- `php artisan test tests/Feature/Rfq/QuotationConfirmApiTest.php`: **27 passed (221 assertions)** (`36.58s`).
- `.\vendor\bin\pint --test tests/Feature/Rfq/QuotationConfirmApiTest.php`: **passed (`PINT=0`)**.

---

### 5. Điểm dừng trước `S4-06b`
- Tin nhắn yêu cầu hiện tại mới chứa phần đầu `"THÔNG TIN XUẤT PHÁT"` và nhắc `"làm tiếp từ S4-06b theo mục 2"`, **chưa có nội dung "mục 2"** và **chưa có quyết định chốt `Q-S4-7`** (phạm vi hiển thị thông tin liên hệ đối tác sau khi có thỏa thuận theo `BR23`, đang là điều kiện chặn `S4-06b` trong `ADR-0006` và `docs/SPRINT4_PLAN.md`).
- Theo quy tắc `ROADMAP.md` (AI không tự quyết câu hỏi nghiệp vụ mở `Q-S4-7`), dừng lại tại đây sau khi hoàn tất đối chiếu & bổ sung test `S4-06a` để chờ chủ dự án gửi tiếp phần **mục 2** / chốt **`Q-S4-7`**.

---

## Cập nhật 2026-12-20 15:04 — Chốt `Q-S4-13` (kéo sớm giám sát RFQ/báo giá chỉ đọc cho Admin: `S4-A1`, `S4-A2`)

- Đã ghi đè phần dời sang `S6-03` của `Q-S4-13` bằng quyết định mới của chủ dự án tại:
  - `docs/adr/0006-rfq-negotiation-and-agreement-rules.md` (cập nhật §7, bổ sung §19 chi tiết 7 quy tắc bắt buộc, cập nhật bảng Điểm mở).
  - `docs/DECISIONS_TO_REVIEW.md` (tạo mới, ghi nhận `Q-S4-13`, dòng nhắc minh bạch trên `S4-07`/`S4-08`/`S4-09`, và hạng mục bắt buộc *"cần điều khoản sử dụng và chính sách bảo mật do chủ dự án soạn và nhờ pháp lý soát trước khi mở thật"*).
  - `docs/SPRINT4_PLAN.md` (bổ sung `S4-A1` ngay sau `S4-H` và `S4-A2` ngay sau `S2-14b`, cập nhật bảng Mục 9 `Q-S4-13`).
  - `docs/ROADMAP.md` (cập nhật `S6-03` và `S6-07` chỉ mở rộng thêm tab Đơn hàng).
  - `docs/PROGRESS.md` (bổ sung thứ tự `S4-A1` ngay sau `S4-H` và `S4-A2` ngay sau `S2-14b`).
- **Trạng thái chế độ tự chạy:** đã nhận `docs/AUTORUN_PROMPT.md`, tạo và chuyển sang nhánh `auto/sprint-4-6`, xác nhận baseline xanh (Backend 742/742, Frontend 151/151), ghi ngoại lệ tự chạy vào đầu `docs/PROGRESS.md` và chốt `Q-S4-7` vào `ADR-0006` §20 + `docs/DECISIONS_TO_REVIEW.md` (commit `b0b9a01`).

---

## Lát `S4-06b` — Xong (2026-12-20)
- **Commits:** `4d1fc7e` (`feat(backend)`), `5cc360c` (`test(backend)`), cộng commit `docs(rfq)` cập nhật tài liệu.
- **Tóm tắt:** triển khai `GET /api/v1/rfqs/{rfq}/contact` (`RfqPartnerContactResource`, `AuditAction::RfqContactView`, `RfqService::viewPartnerContact`), thêm cờ `can_view_contact` vào `RfqDetailResource`, giữ nguyên 100% test cũ `S4-02b`/`S4-06a`.
- **Kiểm chứng:** TDD RED 11/11 → GREEN `RfqPartnerContactApiTest` (11/11) + `RfqStateMachineMatrixTest` (112/112); hồi quy backend **865/865 PASS (6.232 assertions)**; Pint `0`; Larastan level 6 `0`; HTTP thật `401/403/404/409/200` + 2 audit không SĐT, dọn sạch DB dev (`remaining=0`).
- **Bước kế tiếp:** `S4-H` (củng cố đồng thời).

---

## Lát `S4-H` — Xong (2026-12-20)
- **Commits:** `fb61259` (`feat(backend)`), `4ac49e9` (`test(backend)`), cộng commit `docs(rfq)` cập nhật tài liệu.
- **Tóm tắt:** triển khai `TransactionRunner` + `ServiceTemporarilyUnavailableException` (`503` JSON tiếng Việt không cần `Accept`, `Log::warning` mỗi lần retry, `Log::error` khi kiệt), gắn vào toàn bộ service RFQ/Farm/Raft/SupplyImage/Verification; xử lý 5/5 điểm khóa ngoài PK (audit toàn bộ `backend/app`: 100% `lockForUpdate` nay đều lọc theo PK); bổ sung giám sát cron lỗi liên tiếp (`Log::critical` tại ngưỡng `expire_failure_alert_threshold`, reset 0 khi sạch).
- **Kiểm chứng:** TDD RED 5/5 → GREEN 5/5 (`ConcurrencyHardeningTest`); hồi quy backend **870/870 PASS (6.278 assertions)**; Pint `0`; Larastan level 6 `0`; đồng thời thật 3×30 = 90 vòng (`farm_create`, `image_upload` cuối bảng, `raft_deactivate` vs `listing_qty`): `0 deadlock`, `0 lỗi 500`, `0 lỗi 503`, dọn sạch DB & file `public` (`remaining=0`).
- **Bước kế tiếp:** `S4-A1` (API Admin giám sát RFQ & báo giá chỉ đọc, `ADR-0006` §19).

---

## Lát `S4-A1` & Đồng bộ Spec UI Sprint 4 — Xong (2026-12-20)
- **Commits `S4-A1`:** `24d4428` (`feat(backend)`), `0ac1b73` (`test(backend)`), `a4251af` (`docs(schema)`), cộng commit `docs(rfq)` cập nhật tài liệu.
- **Commit đồng bộ Spec UI Sprint 4:** `7b41ab9` (`docs(ui-spec): sync Sprint 4 UI spec with actual RFQ APIs, Q-S4-7, and Q-S4-13`).
- **Kiểm chứng `S4-A1`:** TDD RED 10/10 → GREEN 10/10 (`AdminRfqApiTest`, gồm hồi quy `ADMIN` gọi endpoint ghi → `403`); migration fresh/rollback/migrate OK; `EXPLAIN` dùng `idx_rfq_admin`; hồi quy backend **880/880 PASS (6.444 assertions)**; Pint `0`; Larastan level 6 `0`; HTTP thật đạt (`0` audit khi list, `1` audit `rfq.admin.view` khi detail, không PII), dọn sạch (`remaining=0`).
- **Bước kế tiếp:** `S2-14a` (UI Admin duyệt hồ sơ xác minh + `AdminWorkspaceLayout`), rồi `S2-14b` (UI Admin kiểm duyệt tin đăng), rồi `S4-A2` (UI Admin `/admin/giao-dich` tab RFQ chỉ đọc).

---

## Lát `S2-14a` — Xong (2026-12-20)
- **Nội dung:** `AdminWorkspaceLayout`, `adminApi.js`, `adminConstants.js`, `admin.css`, `AdminVerificationQueuePage` (`/admin/xac-minh`, tải tài liệu riêng tư qua Blob URL + `revokeObjectURL`, duyệt/từ chối validate lý do 5–500 ký tự).
- **Kiểm chứng:** Vitest TDD RED → GREEN 4/4 (`AdminVerificationQueuePage.test.jsx`), ESLint `0`, Vite build sạch, `npx impeccable detect src/` `0` cảnh báo (127 file).
- **Bước kế tiếp:** `S2-14b` (UI Admin kiểm duyệt tin đăng `/admin/kiem-duyet-tin`).

---

## Lát `S2-14b` — Xong (2026-12-20)
- **Nội dung:** `AdminListingModerationPage` (`/admin/kiem-duyet-tin`, tabs trạng thái mặc định `pending_review`, chi tiết kèm lịch sử `listing_reviews`, hành động Duyệt/Từ chối/Ẩn/Gỡ ẩn đúng máy trạng thái `S2-10` có validate lý do 5–500 ký tự).
- **Kiểm chứng:** Vitest TDD RED → GREEN 3/3 (`AdminListingModerationPage.test.jsx`), ESLint `0`, Vite build sạch, `npx impeccable detect src/` `0` cảnh báo.
- **Bước kế tiếp:** `S4-A2` (UI Admin `/admin/giao-dich` tab "Yêu cầu báo giá" chỉ đọc).

### Lát `S4-A2` — UI Admin `/admin/giao-dich` tab "Yêu cầu báo giá" chỉ đọc (`Q-S4-13`, `FR51`)
- **Commit:** `36250c0` (feat), `c5e2ea0` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `AdminTransactionsPage.test.jsx` 3/3 PASS (ban đầu RED do thiếu file; sau khi triển khai chỉnh bộ chọn `/V1 · Hộ nuôi/i` và `/V2 · Thương lái/i` tránh khớp trùng ghi chú V1/V2).
- **Hồi quy & Cổng chất lượng:**
  - Frontend full suite: **28/28 file, 161/161 PASS**.
  - ESLint: **0 lỗi, 0 cảnh báo**.
  - Vite build: sạch (`index-*.js` 480.44 kB / 134.03 kB gzip, Leaflet tách chunk riêng).
  - `npx impeccable detect src/`: **0 cảnh báo** (131 file).
- **Bước kế tiếp:** `S4-07` (UI Thương lái tạo RFQ từ `/nguon-cung/:id` & trang `/thuong-lai/rfq`).

### Lát `S4-07` — UI Thương lái Tạo RFQ & Danh sách `/thuong-lai/rfq`
- **Commit:** `108f729` (feat), `0b35715` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `TraderRfqListPage.test.jsx` 3/3 PASS, `PublicSupplyDetailPage.test.jsx` 6/6 PASS (cập nhật 1 ca nút CTA TRADER mở `CreateRfqModal` thay thông báo tạm Sprint 4), `RoleDashboardPage.test.jsx` 5/5 PASS.
- **Cổng chất lượng:** ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (140 file). Đã gắn dòng nhắc minh bạch `Q-S4-13` dưới ô ghi chú.
- **Bước kế tiếp:** `S4-08` (UI Hộ nuôi hộp RFQ `/ho-nuoi/rfq` & modal gửi báo giá đầu tiên).

### Lát `S4-08` — UI Hộ nuôi Hộp RFQ & Form Gửi Báo giá Đầu tiên
- **Commit:** `58cec1e` (feat), `78f9079` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `FarmerRfqListPage.test.jsx` 3/3 PASS, `FarmProfilePage.test.jsx` 8/8 PASS, `RoleDashboardPage.test.jsx` 5/5 PASS.
- **Cổng chất lượng:** ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (143 file).
- **Bước kế tiếp:** `S4-09` (UI Chi tiết RFQ & Luồng thương lượng nhiều vòng, xác nhận thỏa thuận, xem liên hệ đối tác).

### Lát `S4-09` — UI Chi tiết RFQ & Luồng thương lượng nhiều vòng (Hoàn tất Sprint 4)
- **Commit:** `9f95ff7` (feat), `5ec3426` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `RfqDetailPage.test.jsx` 3/3 PASS.
- **Hồi quy & Cổng chất lượng:**
  - Frontend full suite: **31/31 file, 170/170 PASS**.
  - ESLint: **0 lỗi, 0 cảnh báo**.
  - Vite build: sạch (`index-*.js` 539.68 kB / 147.35 kB gzip, Leaflet tách chunk riêng).
  - `npx impeccable detect src/`: **0 cảnh báo** (147 file).
- **Bước kế tiếp:** Lập kế hoạch **Sprint 5** (`docs/SPRINT5_PLAN.md`, `ADR-0007`, cập nhật `docs/DECISIONS_TO_REVIEW.md`) và bắt đầu `S5-01`.

### Lát `S5-01` — API Tạo đơn hàng từ Thỏa thuận (`POST /api/v1/orders`)
- **Commit:** `be9bc4e` (plan/ADR-0007), `6bbef10` (feat), `216853a` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `OrderSchemaTest` 3/3, `OrderCreateApiTest` 6/6 (93 assertions), Pint 0, Larastan level 6 (205 file) 0 lỗi.
- **Đồng thời thật DB dev (2×30 = 60 vòng):** `same_rfq` 30/30 (`1 created + 1 409`), `same_listing_stock` 30/30 (`1 created + 1 409`), `0 deadlock`, `0 error_500`, `negative_stock_count=0`, `cleanup_remaining_test_orders=0`.
- **Bước kế tiếp:** `S5-02` (API danh sách, chi tiết và chuyển trạng thái đơn hàng `confirm/start/deliver/complete/cancel`).

### Lát `S5-02` — API Danh sách, Chi tiết & Chuyển trạng thái Đơn hàng
- **Commit:** `b5cac26`, tiếp theo là commit docs progress.
- **TDD RED → GREEN:** 35/35 PASS (`OrderLifecycleApiTest` 3 + `OrderCreateApiTest` 6 + `RfqDetailApiTest` 26, 287 assertions), Pint 0, Larastan level 6 (207 file) 0 lỗi.
- **Đồng thời thật DB dev (30 vòng `deliver` vs `cancel`):** `delivered_wins=18`, `cancelled_wins=12`, `error_500=0`, `stock_invariant_violations=0`, `cleanup_remaining_orders=0`.
- **Bước kế tiếp:** `S5-03` (Migration `order_settlements` với cột sinh DB `final_amount`, API ghi nhận cân thực tế & giá cuối).

### Lát `S5-03` — Migration `order_settlements` & API Ghi nhận Cân thực tế / Giá cuối
- **Commit:** `72606a1` (feat), `eff57ee` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** 15/15 Order tests PASS (173 assertions), Pint 0, Larastan level 6 (212 file) 0 lỗi, DB dev migrated.
- **Bước kế tiếp:** `S5-04` (Migration `settlement_confirmations`, API đối soát 2 bên xác nhận/bất đồng theo `revision_no`, tăng `revision_no` khi sửa sau xác nhận, `GET /orders/{order}/settlement/revisions`, kiểm chứng đồng thời 30 vòng).

### Lát `S5-04` — Đối soát Xác nhận Hai bên & Lịch sử Phiên bản
- **Commit:** `d6834fe` (feat), `34cc688` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** 18/18 Order tests PASS (209 assertions), Pint 0, Larastan level 6 (215 file) 0 lỗi, DB dev migrated.
- **Đồng thời thật DB dev (30 vòng 2 bên confirm đồng thời):** `both_confirmed_ok=30/30`, `error_500=0`, `cleanup_remaining_orders=0`.
- **Bước kế tiếp:** `S5-05` (Migration `order_payments`, API khai báo & xác nhận/tranh chấp thanh toán ngoại tuyến, tính độc lập `payment_status`).

### Lát `S5-05` — Thanh toán Ngoại tuyến (`order_payments`) & Tính độc lập `payment_status`
- **Commit:** `a11b01f` (feat), `b82bff5` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** 21/21 Order tests PASS (252 assertions), Pint 0, Larastan level 6 (223 file) 0 lỗi, DB dev migrated.
- **Đồng thời thật DB dev (30 vòng `confirm` vs `dispute` cùng payment):** `ok_1_win_1_409=30/30`, `error_500=0`, `cleanup_remaining_orders=0`.
- **Bước kế tiếp:** `S5-06` (`GET /api/v1/orders/{order}/events` — dòng thời gian lịch sử giao dịch hợp nhất).

### Lát `S5-06` — API Dòng thời gian Lịch sử Giao dịch Hợp nhất (`GET /api/v1/orders/{order}/events`)
- **Commit:** `b975e4e` (feat), `1898ac5` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** 22/22 Order tests PASS (266 assertions), Pint 0, Larastan level 6 (224 file) 0 lỗi.
- **Bước kế tiếp:** Đồng bộ `docs/ui_spec_sprint5_orders_and_settlement.md` với hợp đồng API thực tế rồi triển khai UI `S5-07` → `S5-08` → `S5-09`.

### Lát `S5-07` — UI Danh sách & Chi tiết Đơn hàng theo Vai trò
- **Commit:** `67ae677` (sync UI spec), `270dba9` (feat), `3df30ca` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `OrderListPage.test.jsx` 3/3 PASS, `RfqDetailPage.test.jsx` 3/3 PASS; ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (156 file).
- **Bước kế tiếp:** `S5-08` (`OrderSettlementTab` — nhập cân thực tế, đơn giá cuối, điều chỉnh `adjustment_amount`, bảng đối chiếu, xác nhận/bất đồng 2 bên & lịch sử `revisions`).

### Lát `S5-08` — UI Cân thực tế, Đơn giá cuối & Đối soát Hai bên
- **Commit:** `8b4a3fb` (feat), `5d31740` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** `OrderSettlementTab.test.jsx` + `OrderListPage.test.jsx` 4/4 PASS, ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (158 file).
- **Bước kế tiếp:** `S5-09` (`OrderPaymentTab` thanh toán ngoại tuyến không thẻ/tài khoản & `OrderEventTimelineTab` dòng thời gian lịch sử giao dịch — hoàn tất Sprint 5).

### Lát `S5-09` — UI Thanh toán Ngoại tuyến & Lịch sử Giao dịch (Hoàn tất Sprint 5)
- **Commit:** `8e229f3` (feat), `a49b98c` (test), tiếp theo là commit docs.
- **TDD RED → GREEN:** 6/6 Order UI tests PASS, ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (161 file).
- **Bước kế tiếp:** Lập kế hoạch **Sprint 6** (`docs/SPRINT6_PLAN.md`, `ADR-0008`, cập nhật `docs/DECISIONS_TO_REVIEW.md`) rồi thực hiện tuần tự `S6-01` → `S6-09` & `S6-07` (không làm `S6-C1..C3` bị chặn bởi `Q12`).

### S6-01 — API Admin quản lý người dùng (`55404f5`, `9988241`)
- TDD RED (`404`) → GREEN (`AdminUserApiTest` 2/2, 24 assertions), Pint 0, Larastan level 6 (229 file) 0 lỗi.
- Khóa PK `users` qua `TransactionRunner`, chặn tự khóa (`409`), thu hồi toàn bộ Sanctum tokens, audit `user.lock` / `user.unlock`, sửa eager-load `traderProfile:user_id,business_name` khớp PK thực tế.

### S6-02 — API Admin quản lý danh mục (`8243150`, `06d1801`)
- TDD RED (`404`) → GREEN (`AdminCatalogApiTest` 2/2, 34 assertions), Pint 0, Larastan level 6 (234 file) 0 lỗi.
- Đủ 3 nhóm `areas`, `lobster-species`, `size-grades`, kiểm `max_weight_g >= min_weight_g` cả tạo & sửa một phần, audit `catalog.create`/`catalog.update`.

### S6-03 — API Admin theo dõi Đơn hàng chỉ đọc (`d404534`, `96f5794`)
- TDD RED (`404`) → GREEN (`AdminOrderApiTest` 1/1, 41 assertions), Pint 0, Larastan level 6 (238 file) 0 lỗi.
- Mở rộng giám sát chỉ đọc theo `ADR-0008` §1.3 (không đụng RFQ đã xong ở `S4-A1`), 0 PII, 0 N+1, audit `order.admin.view` chỉ ở detail.

### S6-04 — API Admin thống kê KPI (`450e21c`, `691469a`)
- TDD RED (`404`) → GREEN (`AdminStatsApiTest` 1/1, 21 assertions), Pint 0, Larastan level 6 (240 file) 0 lỗi.

### S6-05 — Migration `purchase_requests` & API B2C (`48e1d13`, `33e8e8c`)
- TDD RED (`404`) → GREEN (`PurchaseRequestApiTest` 1/1, 31 assertions), Pint 0, Larastan level 6 (245 file) 0 lỗi, đã migrate DB dev `sc_lobster`.
- Tách biệt tuyệt đối khỏi B2B RFQ (`BR25`), khóa PK `supply_listings` / `purchase_requests`, chống IDOR (`404`) & sai vai trò (`403`).

### S6-06 — Migration `notifications`, `NotificationService` & API thông báo (`6bbb405`, `cf58b7f`)
- TDD RED (`404`) → GREEN (`NotificationApiTest` + `RfqLockContractTest` 7/7, 167 assertions), Pint 0, Larastan level 6 (249 file) 0 lỗi, đã migrate DB dev `sc_lobster`.
- Toàn bộ 6 lát Backend Sprint 6 (`S6-01`..`S6-06`) đã hoàn tất!

### S6-08 — UI Yêu cầu mua hàng B2C (`f7e266c`, `8215714`)
- Vitest TDD RED → GREEN (14/14 PASS), ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (169 file).

### S6-09 — UI Chuông thông báo & `/thong-bao` (`55e2133`, `17e9919`)
- Vitest TDD RED → GREEN (`Notifications.test.jsx` 2/2 + `SiteHeader.test.jsx` 5/5 = 7/7 PASS), ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (175 file).

### S6-07 — UI Cổng Admin (`7088470`, `80d45c0`)
- Vitest TDD RED → GREEN (`AdminPortal.test.jsx` 4/4 + 3 file Admin cũ = 14/14 PASS), ESLint 0, Vite build sạch, `npx impeccable detect src/` 0 cảnh báo (180 file).
- Hoàn tất toàn bộ 9 lát Sprint 6 (`S6-01`..`S6-09`). Chuyển sang cổng kiểm chứng tổng cuối cùng (Mục 6 `AUTORUN_PROMPT.md`).

## Kiểm chứng tổng cuối cùng & Kết thúc (`2026-12-21`)
- Backend: Pint PASS, Larastan level 6 (`249/249` file, 0 lỗi), PHPUnit toàn bộ suite **910/910 PASS (6.881 assertions)**.
- Frontend: Vitest toàn bộ suite **37/37 file — 185/185 PASS**, ESLint 0 lỗi, Vite build sạch (Leaflet tách chunk riêng `150.16 kB`), `npx impeccable detect src/` 0 cảnh báo (180 file).
- DB dev `sc_lobster`: 11/11 truy vấn bất biến trả về `0`, 0 dữ liệu thử tồn dư (`admin@sclobster.local` nguyên vẹn).
- Lock audit: 61/61 lời gọi `lockForUpdate()` toàn `backend/app/` đều khóa theo PK/UK, 0 range lock.
- Đã lập báo cáo tổng kết tại `docs/AUTO_RUN_REPORT.md`. Dừng tại cuối Sprint 6 theo `docs/AUTORUN_PROMPT.md` §6.
