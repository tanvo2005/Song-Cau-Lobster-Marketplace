# ADR-0002: Lưu token xác thực frontend trong localStorage

- Status: Accepted
- Date: 2026-12-04

## Context

Lát 6B sẽ nối giao diện với API Sanctum dạng bearer token. Cần thống nhất cách trình duyệt giữ token giữa các lần tải trang.

## Decision

Lát 6B lưu bearer token trong `localStorage`. Lát 6A không tích hợp xác thực, không tạo token và không ghi dữ liệu đăng nhập.

## Consequences

- Frontend gửi token qua lớp HTTP/API dùng chung; không đọc hoặc ghi token trực tiếp trong component.
- Không ghi token vào log, URL, analytics hoặc thông báo lỗi.
- Vì JavaScript trong cùng origin có thể đọc `localStorage`, các lát sau phải tránh DOM injection, không đưa dữ liệu không tin cậy vào HTML, và rà soát bảo vệ XSS trước khi phát hành.
