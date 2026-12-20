# B2B Order, Settlement & Offline Payment API Contract (Sprint 5 — S5-01..S5-06)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

## Quy tắc chung (`ADR-0007`)
- Chỉ hai bên giao dịch (`TRADER` chủ đơn và `FARMER` chủ hộ của đơn, tài khoản `active`) được truy cập; `CUSTOMER`/`ADMIN` nhận `403`; người ngoài cuộc cùng vai trò hoặc ID sai định dạng nhận `404` JSON tiếng Việt thống nhất (`ADR-0006` §9).
- 3 trục trạng thái luôn độc lập (`BR20`): `order_status`, `payment_status`, `settlement_status`.
- Mọi tính toán khối lượng (`DECIMAL(12,3)`) dùng `DecimalQuantity` (`bcmath` scale 3), mọi tính tiền VNĐ dùng `VndMoney` (`bcmath`, không dùng `float`).
- Thanh toán hoàn toàn ngoại tuyến (`cash | bank_transfer | other`), tuyệt đối không có số thẻ/CVV/số tài khoản (`BR18`, `BR19`, `BR27`).
- Mọi giao dịch ghi đều đi qua `TransactionRunner` (retry deadlock thoáng qua → kiệt retry trả `503` JSON tiếng Việt) và khóa PK-only (`ADR-0006` §15, `ADR-0007` §2.5).

## `S5-01` — `POST /api/v1/orders` (Tạo đơn hàng từ thỏa thuận `accepted`)
- **Quyền:** `TRADER` (chủ RFQ) hoặc `FARMER` (chủ hộ của RFQ), `throttle:order-write`.
- **Body:** `{ "rfq_id": 123 }`
- **Hành vi:**
  - Khóa PK `rfqs` → `supply_listings` → `quotations`.
  - Chụp nguyên trạng điều kiện thỏa thuận (`BR15`), 1 thỏa thuận chỉ sinh tối đa 1 đơn (`uq_orders_quotation` → `409`).
  - Trừ `agreed_quantity_kg` khỏi `supply_listings.available_quantity_kg` (`Q1`); nếu còn `0.000` chuyển tin `open` → `sold_out`.
  - Nếu tồn kho không đủ → `409` nêu lượng còn lại, giữ nguyên RFQ ở `accepted` (`ADR-0006` §21).
  - Trạng thái khởi tạo: `order_status = pending_confirmation`, `payment_status = unpaid`, `settlement_status = not_started`, `row_version = 1`.
  - Ghi đồng thời `order_events` (`order.created`) và `audit_logs` (`order.create`).
- **Response `201 Created`:** `{ "message": "...", "data": OrderResource }`

## `S5-02` — Danh sách, Chi tiết & Chuyển trạng thái Đơn hàng
- `GET /api/v1/orders` (`TRADER`/`FARMER`, `throttle:order-read`): lọc độc lập `order_status`, `payment_status`, `settlement_status`, phân trang `per_page 1..100` (mặc định 20), sắp xếp `created_at DESC, id DESC`, eager-load chống N+1.
- `GET /api/v1/orders/{order}` (`TRADER`/`FARMER`, `throttle:order-read`): người ngoài cuộc/ID sai trả `404` JSON tiếng Việt.
- `POST /api/v1/orders/{order}/confirm` (`FARMER`): `pending_confirmation → confirmed`.
- `POST /api/v1/orders/{order}/start` (`FARMER`): `confirmed → in_progress`.
- `POST /api/v1/orders/{order}/deliver` (`TRADER`/`FARMER`): `in_progress → delivered`.
- `POST /api/v1/orders/{order}/complete` (`TRADER`/`FARMER`): `delivered → completed` (bắt buộc `settlement_status = confirmed` theo `BR22`, độc lập với `payment_status` theo `BR20`).
- `POST /api/v1/orders/{order}/cancel` (`TRADER`/`FARMER`, bắt buộc `reason` 5–500 ký tự): hủy ở `pending_confirmation`/`confirmed`/`in_progress` (hủy ở `pending_confirmation` không phạt), khóa PK `orders` → `supply_listings`, hoàn lại `agreed_quantity_kg` vào `available_quantity_kg` và tự mở lại `sold_out → open` nếu tin chưa bị xóa mềm. Sau `delivered` trả `409`.
- Bổ sung trường tùy chọn `order_id` vào `RfqDetailResource` để giao diện RFQ liên kết trực tiếp tới đơn hàng đã tạo.
