# ADR-0006: Quy tắc RFQ ở Sprint 4 — thỏa thuận theo lượt, chống RFQ trùng, riêng tư đối tượng giao dịch hai bên và bổ sung schema

- **Status:** Accepted (các quyết định ở mục "Quyết định"); các điểm còn mở được liệt kê riêng ở mục "Điểm mở và lát đang chờ"
- **Date:** 2026-12-17

## Bối cảnh (Context)

`S4-01` (API tạo RFQ) đã hoàn tất. Kế hoạch `docs/SPRINT4_PLAN.md` chia phần còn lại của Sprint 4 thành 10 lát (`S4-01b` đến `S4-06b`) và nêu 18 câu hỏi nghiệp vụ. Chủ dự án đã trả lời một phần vào 17/12/2026. ADR này ghi lại các quyết định đã chốt theo `CONVENTIONS.md` mục 12 để các lát sau bám vào một nguồn duy nhất. Các câu chưa trả lời **không** nằm trong phần quyết định; chúng được ghi ở mục "Điểm mở và lát đang chờ".

Với các điểm đã chốt dưới đây, ADR này **thay thế** nội dung tương ứng trong `docs/SPRINT4_PLAN.md` (đặc biệt phạm vi của Q-S4-9 và Q-S4-10 đã được thu hẹp).

## Quyết định (Decision)

### 1. Q1 — Tồn kho nguồn cung (`available_quantity_kg`)

1. **Trừ khi TẠO ĐƠN** (lát `S5-01`, Sprint 5), trong cùng `DB::transaction` có khóa hàng (`lockForUpdate()`).
2. **Lúc chấp nhận thỏa thuận (`S4-06a`):** phải **kiểm tra** tồn kho còn đủ (`quotations.quantity_kg <= supply_listings.available_quantity_kg`, so sánh bằng `DecimalQuantity`/`bcmath`, dưới khóa theo thứ tự `rfqs → quotations → supply_listings`). Không đủ thì trả **409** với thông báo tiếng Việt "không đủ hàng". Chỉ kiểm tra, **không trừ** tồn kho, **không giữ chỗ** hàng trong lúc thương lượng.
3. **Hoàn lại số lượng khi đơn bị hủy ở trạng thái trước `delivered`:** đã đồng ý về nguyên tắc; **chi tiết là điểm mở**, sẽ chốt khi lập kế hoạch Sprint 5 (xem mục "Điểm mở").

### 2. Q2 — "Hai bên xác nhận" thỏa thuận

Bên **nhận** đề xuất mới nhất chấp nhận là đủ; bên vừa gửi đề xuất mới nhất **không** được tự chấp nhận; một thỏa thuận chỉ sinh **một** đơn (đơn tạo ở Sprint 5; `S4-06` chỉ ghi nhận thỏa thuận). Ba điều kiện kèm theo:

1. **Ghi nhận cả hai ý chí:** thỏa thuận lưu bên đề xuất (`quotations.proposed_by`) và bên chấp nhận (`quotations.responded_by`); audit ghi cả hai `user_id`.
2. **Chỉ chấp nhận đề xuất mới nhất còn hiệu lực:** đúng `version_no` lớn nhất của RFQ, `status = 'sent'`, chưa quá `valid_until`.
3. **Không giữ chỗ hàng** trong lúc thương lượng (khớp quyết định 1.2).

Thỏa thuận **không có bảng riêng**: là dòng `quotations.status = 'accepted'` cùng `rfqs.status = 'accepted'`; `orders.uq_orders_quotation` bảo đảm một thỏa thuận chỉ có một đơn.

### 3. Q-S4-1 — Chống RFQ trùng (lát `S4-01b`)

1. Mỗi thương lái chỉ có **một RFQ đang hoạt động** cho mỗi tin đăng. "Đang hoạt động" = `sent`, `responding`, `quoted`. (`new` hiện không được sinh ra nên không nằm trong tập này.)
2. RFQ ở trạng thái kết thúc (`accepted`, `rejected`, `expired`, `cancelled`) **không** chặn RFQ mới.
3. Kiểm tra trong `RfqService::createRfq`, **dưới khóa hàng tin đăng đã có sẵn** (`lockForUpdate` trên `supply_listings`), vi phạm trả **409** với thông báo tiếng Việt.
4. Lớp phòng thủ thứ hai ở DB theo quyết định 6.1; nếu DB vẫn từ chối do tranh chấp, service ánh xạ lỗi trùng khóa sang **409** (không để lộ 500).
5. `S4-01b` là thay đổi hành vi của lát đã xong: commit riêng, test mới ở file riêng, **không sửa** 51 test của `S4-01`.

### 4. Q-S4-8 — Người ngoài cuộc nhận 404

Quy tắc chung cho **đối tượng giao dịch giữa hai bên** (RFQ, báo giá, đơn hàng):

- Người dùng **không phải một trong hai bên** của giao dịch nhận **404** với thông báo chung "Không tìm thấy dữ liệu yêu cầu." — không lộ sự tồn tại của đối tượng; áp dụng cả cho thao tác ghi theo `{id}` (ví dụ `counter`, `reject`, `confirm`). Quyền đọc của Admin cho RFQ/đơn hàng sẽ được thiết kế riêng ở `S6-03` theo quyết định 7 (`Q-S4-13`).
- **403 chỉ dành cho sai vai trò** (ví dụ `CUSTOMER` hoặc `ADMIN` gọi API RFQ ở Sprint 4, `FARMER` gọi API tạo RFQ, tài khoản khóa).
- Truy vấn phải được **giới hạn theo bên liên quan ngay từ câu truy vấn** (không tải rồi mới từ chối), để cùng một phản hồi cho "không tồn tại" và "không phải của bạn".
- **Không đổi** hành vi 403 hiện có của bè nuôi/tin đăng/hồ sơ hộ nuôi (các lát đã xong, theo `ADR-0004` và tiền lệ Sprint 2).

### 5. Q-S4-9 — Cột lý do, tối thiểu, bằng migration MỚI

- Chỉ thêm **một** cột mà spec `S4-09` thực sự cần (Modal "nhập lý do từ chối"): `quotations.reject_reason VARCHAR(500) NULL`, đặt tên theo mẫu `orders.cancel_reason`. Người từ chối và thời điểm dùng `responded_by`/`responded_at` đã có (cùng mẫu `cancelled_by`/`cancelled_at`), nên không thêm cột nào khác.
- Cột chỉ được ghi một lần, cùng lúc `status → 'rejected'`; là cột vòng đời nên nằm trong nhóm cột được phép đổi của model `Quotation` (cùng `status`, `responded_by`, `responded_at`), không phá tính bất biến của nội dung thương mại.
- Thêm bằng **migration mới** trong lát `S4-05a` (khi bắt đầu dùng, theo YAGNI), không sửa migration đã commit, và đồng bộ `sc_lobster_schema.sql` bằng commit `docs(schema)` riêng.
- **Không** thêm cột lý do vào `rfqs` lúc này: spec chỉ yêu cầu Modal xác nhận khi hủy RFQ (không nhập lý do); lý do khi hộ nuôi từ chối RFQ chưa có báo giá phụ thuộc Q-S4-15 (chưa trả lời) — nếu cần sẽ tạo migration mới cùng mẫu đặt tên.

### 6. Q-S4-10 — Cột sinh làm khóa phòng thủ (CHỈ hai bất biến)

Hai cột sinh, mỗi cột có **migration mới**, **test cố ý vi phạm ràng buộc** và được **ghi vào `sc_lobster_schema.sql`** (commit `docs(schema)` riêng). Service vẫn là lớp bảo vệ chính; cột sinh chỉ là chốt chặn cuối khi có tranh chấp.

1. **Một RFQ hoạt động cho mỗi cặp (thương lái, tin đăng)** — lát `S4-01b`: cột sinh trên `rfqs` bằng `NULL` khi `status` không thuộc (`sent`, `responding`, `quoted`) và bằng khóa ghép (`buyer_id`, `listing_id`) khi đang hoạt động, kèm `UNIQUE` (đặt tên theo mẫu `uq_rfq_*`). Test: chèn thẳng hai RFQ hoạt động cùng cặp bị DB từ chối; được phép lại sau khi RFQ cũ kết thúc; không ảnh hưởng chuyển giữa các trạng thái hoạt động; khác thương lái/khác tin không xung đột. Tên cột, kiểu và `STORED`/`VIRTUAL` chốt ở bước đặc tả của lát.
2. **Tối đa một báo giá `accepted` cho mỗi RFQ** — lát `S4-03a`: cột sinh trên `quotations` bằng `rfq_id` khi `status = 'accepted'` và `NULL` ngược lại, kèm `UNIQUE`. Test: chèn/cập nhật hai báo giá `accepted` cùng RFQ bị DB từ chối.
3. **KHÔNG** thêm khóa DB cho "tối đa một báo giá đang chờ (`sent`) mỗi RFQ" (đề xuất ban đầu `pending_rfq_id`). Bất biến này do service dưới khóa `rfqs` bảo đảm, cùng `UNIQUE (rfq_id, version_no)` đã có trong schema.

### 7. Q-S4-13 — Dời quyền Admin đọc danh sách/chi tiết RFQ sang `S6-03` *(ĐÃ BỊ GHI ĐÈ MỘT PHẦN BỞI §19 — 20/12/2026)*

1. Ở các lát người dùng cuối (`S4-02a` `GET /api/v1/rfqs` và `S4-02b` `GET /api/v1/rfqs/{rfq}`), giữ nguyên **chỉ phục vụ `TRADER` và `FARMER`** (`CUSTOMER`/`ADMIN` nhận `403` ngay tại middleware vai trò).
2. *(Cập nhật 20/12/2026 — xem §19)*: Quyền Admin giám sát RFQ/báo giá chỉ đọc (FR51) **được kéo lên sớm** thành 2 lát riêng `S4-A1` (API, ngay sau `S4-H`) và `S4-A2` (UI `/admin/giao-dich`, ngay sau `S2-14b`), thay vì chờ `S6-03`/`S6-07`. `S6-03` và `S6-07` sau này chỉ mở rộng thêm phần **Đơn hàng**, không làm lại phần RFQ.
3. Nhờ tách endpoint riêng cho Admin ở `S4-A1`, các lát `S4-02a` và `S4-02b` không bị trộn nhánh `viewer_side = admin` hay Resource của hai bên.

### 8. Q-S4-2 — Ngữ nghĩa trạng thái RFQ & nguyên tắc điểm cuối *(bổ sung 19/12/2026)*

1. **`sent` và `responding`** là lượt **hộ nuôi**; **`quoted`** là lượt **thương lái**; **`new`** không dùng (vẫn giữ trong `CHECK` của schema).
2. **Từ chối một đề xuất** làm RFQ chuyển ngay sang **`rejected`** (kết thúc đàm phán); muốn tiếp tục thương lượng thì bên nhận dùng **đề xuất lại (`counter`)**.
3. **Nguyên tắc điểm cuối:** mọi trạng thái kết thúc (`accepted`, `rejected`, `expired`, `cancelled`) đều là **ĐIỂM CUỐI**, tuyệt đối không có đường chuyển quay đầu (nguyên tắc này áp dụng cả khi chốt `Q-S4-4`).
4. **Bộ lọc "cần tôi phản hồi":** hộ nuôi = `sent,responding`; thương lái = `quoted`.

### 9. Q-S4-5 — Trạng thái tin đăng khi gửi báo giá / thương lượng / chấp nhận *(bổ sung & điều chỉnh 19/12/2026)*

1. **(a) Gửi báo giá đầu tiên V1 (`S4-03b`):** bắt buộc tin đăng đang ở trạng thái **`open`** (chưa xóa mềm tin đăng và hộ nuôi chưa xóa mềm); nếu không → **`409`**.
2. **(b) Đề xuất lại (`counter`, `S4-04`) và chấp nhận (`confirm`, `S4-06a`):** **CHỈ** bị chặn **`409`** khi tin đăng ở trạng thái **`hidden`**, **`closed`** hoặc **đã xóa mềm** (tin đăng hoặc hộ nuôi). Các trạng thái `open`, `pending_review`, `sold_out`, `rejected` **KHÔNG** chặn cuộc thương lượng đang diễn ra.
   - **Lý do điều chỉnh so với đề xuất ban đầu:** theo quy tắc Sprint 2 (`S2-07`/`S2-08`), khi hộ nuôi chỉnh sửa trường cốt lõi hoặc ảnh của tin đang `open`, hệ thống tự đưa tin về `pending_review` chờ duyệt lại; nếu chặn cứng mọi trạng thái khác `open`, một thao tác sửa nội dung hợp lệ của hộ nuôi sẽ làm đóng băng các cuộc thương lượng đang mở.
3. **(c) Từ chối (`reject`), hủy (`cancel`), hết hạn (`expire`):** luôn được phép, không chặn theo trạng thái tin đăng.
4. **(d) Bảo vệ tồn kho:** bảo đảm bởi `Q-S4-6` (không cho báo giá vượt tồn kho lúc gửi) và `Q1(a)` (kiểm tra lại tồn kho lúc chấp nhận ở `S4-06a`, thiếu → `409`; trừ tồn dưới khóa ở `S5-01`).

### 10. Q-S4-6 — Giới hạn số lượng báo giá theo tồn kho hiện có *(bổ sung 19/12/2026)*

1. `quantity_kg` trong **mọi phiên bản báo giá** không được vượt `listing.available_quantity_kg` hiện tại; nếu vượt → **`422`** với thông báo tiếng Việt nêu rõ khối lượng còn lại của nguồn cung.
2. RFQ ban đầu (`S4-01`) vẫn được phép yêu cầu vượt tồn kho hiện có (không đổi hành vi đã chốt).
3. Lúc chấp nhận thỏa thuận (`S4-06a`) kiểm tra lại tồn kho hiện có; thiếu → **`409`** (`Q1(a)`).
4. Mọi phép so sánh khối lượng bắt buộc dùng `DecimalQuantity` (`bcmath`), tuyệt đối không dùng `float`.

### 11. Q-S4-11 & quy ước tên audit báo giá *(bổ sung 19/12/2026 — RÀNG BUỘC)*

1. **Công thức `valid_until` (Phương án A):** khi tạo báo giá mới, `quotations.valid_until = $now + config('rfq.quotation_validity_days')` (mặc định 3 ngày), **không** cắt ngắn theo `rfqs.expires_at` và **không** sửa đổi `rfqs.expires_at`.
2. **RÀNG BUỘC kiểm tra hạn xuyên suốt Sprint 4:**
   - `rfqs.expires_at` **chỉ chi phối** RFQ ở trạng thái **`sent`** (hạn để hộ nuôi gửi báo giá đầu tiên V1).
   - Khi RFQ đã ở trạng thái **`quoted`** hoặc **`responding`**, hạn hiệu lực là **`quotations.valid_until` của báo giá còn hiệu lực (`status = 'sent'`) mới nhất**.
   - Các lát `S4-04` (`counter`), `S4-05b` (hết hạn tự động `rfq:expire-stale`) và `S4-06a` (`confirm`) **BẮT BUỘC** kiểm tra theo `quotations.valid_until`, **KHÔNG** kiểm tra theo `rfqs.expires_at` khi RFQ đã có báo giá.
3. **Trường tính sẵn `deadline_at` (UTC/ISO-8601):** bổ sung vào `RfqSummaryResource` và `RfqDetailResource`: `sent` → `rfqs.expires_at`; `quoted`/`responding` → `valid_until` của báo giá còn hiệu lực mới nhất; trạng thái kết thúc (`accepted`/`rejected`/`expired`/`cancelled`) và `new` → `null`.
4. **Quy ước tên `audit_logs.action` cho báo giá:** mọi hành động báo giá dùng chung tiền tố **`quotation.*`** (`entity_type = quotation`): `quotation.create` (`S4-03b`), `quotation.counter` (`S4-04`), `quotation.reject` (`S4-05a`), `quotation.expire` (`S4-05b`), và **`quotation.confirm`** (`S4-06a`, ghi đủ `proposed_by`, `responded_by`, `rfq_status` cũ & mới; không lưu văn bản tự do).

### 12. Q-S4-3 — Giới hạn số vòng thương lượng *(bổ sung 19/12/2026)*

1. Mỗi RFQ có tối đa **10 phiên bản báo giá** (mặc định, tính cả báo giá đầu V1), cấu hình qua `config('rfq.max_quotation_versions')`; vượt giới hạn thì `counter` trả **`409`**.
2. **BẮT BUỘC:** khi đã đạt số vòng tối đa, bên nhận phiên bản cuối **VẪN được phép `confirm` hoặc `reject`**; chỉ bị chặn `counter` (đề xuất lại).

### 13. Q-S4-12 — Chặn đề xuất lại giống hệt phiên bản ngay trước *(bổ sung 19/12/2026)*

1. Trả **`422`** khi đề xuất lại (`counter`) giống hệt phiên bản ngay trước trên **5 trường thương mại**: `unit_price`, `quantity_kg`, `delivery_terms`, `payment_terms`, `delivery_date`.
2. So sánh sau chuẩn hóa: `trim` chuỗi, chuỗi rỗng `""` coi bằng `null`, so sánh khối lượng bằng `DecimalQuantity` (không dùng float).
3. Trường **`note` KHÔNG tham gia so sánh** (chỉ thay đổi ghi chú mà giữ nguyên 5 trường thương mại vẫn bị chặn `422`).
4. Thông báo lỗi tiếng Việt hướng người dùng sang thao tác **"Chấp nhận"**.

### 14. Q-S4-16 — Endpoint hành động tường minh gắn với một phiên bản báo giá *(bổ sung 19/12/2026)*

1. Sử dụng các endpoint hành động tường minh gắn với một phiên bản cụ thể: `POST /api/v1/quotations/{quotation}/counter` (`S4-04`), `/reject` (`S4-05a`), `/confirm` (`S4-06a`) — thay cho `/responses` chung của SDPS 11.4.
2. Nếu `{quotation}` không còn là phiên bản mới nhất của RFQ thì trả **`409`** với thông báo tiếng Việt (*"đề xuất đã được cập nhật"*).
3. **Phân biệt rõ tên hành động và trạng thái:** hành động `confirm` trên báo giá dẫn tới trạng thái **`accepted`** (chốt thỏa thuận thương lượng) và **tách bạch hoàn toàn** với `POST /api/v1/orders/{order}/confirm` ở Sprint 5.
4. Đồng bộ lại đặc tả giao diện `docs/ui_spec_sprint4_*.md` thực hiện ở một commit `docs(ui-spec)` riêng **trước `S4-07`**, không làm trong `S4-04`.

### 15. Kiến trúc khóa mutex trên `rfqs`, cấm khóa khoảng InnoDB & chiến lược Deadlock (`1213`) *(cập nhật thực chứng 19/12/2026)*

1. **Ba luật khóa bắt buộc (áp dụng từ `S4-04` cho toàn bộ Sprint 4 và các lát sau):**
   - **Luật 1 — Khóa dòng `rfqs` làm mutex trước mọi ghi:** mọi thao tác GHI vào `quotations` hoặc đổi trạng thái `rfqs` PHẢI giữ khóa dòng `rfqs` (`WHERE id = ? ... FOR UPDATE`) TRƯỚC tiên — kể cả lệnh hết hạn tự động ở `S4-05b` (xử lý từng RFQ theo lô ID, khóa dòng `rfqs` rồi mới cập nhật; **cấm** `UPDATE` hàng loạt theo điều kiện trên cả bảng).
   - **Luật 2 — CẤM khóa đọc theo khoảng (gap lock):** `lockForUpdate()` / `sharedLock()` chỉ được dùng với điều kiện bằng (`=`) trên **khóa chính (PK)** hoặc **khóa duy nhất (UK)**; **CẤM** kết hợp `ORDER BY`, `LIMIT` hay điều kiện lọc trên cột thường. Trong `counterQuotation` (và `reject`/`confirm` sau này), bỏ hẳn truy vấn `ORDER BY version_no DESC LIMIT 1 FOR UPDATE`, khóa trực tiếp bản ghi `{quotation}` mục tiêu theo PK (`WHERE id = ? AND rfq_id = ? FOR UPDATE`) và dựa vào bất biến máy trạng thái (chỉ phiên bản mới nhất mới ở `status = 'sent'`), kèm chốt chặn DB `uq_quote_version` (`1062 → 409`).
   - **Luật 3 — Thứ tự khóa toàn cục thống nhất:** **`rfqs` (PK) → `supply_listings` (PK) → `quotations` (chỉ theo PK)** (giữ nguyên thứ tự khóa của `submitInitialQuotation` làm chuẩn; không bao giờ khóa ngược chiều). Trong `counterQuotation`, khóa `supply_listings` theo PK ngay sau `rfqs`, sau đó khóa `{quotation}` mục tiêu theo PK, rồi mới kiểm tra lần lượt thứ tự ưu tiên báo lỗi `(i) → (viii)` (giữ nguyên `(i)..(v)` trước `(vi)..(viii)`).
2. **Bài học thực chứng InnoDB (`supremum` gap lock trên `uq_quote_version`):**
   - Trong đợt kiểm chứng đồng thời thật đầu tiên của `S4-04` trên MySQL `8.0.44` (`sc_lobster`), khi `counterQuotation` dùng `SELECT * FROM quotations WHERE rfq_id = ? ORDER BY version_no DESC LIMIT 1 FOR UPDATE` theo thứ tự `rfqs → quotations → supply_listings`, kịch bản hỗn hợp 3 luồng trên cùng tin đăng phát sinh **17/20 vòng deadlock (`SQLSTATE[40001]`, mã lỗi `1213`)** tại `submitInitialQuotation` (`INSERT INTO quotations`).
   - Tóm tắt `SHOW ENGINE INNODB STATUS` (`LATEST DETECTED DEADLOCK`, `2026-12-19 16:52:56`):
     - `TX (1)` (`counterQuotation`, `rfq_id = 320`): **HOLDS** `lock_mode X` trên index `uq_quote_version` của `quotations` gồm cả **`supremum pseudo-record`** (khóa khoảng cuối bảng `(320, +∞)`) → **WAITING FOR** `lock_mode X` trên `PRIMARY` của `supply_listings.id = 229`.
     - `TX (2)` (`submitInitialQuotation`, `rfq_id = 321`): **HOLDS** `lock_mode X` trên `PRIMARY` của `supply_listings.id = 229` → **WAITING FOR** `lock_mode X insert intention` trên **`supremum`** của `uq_quote_version` để chèn `(rfq_id = 321, version_no = 1)`.
     - InnoDB rollback `TX (2)`. Ngoài vòng khóa với `supply_listings`, truy vấn `ORDER BY ... FOR UPDATE` ở cuối bảng `quotations` còn có thể làm 2 lệnh `counter` trên 2 RFQ khác nhau ở cuối bảng (dù khác tin đăng) tự deadlock nhau trên `supremum`.
   - Sau khi bỏ `ORDER BY ... FOR UPDATE` và thống nhất thứ tự khóa `rfqs (PK) → supply_listings (PK) → quotations (PK)`, chạy lại kiểm chứng đồng thời thật **7 tổ hợp × 30 vòng = 210 vòng** (kể cả hỗn hợp 3 luồng cùng tin đăng và 2 `counter` song song ở cuối bảng cùng/khác tin đăng) đạt **0 deadlock, 0 lỗi 500**, được bảo vệ lâu dài bởi test hợp đồng khóa tự động (`RfqLockContractTest` dùng `DB::listen`).
3. **Chiến lược Deadlock cho `S4-04` (Phương án A):** giữ nguyên chưa thêm retry transaction hay ánh xạ `503` trong `S4-04` để kiểm chứng đồng thời phản ánh trung thực tuyệt đối. Phương án D tiếp tục đặt ở lát riêng `S4-H` sau `S4-06b`.

### 16. Q-S4-4 — Không có endpoint rút (`withdraw`) đề xuất trong MVP *(bổ sung 19/12/2026)*

1. **Không** triển khai endpoint rút đề xuất riêng trong MVP nhằm giữ trọn **nguyên tắc điểm cuối** (`Q-S4-2`, không khôi phục phiên bản `countered` cũ). Trạng thái `withdrawn` đã có sẵn trong schema `quotations.status` và trong MVP chỉ phát sinh khi thương lái hủy RFQ (`POST /api/v1/rfqs/{rfq}/cancel`) lúc phiên bản `sent` đang chờ là của chính thương lái.
2. **Rủi ro được chấp nhận có ý thức:** bên gửi có thể gõ nhầm đơn giá/số lượng và đối tác bấm chấp nhận trước khi kịp xử lý.
3. **Biện pháp giảm nhẹ hai tầng:**
   - **(a) Giao diện `S4-08`/`S4-09`:** hiển thị hộp xác nhận tóm tắt giá trị đề xuất và cảnh báo mềm khi đơn giá lệch lớn so với giá tham khảo / phiên bản liền trước.
   - **(b) Kế hoạch Sprint 5 (`Q3`, điểm mở):** cho phép hủy đơn hàng ở trạng thái `pending_confirmation` không phạt khi chốt `Q3` của Sprint 5.
4. Có thể mở lại quyết định này nếu thực tế vận hành phát sinh nhiều ca gõ nhầm (giá trị `withdrawn` đã có sẵn trong schema).

### 17. Q-S4-15 — Hộ nuôi từ chối RFQ ở trạng thái `sent` & cột lý do tối thiểu *(cập nhật 19/12/2026)*

1. **Cho phép** hộ nuôi chủ `seller_farm` từ chối RFQ khi đang ở trạng thái `sent` (chưa có báo giá V1) qua endpoint tường minh `POST /api/v1/rfqs/{rfq}/reject` với lý do bắt buộc (`5–500` ký tự).
2. **Migration rút gọn (không sửa migration đã commit, đồng bộ `sc_lobster_schema.sql` bằng commit `docs(schema)` riêng):**
   - `rfqs`: thêm đúng 3 cột `closed_by` (`BIGINT UNSIGNED NULL`, FK `fk_rfq_closer → users.id`), `close_reason` (`VARCHAR(500) NULL`), `closed_at` (`DATETIME NULL`) — đặt khi RFQ kết thúc bằng `rejected`, `cancelled` hoặc `expired` (`expired`: `closed_by = NULL` do hệ thống, `S4-05b` dùng lại); **KHÔNG** đặt khi `accepted`.
   - `quotations`: thêm `reject_reason` (`VARCHAR(500) NULL`, nằm trong `LIFECYCLE_MUTABLE_COLUMNS`, ghi đúng 1 lần khi `sent → rejected`). Khi từ chối báo giá (`POST /quotations/{q}/reject`), ghi cùng lý do vào **CẢ** `quotations.reject_reason` và `rfqs.close_reason` trong cùng transaction.
   - API Resource (`RfqSummaryResource`, `RfqDetailResource`) trả `close_reason`, `closed_at`, và `closed_by_side` (`'buyer' | 'seller' | null`, suy ra từ `closed_by`), **KHÔNG** trả `closed_by` (user id).

### 18. Quy tắc phản hồi `RfqDetailResource` cho các endpoint hành động đổi trạng thái RFQ *(bổ sung 19/12/2026)*

1. Từ lát `S4-05a` trở đi, **mọi endpoint hành động làm đổi trạng thái RFQ** — gồm `POST /api/v1/quotations/{quotation}/reject`, `POST /api/v1/rfqs/{rfq}/reject`, `POST /api/v1/rfqs/{rfq}/cancel` (`S4-05a`) và `POST /api/v1/quotations/{quotation}/confirm` (`S4-06a`) — trả **`200 OK`** với **`RfqDetailResource`** (kèm mảng `quotations[]` đã cập nhật) và `message` tiếng Việt.
2. **Hai ngoại lệ đã hoàn thành trước đó** giữ nguyên không đổi: `POST /api/v1/rfqs/{rfq}/quotations` (V1, `S4-03b`) và `POST /api/v1/quotations/{quotation}/counter` (`S4-04`) trả `QuotationResource` (`201 Created`); giao diện sẽ tải lại chi tiết RFQ sau hai thao tác này.

### 19. Cập nhật Q-S4-13 — Kéo sớm giám sát RFQ/báo giá chỉ đọc của Admin (`S4-A1`, `S4-A2`) *(bổ sung 20/12/2026 — ghi đè phần dời sang S6-03 ở §7)*

Chủ dự án chốt **Admin được giám sát việc trao đổi RFQ/báo giá theo chế độ CHỈ ĐỌC (FR51)** và **kéo lên sớm** bằng 2 lát mới:
- **`S4-A1` (API Admin đọc RFQ và báo giá):** thực hiện **NGAY SAU `S4-H`**.
- **`S4-A2` (Giao diện Admin `/admin/giao-dich`, tab "Yêu cầu báo giá", chỉ đọc):** thực hiện **NGAY SAU `S2-14b`** (cần `AdminWorkspaceLayout`). `S6-03` và `S6-07` sau này **chỉ mở rộng thêm tab Đơn hàng**, không làm lại phần RFQ.

Các quy tắc bắt buộc cho `S4-A1` / `S4-A2`:
1. **Quyền & chỉ đọc tuyệt đối:** chỉ `ADMIN` (middleware role); `TRADER`, `FARMER`, `CUSTOMER` nhận `403`, khách nhận `401`. Không có bất kỳ endpoint ghi nào cho Admin; bổ sung test hồi quy khẳng định `ADMIN` gọi `counter`/`confirm`/`reject`/`cancel`/`submit quotation` vẫn nhận `403`.
2. **Endpoint đọc & Resource riêng:**
   - Danh sách RFQ: phân trang mặc định `20`, tối đa `100`; lọc theo `status`, khoảng ngày, tìm theo mã `code`; sắp xếp mới cập nhật trước (`updated_at DESC, id DESC`).
   - Chi tiết RFQ: toàn bộ phiên bản báo giá theo `version_no`, giá, số lượng, điều kiện giao nhận, điều kiện thanh toán, ngày giao, ghi chú, lý do từ chối/hủy, hạn, `display_status`/`is_expired`, dòng thời gian suy từ dữ liệu và `audit_logs`, khối `agreement` nếu đã chốt.
   - Dùng **Resource RIÊNG cho Admin** (không tái dùng Resource của hai bên `TRADER`/`FARMER`).
3. **Riêng tư & hiệu năng:** **KHÔNG** trả SĐT, email, địa chỉ, tọa độ bè, `closed_by`/user id nội bộ; chỉ trả tên hiển thị của hai bên (tên hộ nuôi; tên thương lái theo hồ sơ). Eager-load đầy đủ (`Model::preventLazyLoading`), kiểm `EXPLAIN` truy vấn danh sách; nếu thiếu chỉ mục cho lọc theo trạng thái và ngày trên toàn bảng thì đề xuất **migration mới** (`idx_rfq_admin (status, created_at)`), không sửa migration đã commit.
4. **Audit & Rate limit:** khi Admin mở **CHI TIẾT** một RFQ, ghi 1 bản ghi `audit_logs` đặt tên theo mẫu `farm.verification.document.view` (ví dụ `rfq.admin.view`), chỉ lưu `rfq_id` và `admin_id`, **KHÔNG** lưu nội dung trao đổi, thực hiện trong cùng giao dịch hoặc ngay trong request. Xem **DANH SÁCH** không ghi audit. Áp dụng rate limit cho các endpoint đọc.
5. **Minh bạch với người dùng (áp dụng ở giao diện `S4-07`, `S4-08`, `S4-09`):** bổ sung dòng nhắc bên dưới các ô ghi chú ở RFQ và báo giá (tập trung ở file nội dung/copy): *"Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại."* Ghi nhận vào `docs/DECISIONS_TO_REVIEW.md` hạng mục cần điều khoản sử dụng và chính sách bảo mật do chủ dự án soạn và nhờ pháp lý soát trước khi mở thật.
6. **Giao diện Admin (`S4-A2`):** lối vào "Giám sát giao dịch" trên thanh bên Admin (`/admin/giao-dich`), bảng Desktop, thẻ Mobile, bộ lọc, đủ 4 trạng thái, chi tiết dạng dòng thời gian các phiên bản (bên gửi, giá, số lượng, điều kiện, ghi chú, trạng thái, thời điểm), nhãn "Chỉ xem" rõ ràng, **KHÔNG** có nút ghi nào; tuân thủ `CONVENTIONS.md` mục 6 (Impeccable, UI/UX Pro Max, 360/768/1280px).
7. **Kiểm thử bắt buộc (`S4-A1`):** ma trận quyền (`401`/`403`), không lộ liên hệ, audit chỉ ghi khi xem chi tiết (không ghi khi xem danh sách), lọc và phân trang, chi tiết đủ mọi phiên bản kể cả RFQ đã `expired`/`cancelled`/`accepted`, Admin xem tất cả (không áp IDOR 404 như người dùng thường; người dùng thường gọi API hai bên vẫn giữ `404`), và toàn bộ test Sprint 4 cũ giữ xanh.

### 20. Q-S4-7 — Hiển thị thông tin liên hệ đối tác sau thỏa thuận & audit truy cập (`S4-06b`) *(chốt 20/12/2026 theo `AUTORUN_PROMPT.md`)*

1. **Phạm vi dữ liệu (BR23):** chỉ sau khi `rfqs.status = 'accepted'`, **CHỈ HAI BÊN** trong thỏa thuận (`TRADER` chủ RFQ và `FARMER` chủ `seller_farm`) mới được xem **họ tên** và **số điện thoại** của đối tác:
   - `TRADER` (bên mua) thấy: `full_name` (người đại diện hộ nuôi / chủ hộ), `farm_name`, `phone` (SĐT hộ nuôi).
   - `FARMER` (bên bán) thấy: `full_name` (họ tên thương lái), `business_name`, `phone` (SĐT thương lái).
   - **TUYỆT ĐỐI KHÔNG** trả `email`, **KHÔNG** trả `address`, **KHÔNG** trả tọa độ bè (`latitude`/`longitude`), không trả tài liệu xác minh hay trường nội bộ.
2. **Thiết kế endpoint tách biệt `GET /api/v1/rfqs/{rfq}/contact`:**
   - **Bối cảnh & lý do:** yêu cầu *"mỗi lần xem thông tin liên hệ ghi một bản ghi audit (KHÔNG lưu số điện thoại trong audit)"*; đồng thời `GET /api/v1/rfqs/{rfq}` và `POST /api/v1/quotations/{q}/confirm` đã có test khẳng định không nhúng SĐT (tránh ghi tràn audit mỗi lần tải lại trang chi tiết hoặc lộ SĐT ngoài ý muốn).
   - **Quyền & mã lỗi:** `auth:sanctum`, `active`, `role:TRADER,FARMER`, `throttle:rfq-read`. `CUSTOMER`/`ADMIN`/tài khoản khóa → `403`; khách → `401`; người ngoài cuộc / ID sai / không tồn tại → `404` thống nhất (`Q-S4-8`); RFQ chưa ở `accepted` (`new`/`sent`/`responding`/`quoted`/`rejected`/`expired`/`cancelled`) → `409` (`rfq.contact_requires_accepted`).
   - **Audit bắt buộc:** mỗi lần xem thành công ghi 1 bản ghi `audit_logs` với `action = 'rfq.contact.view'`, `entity_type = 'rfq'`, `entity_id = rfq.id`, `actor_user_id = user.id`, `new_values = ['viewer_side' => 'buyer'|'seller', 'target_side' => 'seller'|'buyer']`, **KHÔNG** lưu số điện thoại hay thông tin cá nhân khác; nếu ghi audit lỗi thì không trả thông tin liên hệ.
   - `RfqDetailResource` giữ nguyên không chứa SĐT, bổ sung cờ boolean `can_view_contact` (`true` khi `status === accepted`, `false` ngược lại) để UI `S4-09` biết khi nào hiển thị nút *"Xem thông tin liên hệ đối tác"*.
3. **Phương án đã loại:** nhúng thẳng `contact.phone` vào `GET /api/v1/rfqs/{rfq}` — bị loại vì gây ghi audit sai mục đích mỗi lần reload/poll trang chi tiết, làm lộ SĐT ngay cả khi người dùng chỉ xem lịch sử đàm phán, và phá vỡ kiểm thử bảo mật hiện có của `S4-02b`/`S4-06a`.
4. **Mức rủi ro & đảo ngược:** Thấp; có thể thêm tùy chọn hoặc đổi cấu trúc response ở `S4-09` mà không đụng schema.

### 21. Câu hỏi mở Sprint 5 — Thỏa thuận `accepted` nhưng hết hàng khi tạo đơn *(chốt mặc định 20/12/2026 theo `AUTORUN_PROMPT.md`)*

- **Quyết định:** Khi `S5-01` tạo đơn từ thỏa thuận `accepted` mà kiểm tra dưới khóa thấy `available_quantity_kg < agreed_quantity_kg`, API tạo đơn trả **`409`** nêu rõ khối lượng còn lại hiện tại; thỏa thuận (`rfqs.status = 'accepted'`) **GIỮ NGUYÊN** trạng thái `accepted` (không tự đổi sang `cancelled`/`rejected`); hai bên đàm phán lại bằng một **RFQ mới** (đã được phép theo `S4-01b` vì `accepted` không chặn RFQ mới).
- **Mức rủi ro:** **Cao** (trải nghiệm người dùng khi hai thỏa thuận tranh cùng lô hàng vì không giữ chỗ ở `Q1`; đã ghi vào `docs/DECISIONS_TO_REVIEW.md` để chủ dự án rà soát lại sau phiên tự chạy).
- **Cách đảo ngược:** có thể bổ sung trạng thái hủy thỏa thuận hoặc cơ chế giữ chỗ có thời hạn ở phiên bản sau bằng migration mới mà không phá dữ liệu hiện có.

## Phương án đã loại (Rejected Alternatives)

1. **Trừ tồn kho (giữ chỗ) ngay khi chấp nhận thỏa thuận:** thương lượng nhiều vòng và thỏa thuận chưa thành đơn sẽ khóa hàng, cần thêm cơ chế nhả chỗ và xử lý hết hạn; trái quyết định trừ khi tạo đơn.
2. **Không kiểm tra tồn kho lúc chấp nhận (để đến lúc tạo đơn mới biết):** có thể ghi nhận thỏa thuận cho lượng hàng không thể bán; người dùng chỉ phát hiện ở bước sau. Giữ kiểm tra nhưng không trừ.
3. **Bắt cả hai bên xác nhận lại sau khi chấp nhận / cho bên gửi tự chấp nhận:** xác nhận lần hai là thừa vì bên gửi đã chủ động đề xuất đúng bộ điều kiện đó; cho tự chấp nhận thì không còn "hai bên" (BR09).
4. **Chống RFQ trùng chỉ ở giao diện, hoặc chỉ bằng `UNIQUE` DB:** giao diện không bảo vệ được API; chỉ DB thì trả lỗi 500/không thân thiện. Chọn service (409 tiếng Việt) cộng chốt chặn DB.
5. **Chặn RFQ mới cả khi RFQ cũ đã `accepted`/kết thúc:** thương lái không thể mua tiếp từ cùng tin đăng sau khi giao dịch cũ đã xong.
6. **Trả 403 cho người ngoài cuộc (như bè nuôi):** lộ sự tồn tại của RFQ/báo giá/đơn; mã `id` tuần tự nên dễ dò. Giữ 403 cho sai vai trò.
7. **Một cột lý do dùng chung hoặc chỉ ghi lý do vào `audit_logs`:** đối tác không xem được lý do trên giao diện (trái spec `S4-09`), và nhật ký kiểm toán không nên chứa văn bản tự do có thể chứa thông tin cá nhân.
8. **Thêm nhiều cột lý do/ghi chú cho `rfqs` và `quotations` ngay bây giờ (`response_note`, `closed_note`):** vượt phạm vi spec; trái YAGNI.
9. **Trigger DB hoặc `UNIQUE` thường trên (`buyer_id`, `listing_id`) để chống trùng:** `UNIQUE` thường cấm luôn việc gửi lại sau khi RFQ cũ đã kết thúc; trigger khó kiểm thử và bảo trì. Cột sinh biểu diễn đúng điều kiện "đang hoạt động".
10. **Cột sinh cho "một báo giá chờ mỗi RFQ":** ngoài phạm vi chủ dự án duyệt; đã có khóa hàng và `uq_quote_version`.
11. **Cho Admin đọc toàn bộ RFQ ngay trong `S4-02a`/`S4-02b` không ghi audit:** trộn phạm vi giám sát quản trị (`S6-03`) vào luồng giao dịch B2B và có thể phải sửa lại hành vi audit khi chốt chính sách giám sát dữ liệu thương mại ở Sprint 6.
12. **Chặn cứng `counter`/`confirm` khi tin đăng ở `pending_review`/`sold_out`/`rejected`:** chỉ cần hộ nuôi sửa ảnh hoặc nội dung tin đăng (tự chuyển `pending_review`) là toàn bộ thương lượng đang diễn ra bị đóng băng; thay vào đó chỉ chặn `hidden`/`closed`/xóa mềm và bảo vệ số lượng bằng `Q-S4-6` + `Q1(a)`.
13. **Cho phép báo giá vượt `available_quantity_kg` hiện tại:** hộ nuôi không nên cam kết bán vượt lượng hàng đang có trên tin đăng; chặn `422` sớm ngay khi gửi báo giá giúp hai bên thấy rõ lượng còn lại.
14. **Cắt trần `quotations.valid_until = min(now + 3 ngày, rfqs.expires_at)`:** nếu hộ nuôi gửi V1 vào cuối ngày thứ 7, thương lái gần như không còn thời gian phản hồi và các vòng thương lượng bị cắt ngang giữa chừng.
15. **Cho thương lượng không giới hạn vòng hoặc chặn luôn `confirm`/`reject` ở vòng cuối:** không giới hạn dễ làm phình bảng/kéo dài vô hạn; chặn `confirm`/`reject` ở vòng cuối sẽ khóa chết RFQ không thể chốt.
16. **Đưa `note` vào phép so sánh chống đề xuất lại giống hệt:** cho phép lách luật bằng cách đổi 1 dấu chấm trong ghi chú mà không đổi bất kỳ điều kiện thương mại nào.
17. **Gộp toàn bộ phản hồi vào `POST /quotations/{id}/responses` (SDPS 11.4):** trái quy ước hành động tường minh (`CONVENTIONS.md` mục 2.4) và dễ nhầm phân quyền/validation giữa `counter`, `reject` và `confirm`.

## Hệ quả (Consequences)

- **Tích cực:** quy tắc thỏa thuận rõ và kiểm chứng được; ngăn spam RFQ và thỏa thuận kép ở cả tầng ứng dụng lẫn DB; dữ liệu giao dịch giữa hai bên không bị dò theo `id`; thay đổi schema nhỏ, có kiểm thử vi phạm và được ghi vào file schema.
- **Đánh đổi / lưu ý:**
  - `S4-01b` không còn "không migration" như kế hoạch ban đầu: có thêm một migration (cột sinh + `UNIQUE`). Trước khi chạy migration trên DB dev phải kiểm tra không có RFQ hoạt động trùng cặp (nếu có sẽ làm migration lỗi).
  - Schema có thêm 3 chi tiết so với `sc_lobster_schema.sql` hiện tại (cột sinh `rfqs`, cột sinh `quotations`, `quotations.reject_reason`) — mỗi chi tiết phải đồng bộ file schema bằng commit riêng; migration đã commit không bị sửa.
  - Không giữ chỗ hàng nên hai thỏa thuận ở hai RFQ khác nhau có thể cùng "ăn" một lượng hàng còn lại; `S5-01` phải kiểm tra lại dưới khóa và báo 409 cho thỏa thuận đến sau.
  - Quy tắc 404 áp dụng cho RFQ/báo giá/đơn nhưng không áp dụng cho bè nuôi: hai kiểu phản hồi cùng tồn tại trong hệ thống; phải ghi rõ trong tài liệu API từng nhóm endpoint.
  - Cấu hình `max_quotation_versions` (Q-S4-3) dời khỏi `S4-03a` sang `S4-04` vì chưa được chốt.

## Điểm mở và lát đang chờ

**Điểm mở của quyết định đã chốt:**

| Điểm mở | Khi nào chốt | Ảnh hưởng |
|---|---|---|
| Q1(b): hoàn lại `available_quantity_kg` khi đơn bị hủy ở trạng thái trước `delivered` (thời điểm hoàn, xử lý trạng thái tin đăng `sold_out → open`, ai được hủy ở trạng thái nào, hoàn khi hủy một phần) | Lập kế hoạch Sprint 5 | `S5-01`, `S5-02`; **không chặn Sprint 4** |
| Q-S4-13 (audit đọc — phần RFQ đã chốt ở §19; còn phần đơn hàng) | **RFQ đã chốt (20/12/2026):** ghi `rfq.admin.view` khi xem chi tiết, không ghi khi xem danh sách (`S4-A1`). Phần đọc **đơn hàng** chốt khi triển khai `S6-03` | `S4-A1` (đã chốt), `S6-03` (đơn hàng) |
| Q3 (Sprint 5 — giảm nhẹ `Q-S4-4`): cho phép hủy đơn ở trạng thái `pending_confirmation` không phạt (giảm nhẹ rủi ro gõ nhầm giá khi thương lượng) | Lập kế hoạch Sprint 5 | `S5-01`, `S5-02`; **không chặn Sprint 4** |
| **Câu hỏi mở Sprint 5 (hệ quả `Q1` không giữ chỗ hàng):** *(Đã chốt mặc định ở §21 theo `AUTORUN_PROMPT.md` — rủi ro Cao)* tạo đơn thiếu hàng trả `409` nêu rõ lượng còn lại, giữ `accepted`, hai bên tạo RFQ mới | Đã chốt mặc định (§21), chủ dự án rà soát sau | `S5-01` |

**Việc đã hẹn:**

| Lát / hạng mục | Nội dung đã chốt | Thời điểm thực hiện |
|---|---|---|
| `S4-H`: củng cố đồng thời | Áp dụng **Phương án D** xử lý deadlock MySQL (`1213`/`40001`): `DB::transaction` với tham số `attempts` thử lại + ánh xạ `503` JSON tiếng Việt khi kiệt số lần thử lại + ghi log cảnh báo mỗi lần thử lại + bảo đảm mọi tác dụng phụ ngoài DB chạy sau commit. **Đồng thời rà soát và xử lý 5 điểm `lockForUpdate()` không phải PK / có nguy cơ gap lock đã phát hiện trong đợt rà soát `S4-04`:** (1) `RaftService.php:143–148` (`supply_listings` theo `raft_id`+`status`+`ORDER BY id` — Trung bình–Cao), (2) `SupplyImageService.php:43–48` (`supply_images` theo `listing_id`+`ORDER BY` — Trung bình, `supremum` gap lock), (3) `SupplyImageService.php:217–222` (`supply_images` `ORDER BY ... LIMIT 1 FOR UPDATE` — Thấp–Trung bình), (4) `FarmService.php:54–57` (`farms.owner_user_id` UK chưa tồn tại gây gap lock — Trung bình), (5) `VerificationService.php:87–90` (`farms.owner_user_id` UK khi thiếu hộ — Thấp) & kiểm tra thứ tự khóa `verification_requests` ↔ `farms` ở dòng `215–227`/`270–282` | **SAU `S4-06b`**, trước khi triển khai production |

**Câu hỏi chưa trả lời (chủ dự án sẽ trả lời trước khi lát bị chặn bắt đầu):**

| Câu hỏi | Lát đang chờ |
|---|---|
| Q13: môi trường triển khai và cron/scheduler | `R-04` (triển khai thực tế) |
| Q-S4-14: điểm móc thông báo (đề xuất: không tạo event trong Sprint 4) | `S6-06` |

**Lát không còn chờ quyết định:** `S4-01b` *(Xong)*, `S4-02a` *(Xong)*, `S4-02b` *(Xong)*, `S4-03a` *(Xong)*, `S4-03b` *(Xong)*, `S4-04` *(Xong)*, `S4-05a` *(Xong)*, `S4-05b` *(Xong)*, `S4-06a` *(Xong)*, `S4-06b` *(Q-S4-7 đã chốt ở §20)*, `S4-H`, `S4-A1`, `S4-A2`.
