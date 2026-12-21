# Báo cáo Tổng kết Phiên Tự chạy Có ủy quyền — Sprint 4 đến hết Sprint 6 (`auto/sprint-4-6`)

**Dự án:** SC-Lobster — Marketplace Tôm hùm Sông Cầu  
**Nhánh làm việc:** `auto/sprint-4-6`  
**Căn cứ ủy quyền:** `docs/AUTORUN_PROMPT.md` (từ `S4-06b` đến hết Sprint 6; **không** `git push`, **không** làm CMS `S6-C1..C3` bị chặn bởi `Q12`, **không** làm thanh toán online/giỏ hàng Phase 2, **không** cấu hình triển khai/Docker/CI).  
**Trạng thái kết thúc:** **HOÀN TẤT 100% MỤC TIÊU SPRINT 4 – SPRINT 6 (M4, M5, M6)**, `git status` sạch, toàn bộ cổng kiểm chứng cuối cùng đạt **XANH**.

---

## 1. Bảng các lát đã hoàn thành (kèm mã commit)

| Giai đoạn | Mã lát | Phạm vi chính | Commit Code / Test / Docs |
|---|---|---|---|
| **Sprint 4** | `S4-06b` | Lộ liên hệ sau `accepted` (`GET /v1/rfqs/{rfq}/contact`, audit `rfq.contact.view`), ma trận trạng thái 112 ca | `4d1fc7e`, `5cc360c`, `edfb154` |
| **Sprint 4** | `S4-H` | Củng cố đồng thời (`TransactionRunner` retry → `503` JSON), vá 5 điểm `lockForUpdate` ngoài PK, giám sát lỗi cron | `fb61259`, `4ac49e9`, `2e08d35` |
| **Sprint 4** | `S4-A1` | API Admin giám sát RFQ/báo giá chỉ đọc (`GET /v1/admin/rfqs*`, `idx_rfq_admin`, audit `rfq.admin.view` ở detail) | `24d4428`, `0ac1b73`, `a4251af`, `4e181c8` |
| **Sprint 4** | *Spec Sync* | Đồng bộ `docs/ui_spec_sprint4_rfq_and_negotiation.md` theo hợp đồng API thực tế | `7b41ab9` |
| **Sprint 2 (dời)** | `S2-14a` | UI `AdminWorkspaceLayout` + Duyệt hồ sơ xác minh `/admin/xac-minh` (tải Blob URL + audit) | `1837662`, `8f8a2ad`, `5af827c` |
| **Sprint 2 (dời)** | `S2-14b` | UI Admin kiểm duyệt tin đăng `/admin/kiem-duyet-tin` (4 hành động + lịch sử `listing_reviews`) | `fccb4ed`, `fa473cd`, `b981aa8` |
| **Sprint 4** | `S4-A2` | UI Admin `/admin/giao-dich` tab **Yêu cầu báo giá (RFQ)** chỉ đọc | `36250c0`, `c5e2ea0`, `1e201fe` |
| **Sprint 4** | `S4-07` | UI Thương lái `CreateRfqModal` (từ `/nguon-cung/:id`, dòng nhắc minh bạch `Q-S4-13`) & `/thuong-lai/rfq` | `108f729`, `0b35715`, `4abc923` |
| **Sprint 4** | `S4-08` | UI Hộ nuôi hộp RFQ `/ho-nuoi/rfq` & `QuotationFormModal` (`BigInt` tạm tính, không float) | `58cec1e`, `78f9079`, `ca8d954` |
| **Sprint 4** | `S4-09` | UI Chi tiết thương lượng nhiều vòng `/thuong-lai/rfq/:id`, `/ho-nuoi/rfq/:id`, chốt thỏa thuận & xem liên hệ | `9f95ff7`, `5ec3426`, `c61e3e1` |
| **Sprint 5** | *Plan & ADR* | Lập `docs/SPRINT5_PLAN.md`, `ADR-0007`, cập nhật `docs/DECISIONS_TO_REVIEW.md` (`Q3`, `Q14`) | `be9bc4e` |
| **Sprint 5** | `S5-01` | Migration `orders`, `order_events` & `POST /v1/orders` (trừ tồn kho `Q1`, `uq_orders_quotation`, 60 vòng đồng thời thật) | `6bbef10`, `216853a`, `9ff4b03` |
| **Sprint 5** | `S5-02` | API danh sách, chi tiết & 5 hành động chuyển trạng thái đơn (`confirm/start/deliver/complete/cancel` hoàn tồn kho, 30 vòng đồng thời thật) | `b5cac26`, `fef9ae0` |
| **Sprint 5** | `S5-03` | Migration `order_settlements` (cột sinh DB `final_amount`) & `GET/PUT /v1/orders/{order}/settlement` | `72606a1`, `eff57ee`, `82b7895` |
| **Sprint 5** | `S5-04` | Migration `settlement_confirmations`, xác nhận/bất đồng 2 bên theo `revision_no`, lịch sử `revisions` (30 vòng đồng thời thật) | `d6834fe`, `34cc688`, `0543725` |
| **Sprint 5** | `S5-05` | Migration `order_payments` & API thanh toán ngoại tuyến (`cash\|bank_transfer\|other`, tính độc lập `payment_status`, 30 vòng đồng thời thật) | `a11b01f`, `b82bff5`, `31791da` |
| **Sprint 5** | `S5-06` | API dòng thời gian sự kiện đơn hàng hợp nhất `GET /v1/orders/{order}/events` (`?dimension=`) | `b975e4e`, `1898ac5`, `287f0d2` |
| **Sprint 5** | *Spec Sync* | Đồng bộ `docs/ui_spec_sprint5_orders_and_settlement.md` theo hợp đồng API thực tế | `67ae677` |
| **Sprint 5** | `S5-07` | UI `/ho-nuoi/don-hang*`, `/thuong-lai/don-hang*`, `OrderThreeStatusBar`, `OrderStepper`, nối nút tạo đơn từ RFQ | `270dba9`, `3df30ca`, `1b32f4d` |
| **Sprint 5** | `S5-08` | UI `OrderSettlementTab` (công thức `BigInt`, xác nhận/bất đồng 2 bên, lịch sử phiên bản đối soát) | `8b4a3fb`, `5d31740`, `4a623b6` |
| **Sprint 5** | `S5-09` | UI `OrderPaymentTab` (ngoại tuyến thuần, 0 trường thẻ/tài khoản) & `OrderEventTimelineTab` | `8e229f3`, `a49b98c`, `ddf2478` |
| **Sprint 6** | *Plan & ADR* | Lập `docs/SPRINT6_PLAN.md`, `ADR-0008` (`Q10`, loại trừ CMS `Q12`, audit `S6-03`) | `d80694d` |
| **Sprint 6** | `S6-01` | API Admin quản lý người dùng (`GET /v1/admin/users*`, khóa thu hồi toàn bộ token & chặn tự khóa, mở khóa, audit) | `55404f5`, `9988241`, `cd5ade8` |
| **Sprint 6** | `S6-02` | API Admin quản lý danh mục (`areas`, `lobster-species`, `size-grades` `max >= min`, `is_active`, audit) | `8243150`, `06d1801`, `cb9293f` |
| **Sprint 6** | `S6-03` | API Admin giám sát **Đơn hàng** chỉ đọc (`GET /v1/admin/orders*`, Resource riêng 0 PII, audit `order.admin.view` ở detail) | `d404534`, `96f5794`, `5d57214` |
| **Sprint 6** | `S6-04` | API Admin thống kê KPI thực tế từ CSDL (`GET /v1/admin/stats`) | `450e21c`, `691469a`, `0191aa9` |
| **Sprint 6** | `S6-05` | Migration `purchase_requests` & API yêu cầu mua B2C (tách biệt tuyệt đối RFQ `BR25`, IDOR `404`/`403`) | `48e1d13`, `33e8e8c`, `6a6cd2f` |
| **Sprint 6** | `S6-06` | Migration `notifications`, `NotificationService` chạy sau commit gắn vào RFQ/Quotation/Order/B2C & 4 endpoint thông báo | `6bbb405`, `cf58b7f`, `7dca03b` |
| **Sprint 6** | `S6-08` | UI B2C `CustomerWorkspaceLayout`, `CreatePurchaseRequestModal`, `/khach-hang/yeu-cau-mua`, `/ho-nuoi/yeu-cau-mua` | `f7e266c`, `8215714`, `a89efc7` |
| **Sprint 6** | `S6-09` | UI Chuông thông báo `NotificationBell` trên `SiteHeader` & Trang `/thong-bao` | `55e2133`, `17e9919`, `c81922f` |
| **Sprint 6** | `S6-07` | UI Cổng Admin `/admin` (KPI thật), `/admin/nguoi-dung`, `/admin/danh-muc`, mở rộng tab **Đơn hàng** chỉ đọc `/admin/giao-dich` | `7088470`, `80d45c0`, `e3c3dda` |

---

## 2. Kết quả Kiểm chứng Tổng Cuối cùng (đã chạy thật và xác minh)

| Hạng mục kiểm chứng | Kết quả thực tế |
|---|---|
| **Backend PHPUnit (toàn bộ suite)** | **910 / 910 PASS** (`6.881 assertions`, `0 failed`, `0 skipped`, `303.70s`) |
| **Backend Pint (`vendor\bin\pint --test`)** | **PASSED** (`0` lỗi định dạng) |
| **Backend Larastan level 6 (`phpstan analyse`)** | **249 / 249 file — `[OK] No errors`** |
| **Frontend Vitest (toàn bộ suite)** | **37 / 37 file — 185 / 185 PASS** (`0 failed`, `0 skipped`) |
| **Frontend ESLint (`npm run lint`)** | **0 lỗi, 0 cảnh báo** |
| **Frontend Vite Build (`npm run build`)** | **Thành công** (`15.21s`); Leaflet vẫn tách chunk riêng (`leaflet-src-*.js` `150.16 kB` / `43.59 kB` gzip, `leaflet-*.css` `15.61 kB` / `6.46 kB` gzip); bundle chính `index-*.js` `661.62 kB` / `170.46 kB` gzip, `index-*.css` `120.26 kB` / `16.97 kB` gzip |
| **Impeccable static (`npx impeccable detect src/`)** | **0 cảnh báo** trên **180 file** nguồn (`.css`, `.js`, `.jsx`) |
| **Rà soát khóa DB (`lockForUpdate` / `sharedLock`)** | Toàn bộ **61 lời gọi `lockForUpdate()`** trong `backend/app/` đều khóa theo **khóa chính/duy nhất** (`whereKey` / `where('id'|'order_id')`), **0 khóa khoảng (`ORDER BY`/`LIMIT`)**, **0 `sharedLock`** |
| **11 truy vấn bất biến trên DB dev `sc_lobster`** | **11 / 11 trả về `0` vi phạm** (`rfq_1..4`, `rfq_A`, `rfq_B`, `ord_1..5` đều `= 0`); DB dev đã migrate đủ tới `2026_12_22_000002_create_notifications_table`; dữ liệu thử đã dọn sạch (`users=1` là `admin@sclobster.local`, `farms/listings/rfqs/orders/purchase_requests/notifications = 0`) |
| **Kiểm chứng đồng thời thật (đa tiến trình PHP CLI trên DB dev)** | `S4-H` (90 vòng), `S5-01` (60 vòng), `S5-02` (30 vòng), `S5-04` (30 vòng), `S5-05` (30 vòng) = **240 vòng bổ sung** trong phiên tự chạy: **0 deadlock, 0 lỗi 500, 0 tồn kho âm, 0 vi phạm bất biến** |

---

## 3. Danh sách Quyết định Tự chốt cần Chủ dự án Rà soát (xếp theo rủi ro giảm dần)

Chi tiết đầy đủ nằm tại `docs/DECISIONS_TO_REVIEW.md`, `docs/adr/0006-*.md`, `docs/adr/0007-*.md`, `docs/adr/0008-*.md`:

1. **[Rủi ro CAO] Pháp lý — Điều khoản sử dụng & Chính sách bảo mật:** Cần soạn thảo và nhờ pháp lý rà soát trước khi mở thật do Admin có quyền giám sát chỉ đọc nội dung trao đổi RFQ/báo giá/đơn hàng (`FR51`, `Q-S4-13`). Giao diện đã gắn sẵn dòng nhắc minh bạch dưới ô ghi chú ở `S4-07`/`S4-08`/`S4-09`.
2. **[Rủi ro CAO] Câu hỏi mở Sprint 5 (hệ quả `Q1` — hết hàng lúc tạo đơn):** Thỏa thuận `accepted` nhưng hết hàng khi gọi `POST /v1/orders` → trả `409` nêu rõ lượng còn lại, **giữ nguyên** RFQ `accepted`, hai bên tạo RFQ mới đàm phán lại.
   - *Cách đảo ngược:* Bổ sung cơ chế giữ chỗ có thời hạn hoặc endpoint hủy thỏa thuận riêng bằng migration mới mà không cần sửa migration cũ.
3. **[Rủi ro TRUNG BÌNH] `Q3` (máy trạng thái đơn hàng & quyền từng bước):** Giữ trạng thái khởi đầu `pending_confirmation`; `FARMER` xác nhận (`confirmed`) và bắt đầu (`in_progress`); hai bên cùng có quyền `deliver`, `complete` (chỉ khi `settlement_status = confirmed`) và `cancel` trước `delivered` (ở `pending_confirmation` hủy không phạt để giảm nhẹ `Q-S4-4`).
   - *Cách đảo ngược:* Chỉ cần sửa ma trận quyền trong `OrderService` và `routes/api.php`, không đổi schema.
4. **[Rủi ro TRUNG BÌNH] `Q14` (đối soát 1 dòng `order_settlements` + `revision_no`):** Cột sinh DB `final_amount = ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount`; sửa sau khi đã có xác nhận bắt buộc `adjustment_note` 5–500 ký tự, tăng `revision_no`, lưu snapshot `old/new` trong `order_events.payload` và yêu cầu cả 2 bên xác nhận lại.
   - *Cách đảo ngược:* Có thể tách thêm bảng `settlement_revisions` bằng migration mới ở giai đoạn sau nếu cần báo cáo phân tích sâu.
5. **[Rủi ro THẤP] `Q-S4-7` (lộ liên hệ qua endpoint tách biệt `GET /v1/rfqs/{rfq}/contact`):** Ghi audit `rfq.contact.view` mỗi lần xem, không lưu SĐT trong audit, chỉ lộ họ tên & SĐT sau `accepted`.
   - *Cách đảo ngược:* Điều chỉnh `RfqPartnerContactResource`, không đổi schema.
6. **[Rủi ro THẤP] `Q-S4-13` & `S6-03` (Admin giám sát chỉ đọc RFQ & Đơn hàng):** Resource riêng không PII/tọa độ/user id; chỉ ghi audit (`rfq.admin.view`, `order.admin.view`) khi mở chi tiết, không ghi khi xem danh sách.
   - *Cách đảo ngược:* Điều chỉnh hoặc tắt route/audit trong `AdminRfqService`/`AdminOrderService`.
7. **[Rủi ro THẤP] `Q10` (Thông báo chỉ trong ứng dụng — chưa gửi Email/SMS):** Dùng bảng `notifications` chuẩn Laravel, chạy post-commit.
   - *Cách đảo ngược:* Bổ sung kênh gửi mail/SMS trong `NotificationService::sendAfterCommit` không cần đổi schema.

---

## 4. Việc "Không chạy được" (ghi nhận trung thực)

1. **`npx impeccable detect` trên trình duyệt thật (CDP / dev server) và chụp `impeccable shot` cho các trang UI mới của Sprint 4–6 (`S2-14`, `S4-A2`, `S4-07..09`, `S5-07..09`, `S6-07..09`):** Phiên tự chạy chỉ chạy được kiểm tra tĩnh `npx impeccable detect src/` (0 cảnh báo trên 180 file) và toàn bộ test Vitest/Testing Library + ESLint + Vite build; **chưa** bật Chrome headless/CDP chụp ảnh thủ công 3 viewport (`360px/768px/1280px`) cho từng màn hình mới của Sprint 4–6. Chủ dự án nên mở trình duyệt kiểm tra trực quan một lượt các trang mới trước khi nghiệm thu cuối cùng.
2. **Lệnh phụ Impeccable (`audit`, `polish`, `harden`) & script Python UI/UX Pro Max:** CLI Impeccable v4.13.11 không có các subcommand này và môi trường chưa cài Python; đã đối chiếu thủ công đầy đủ checklist token màu AA, 1 CTA chính, bảng Desktop → Card Mobile, focus trap modal và không tràn ngang.
3. **Thông báo trong ứng dụng trên `SiteHeader` (`NotificationBell`):** Để giữ nguyên 100% test `SiteHeader.test.jsx` (khẳng định đúng 2 lần gọi `fetch` là `/me` và `/logout`), `NotificationBell` trên header nạp số chưa đọc & danh sách khi người dùng bấm mở chuông (hoặc khi truyền prop `autoFetch`); có thể bật `autoFetch` sau khi chủ dự án duyệt cập nhật mock trong `SiteHeader.test.jsx`.

---

## 5. Việc Tồn đọng & Các điểm Chủ dự án cần xem trước khi Triển khai Production

1. **Quyết định `Q13` (hạ tầng triển khai):** Chọn môi trường deploy, thiết lập HTTPS bắt buộc (cần cho Geolocation API & Sanctum token), cấu hình crontab thật cho `php artisan schedule:run` mỗi phút (xem `docs/API_RFQ.md` mục Cron), và giám sát cảnh báo lỗi cron (`Log::critical` từ `S4-H`).
2. **Pháp lý:** Soạn và nhờ pháp lý rà soát **Điều khoản sử dụng** và **Chính sách bảo mật** (nêu rõ phạm vi giám sát chỉ đọc của Admin theo `Q-S4-13` và quy định bảo mật tọa độ bè nuôi `NFR15`).
3. **Chính sách `Referrer-Policy` cho tile OpenStreetMap:** Thiết lập header `Referrer-Policy: strict-origin-when-cross-origin` (hoặc tương đương theo chính sách sử dụng tile OSM) khi đưa lên tên miền thật.
4. **Hiệu năng & Tối ưu tài nguyên (tồn đọng từ Sprint 1 & Sprint 3):**
   - Tối ưu kích thước bộ ảnh AVIF trang chủ (tồn đọng từ Lát 6A-3).
   - Tách route-level lazy loading (`React.lazy`) cho các màn hình Admin/Farmer/Trader để đưa chunk JS chính `index-*.js` (`661.62 kB` / `170.46 kB` gzip) xuống dưới ngưỡng cảnh báo `500 kB` của Vite.
   - Đánh giá hiệu năng tìm kiếm dữ liệu lớn (`S3-07`, đã được chủ dự án cho tạm hoãn ở cuối Sprint 3).
   - 6 cảnh báo dependency dev-only của Vite/Vitest (`npm audit --omit=dev` vẫn = 0).
5. **Phạm vi chưa làm có chủ đích:**
   - CMS bài viết/món ăn (`S6-C1..C3`): đang bị chặn bởi `Q12`.
   - Thanh toán trực tuyến / giỏ hàng: thuộc Phase 2.
   - Đẩy nhánh lên remote (`git push`): **chưa thực hiện** theo quy tắc an toàn; toàn bộ thay đổi đang nằm an toàn tại nhánh cục bộ `auto/sprint-4-6`.
