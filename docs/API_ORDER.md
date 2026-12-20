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

## `S5-03` — Cân thực tế & Đối soát (`order_settlements`)
- `GET /api/v1/orders/{order}/settlement` (`TRADER`/`FARMER`, `throttle:order-read`): trả số liệu đối soát hiện tại (hoặc `null` nếu chưa ghi).
- `PUT /api/v1/orders/{order}/settlement` (`TRADER`/`FARMER`, `throttle:order-write`):
  - Chỉ cho phép khi `order_status` thuộc `in_progress`, `delivered`, `completed` (ngoài ra `409`).
  - Body: `actual_weight_kg` (`DECIMAL(12,3) > 0`), `final_unit_price` (nguyên `> 0`), `adjustment_amount` (nguyên, có thể âm/0/dương), `adjustment_note` (tùy chọn ≤ 500; bắt buộc 5–500 khi sửa sau khi đã có xác nhận/bất đồng), `weighed_at` (tùy chọn).
  - Cột `final_amount = ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount` là cột sinh `STORED GENERATED` ở MySQL (`BR17`, `AC13`); chặn `422` nếu `final_amount < 0`.
  - Lưu snapshot `old/new` đầy đủ trong `order_events.payload` (`dimension = settlement`) và ghi `audit_logs` (`order.settlement.record`).

## `S5-04` — Đối soát Xác nhận Hai bên & Lịch sử Phiên bản (`settlement_confirmations`)
- `POST /api/v1/orders/{order}/settlement/confirm` (`TRADER`/`FARMER`, `note` tùy chọn ≤ 500): ghi bản ghi `settlement_confirmations` bất biến (`UNIQUE (settlement_id, revision_no, party)`). Khi **cả 2 bên** (`buyer` & `seller`) cùng `confirmed` trên cùng `revision_no`, `orders.settlement_status` tự chuyển sang `confirmed` (`BR22`).
- `POST /api/v1/orders/{order}/settlement/dispute` (`TRADER`/`FARMER`, bắt buộc `note` 5–500): đặt `orders.settlement_status = disputed` tới khi cập nhật lại số liệu.
- Sửa số liệu sau khi đã có xác nhận/bất đồng ở `revision_no` hiện tại bắt buộc có `adjustment_note` 5–500 ký tự, tự tăng `revision_no += 1`, đặt lại `settlement_status = pending_confirmation` và yêu cầu cả 2 bên xác nhận lại (`BR26`, `Q14`).
- `GET /api/v1/orders/{order}/settlement/revisions`: dựng danh sách toàn bộ phiên bản đối soát kèm snapshot và xác nhận 2 bên từ `order_events.payload` & `settlement_confirmations`.

## `S5-05` — Thanh toán Ngoại tuyến (`order_payments`, BR18–BR21, BR27)
- `GET /api/v1/orders/{order}/payments`: danh sách khai báo thanh toán + khối `summary` (`target_total_vnd`, `confirmed_total_vnd`, `remaining_vnd`, `payment_status`).
- `POST /api/v1/orders/{order}/payments`: khai báo thanh toán ngoại tuyến (`method` chỉ nhận `cash | bank_transfer | other`, `amount` nguyên `> 0`, `paid_at` tùy chọn, `note` ≤ 500; không có trường số thẻ/CVV/số tài khoản). Chặn `409` trên đơn `cancelled`.
- `POST /api/v1/orders/{order}/payments/{payment}/confirm` & `POST /api/v1/orders/{order}/payments/{payment}/dispute` (bắt buộc `note` 5–500): chỉ đối tác (`declared_by !== actor.id`) được phản hồi; tự xác nhận hoặc xác nhận lại trả `409`.
- Tự động tính lại `orders.payment_status` độc lập với `order_status` và `settlement_status` (kể cả khi `order_settlements.final_amount` thay đổi).

## `S5-06` — Dòng thời gian Lịch sử Giao dịch Hợp nhất (`order_events`, FR41, NFR14)
- `GET /api/v1/orders/{order}/events` (`TRADER`/`FARMER`, `throttle:order-read`, tùy chọn `?dimension=order|payment|settlement`): trả danh sách sự kiện bất biến theo thứ tự thời gian (`created_at ASC, id ASC`), eager-load `actor` chống N+1, kèm `label` tiếng Việt, `from_status`/`to_status`, `payload`, `note`. Người ngoài cuộc/ID sai trả `404`.
