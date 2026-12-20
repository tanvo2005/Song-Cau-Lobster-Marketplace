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
