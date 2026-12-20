# Tài liệu API Sprint 6 — Quản trị, B2C & Thông báo (`S6-01`..`S6-06`)

## 1. Quản lý người dùng (`S6-01`) — Quyền `ADMIN`

- `GET /api/v1/admin/users`: lọc `q`, `role` (`FARMER|TRADER|CUSTOMER|ADMIN`), `status` (`active|pending|locked`), `per_page` (`1..100`, mặc định `20`). Không N+1 (`preventLazyLoading`).
- `GET /api/v1/admin/users/{user}`: xem chi tiết tài khoản (ẩn `password`, kèm thông tin rút gọn `farm` hoặc `trader_profile`). ID không hợp lệ hoặc không tồn tại trả `404`.
- `POST /api/v1/admin/users/{user}/lock`: khóa tài khoản. Bắt buộc `locked_reason` (`5..255` ký tự). Chặn tự khóa chính mình (`409`), khóa tài khoản đã khóa (`409`). Khóa PK `users` trong `TransactionRunner`, thu hồi toàn bộ Sanctum tokens (`$user->tokens()->delete()`), ghi `audit_logs` `user.lock` (không lưu văn bản lý do).
- `POST /api/v1/admin/users/{user}/unlock`: mở khóa tài khoản đang `locked` (không `locked` → `409`), xóa `locked_at`/`locked_by`/`locked_reason`, ghi `audit_logs` `user.unlock`.
