# ADR-0007: Đơn hàng, Cân thực tế, Đối soát Hai bên và Thanh toán Ngoại tuyến (Sprint 5)

**Ngày:** 20/12/2026  
**Trạng thái:** Chấp thuận *(các điểm mở `Q3`, `Q14` được tự chốt theo ủy quyền tại `docs/AUTORUN_PROMPT.md` §3 và ghi vào `docs/DECISIONS_TO_REVIEW.md` để chủ dự án rà soát)*  
**Liên quan:** `US19`–`US22`, `FR33`–`FR41`, `BR14`–`BR22`, `BR26`, `BR27`, `NFR12`, `NFR14`, `AC11`–`AC15`, `ADR-0006`

---

## 1. Bối cảnh

Sau khi hai bên chốt thỏa thuận thương lượng (`rfqs.status = 'accepted'`) ở Sprint 4, Sprint 5 chuyển thỏa thuận thành đơn hàng (`orders`), theo dõi tiến độ giao nhận, ghi nhận cân thực tế & giá cuối (`order_settlements`), đối soát xác nhận hai bên (`settlement_confirmations`), khai báo & xác nhận thanh toán ngoại tuyến (`order_payments`) và lưu dòng thời gian lịch sử bất biến (`order_events`).

## 2. Các quyết định kiến trúc

### 2.1. `Q1` — Thời điểm trừ và hoàn tồn kho `supply_listings.available_quantity_kg` (Đã chốt)
- **Khi tạo đơn (`S5-01`):** trừ `agreed_quantity_kg` khỏi `supply_listings.available_quantity_kg` trong `DB::transaction` (qua `TransactionRunner`) dưới khóa PK `supply_listings` bằng `bcmath` (`DecimalQuantity`, tuyệt đối không dùng `float`). Nếu `available_quantity_kg == 0.000` sau khi trừ, tự động chuyển `supply_listings.status` từ `open` sang `sold_out`.
- **Khi hết hàng lúc tạo đơn (hệ quả `Q1`, `ADR-0006` §21):** nếu `available_quantity_kg < quotation.quantity_kg`, trả **`409 Conflict`** kèm lượng còn lại, **giữ nguyên** RFQ ở trạng thái `accepted`, không tạo đơn. Hai bên tạo RFQ mới để đàm phán lại.
- **Khi hủy đơn trước `delivered` (`S5-02`):** hoàn lại `agreed_quantity_kg` vào `supply_listings.available_quantity_kg` (giới hạn trần `expected_quantity_kg` nếu cần hoặc cộng đúng `agreed_quantity_kg` — quy tắc: cộng đúng `agreed_quantity_kg` đã trừ; nếu tin đang ở `sold_out` và chưa bị xóa mềm thì tự động mở lại `open`; không đụng tin đang `closed`/`hidden`/`pending_review`/`rejected`).

### 2.2. `Q3` — Ngữ nghĩa trạng thái `pending_confirmation` và máy trạng thái `orders.order_status`
- **Phương án chọn:** Giữ nguyên `pending_confirmation` là trạng thái khởi tạo khi tạo đơn (khớp `sc_lobster_schema.sql` và Phụ lục B5 SDPS).
- **Quyền tạo đơn (`POST /api/v1/orders`):** Cả `TRADER` (chủ RFQ) lẫn `FARMER` (chủ hộ của RFQ) đều có thể khởi tạo đơn từ RFQ `accepted` (`UNIQUE uq_orders_quotation` bảo đảm 1 thỏa thuận chỉ sinh tối đa 1 đơn, `BR14`).
- **Quyền chuyển trạng thái (`S5-02`):**
  - `pending_confirmation → confirmed`: `FARMER` (xác nhận lịch thu hoạch/giao nhận).
  - `confirmed → in_progress`: `FARMER` (bắt đầu thu hoạch / vận chuyển).
  - `in_progress → delivered`: `FARMER` hoặc `TRADER` (xác nhận đã giao nhận hàng tại điểm hẹn).
  - `delivered → completed`: `FARMER` hoặc `TRADER`, **bắt buộc** `settlement_status === 'confirmed'` (`BR22`); **không** chặn bởi `payment_status` để bảo toàn tính độc lập của 3 trục trạng thái (`BR20`, `AC15`).
  - `pending_confirmation | confirmed | in_progress → cancelled`: `TRADER` hoặc `FARMER` (bắt buộc `reason` 5–500 ký tự). Ở `pending_confirmation`, hủy không phạt (giảm nhẹ rủi ro `Q-S4-4` tại `ADR-0006` §17). Sau khi `delivered` hoặc `completed` thì cấm hủy (`409`).
- **Phương án đã loại:** Bỏ hẳn `pending_confirmation` để đơn vào thẳng `confirmed` — loại vì mâu thuẫn schema mặc định và làm mất bước hủy không phạt cho `Q-S4-4`.

### 2.3. `Q14` — Đối soát 1 dòng / đơn, cột sinh `final_amount`, tăng `revision_no` và lưu vết `order_events.payload`
- **1 dòng `order_settlements` / đơn (`UNIQUE uq_settle_order`):** Khớp 100% `sc_lobster_schema.sql`.
- **Cột sinh bắt buộc ở MySQL (`BR17`, `AC13`):**
  `final_amount DECIMAL(17,0) GENERATED ALWAYS AS (ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount) STORED`
  - `adjustment_amount` có thể âm, 0 hoặc dương; tầng nghiệp vụ kiểm tra `VndMoney::calculateRoundedTotal(actual_weight_kg, final_unit_price) + adjustment_amount >= 0` để tổng đơn không bao giờ âm.
- **Sửa sau khi đã có xác nhận (`BR26`):**
  - Cho phép ghi nhận/cập nhật số liệu cân thực tế khi đơn ở `in_progress`, `delivered`, hoặc `completed`.
  - Lần ghi đầu tiên tạo `revision_no = 1`, chuyển `orders.settlement_status = 'pending_confirmation'`.
  - Mọi lần sửa sau khi đã có ít nhất 1 xác nhận/bất đồng ở `revision_no` hiện tại (hoặc `settlement_status` đang là `confirmed`/`disputed`) **bắt buộc** có `adjustment_note` (5–500 ký tự), tự động tăng `revision_no += 1`, đặt lại `orders.settlement_status = 'pending_confirmation'`, yêu cầu **cả 2 bên xác nhận lại** trên `revision_no` mới (`BR22`, `BR26`), và lưu bản chụp đầy đủ `old` + `new` + `revision_no` trong `order_events.payload` (`dimension = 'settlement'`).
  - Endpoint `GET /api/v1/orders/{order}/settlement/revisions` dựng danh sách phiên bản từ `order_events` + `settlement_confirmations` (không tạo thêm bảng dư thừa).

### 2.4. Thanh toán ngoại tuyến 100% & tính độc lập `payment_status` (`BR18`–`BR21`, `BR27`, `AC14`, `AC15`)
- `order_payments.method` chỉ nhận 3 giá trị khớp CHECK schema: `cash | bank_transfer | other`.
- Tuyệt đối không có trường số thẻ, CVV, số tài khoản ngân hàng hay cổng thanh toán online.
- Bên khai báo (`TRADER` hoặc `FARMER`) tạo bản ghi `status = 'declared'`. **Chỉ đối tác (`declared_by !== actor.id`)** được gọi `confirm` hoặc `dispute` (tự xác nhận/tự báo tranh chấp trả `409`).
- Công thức tính lại `orders.payment_status` sau mỗi thao tác thanh toán hoặc khi `final_amount` thay đổi:
  - Gọi `targetTotal = settlement.final_amount` (nếu đã có đối soát khác null) ngược lại `VndMoney::calculateRoundedTotal(agreed_quantity_kg, agreed_unit_price)`.
  - Nếu tồn tại bất kỳ thanh toán `status = 'disputed'` → `payment_status = 'disputed'`.
  - Ngược lại tính `confirmedSum = SUM(amount WHERE status = 'confirmed')`:
    - `confirmedSum === 0` → `'unpaid'`
    - `0 < confirmedSum < targetTotal` → `'partial'`
    - `confirmedSum >= targetTotal` → `'paid'`

### 2.5. Quy tắc chống IDOR 404 & Quy tắc khóa hàng toàn cục (kế thừa `ADR-0006` §9, §15)
- Người ngoài cuộc cùng vai trò `TRADER`/`FARMER` hoặc ID sai định dạng → **`404`** JSON tiếng Việt thống nhất; vai trò sai (`CUSTOMER`/`ADMIN`) → **`403`** ở middleware.
- **Luật khóa PK-only toàn cục (100% `WHERE id = ? FOR UPDATE`, cấm khóa khoảng):**
  1. Tạo đơn (`S5-01`): `rfqs` PK → `supply_listings` PK → `quotations` PK → chèn `orders` (`uq_orders_quotation` `1062 → 409`) & `order_events`.
  2. Chuyển trạng thái / hủy đơn (`S5-02`): `orders` PK → (chỉ khi hủy trước `delivered`) `supply_listings` PK.
  3. Đối soát (`S5-03`, `S5-04`): `orders` PK → `order_settlements` PK (nếu đã tồn tại).
  4. Thanh toán (`S5-05`): `orders` PK → `order_payments` PK (nếu confirm/dispute).
- Tất cả giao dịch ghi đều đi qua `TransactionRunner` (retry deadlock thoáng qua, kiệt retry → `503` JSON tiếng Việt) và tăng `orders.row_version` mỗi khi `orders` thay đổi.
