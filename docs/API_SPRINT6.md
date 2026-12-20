# Tài liệu API Sprint 6 — Quản trị, B2C & Thông báo (`S6-01`..`S6-06`)

## 1. Quản lý người dùng (`S6-01`) — Quyền `ADMIN`

- `GET /api/v1/admin/users`: lọc `q`, `role` (`FARMER|TRADER|CUSTOMER|ADMIN`), `status` (`active|pending|locked`), `per_page` (`1..100`, mặc định `20`). Không N+1 (`preventLazyLoading`).
- `GET /api/v1/admin/users/{user}`: xem chi tiết tài khoản (ẩn `password`, kèm thông tin rút gọn `farm` hoặc `trader_profile`). ID không hợp lệ hoặc không tồn tại trả `404`.
- `POST /api/v1/admin/users/{user}/lock`: khóa tài khoản. Bắt buộc `locked_reason` (`5..255` ký tự). Chặn tự khóa chính mình (`409`), khóa tài khoản đã khóa (`409`). Khóa PK `users` trong `TransactionRunner`, thu hồi toàn bộ Sanctum tokens (`$user->tokens()->delete()`), ghi `audit_logs` `user.lock` (không lưu văn bản lý do).
- `POST /api/v1/admin/users/{user}/unlock`: mở khóa tài khoản đang `locked` (không `locked` → `409`), xóa `locked_at`/`locked_by`/`locked_reason`, ghi `audit_logs` `user.unlock`.

## 2. Quản lý danh mục (`S6-02`) — Quyền `ADMIN`

- `GET/POST/PATCH /api/v1/admin/areas`: quản lý khu vực (trả cả mục `is_active = false`, lọc `?is_active=`, kiểm trùng `code` → `422`, chặn `parent_id` trỏ chính mình → `422`, khóa PK `areas`, audit `catalog.create`/`catalog.update`).
- `GET/POST/PATCH /api/v1/admin/lobster-species`: quản lý loại tôm hùm (trùng `code` → `422`, khóa PK `lobster_species`, audit).
- `GET/POST/PATCH /api/v1/admin/size-grades`: quản lý phân hạng kích cỡ, bắt buộc `max_weight_g >= min_weight_g` cả khi tạo mới lẫn sau gộp trường khi cập nhật một phần (`422`), khóa PK `size_grades`, audit.

## 3. Giám sát Đơn hàng chỉ đọc (`S6-03`) — Quyền `ADMIN`

- `GET /api/v1/admin/orders`: lọc độc lập `order_status`, `payment_status`, `settlement_status`, `code`, `date_from`, `date_to`, phân trang `1..100` (mặc định `20`). **Không ghi audit** khi xem danh sách. Không N+1 (`preventLazyLoading`).
- `GET /api/v1/admin/orders/{order}`: trả `AdminOrderDetailResource` riêng không lộ SĐT/email/địa chỉ/tọa độ bè/ID người dùng nội bộ (gồm 3 trục trạng thái, `settlement`, `payments`, `events`). Ghi 1 bản ghi `audit_logs` `order.admin.view` chỉ lưu `order_id` & `admin_id`. ID sai/không tồn tại trả `404`. Admin gọi các endpoint ghi đơn hàng tiếp tục nhận `403`.

## 4. Thống kê KPI Admin (`S6-04`) — Quyền `ADMIN`

- `GET /api/v1/admin/stats`: tổng hợp số liệu thực tế từ CSDL (không số giả): `users` (`total`, `locked`, `by_role`), `farms` (`total`, `verified`, `pending_verification`, `pending_requests`), `supply_listings` (`total`, `open`, `pending_review`, `sold_out`), `rfqs` (`total`, `active`, `accepted`), `orders` (`total`, `active`, `completed`, `cancelled`, `total_confirmed_payment_vnd`), `purchase_requests` (`total`, `new`).

## 5. Yêu cầu mua hàng B2C (`S6-05`) — Tách biệt hoàn toàn RFQ (`BR25`)

- Bảng `purchase_requests` khớp 100% `sc_lobster_schema.sql` (`uq_preq_code`, `idx_preq_customer`, `idx_preq_seller`, 4 FK, `ck_preq_status`, `ck_preq_qty`).
- `POST /api/v1/purchase-requests` (`CUSTOMER`): tạo yêu cầu mua (`status = new`), chỉ nhận tin `open` chưa xóa mềm, không trừ tồn kho và không tạo RFQ.
- `GET /api/v1/purchase-requests` (`CUSTOMER|FARMER`): tự lọc theo phạm vi vai trò, hỗ trợ `?status=`, `?per_page=`, không N+1.
- `GET /api/v1/purchase-requests/{id}` (`CUSTOMER|FARMER`): người ngoài cuộc/ID sai trả `404`.
- `POST /api/v1/purchase-requests/{id}/cancel` (`CUSTOMER`): cho phép khi `new|viewed`, ngoài ra `409`.
- `POST /api/v1/purchase-requests/{id}/{view|respond|close}` (`FARMER`): `respond` bắt buộc `response_note` `5..1000`, `TRADER`/`ADMIN` bị chặn `403`.

## 6. Thông báo trong ứng dụng (`S6-06`, `Q10`, `FR45`–`FR46`)

- Bảng `notifications` chuẩn Laravel (`CHAR(36)` UUID PK, `idx_notif_notifiable`), khớp 100% `sc_lobster_schema.sql`.
- `NotificationService::sendAfterCommit`: ghi thông báo sau commit giao dịch (không nằm trong khối `lockForUpdate`, không làm gián đoạn nghiệp vụ chính khi có lỗi), gắn vào các sự kiện chính: tạo RFQ, gửi báo giá V1, tạo/chuyển trạng thái/hủy đơn hàng, tạo & phản hồi yêu cầu mua B2C.
- 4 endpoint (`auth:sanctum`, `active`, mọi vai trò):
  - `GET /api/v1/notifications` (`?unread=1`, `?per_page=1..100`)
  - `GET /api/v1/notifications/unread-count`
  - `POST /api/v1/notifications/{notification}/read` (người ngoài cuộc → `404`)
  - `POST /api/v1/notifications/read-all`
