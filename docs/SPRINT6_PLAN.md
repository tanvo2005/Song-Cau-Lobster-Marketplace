# Kế hoạch Triển khai Sprint 6 — Quản trị, B2C & Thông báo (`S6-01`..`S6-09`)

**Tài liệu nền tảng:** `docs/ROADMAP.md`, `docs/database/sc_lobster_schema.sql`, `docs/adr/0008-sprint6-admin-b2c-and-notifications.md`, `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`.  
**Lưu ý:** Không triển khai `S6-C1..C3` (CMS bị chặn bởi `Q12`); `S2-14` đã hoàn tất ở `S2-14a`/`S2-14b`; phần RFQ Admin đã hoàn tất ở `S4-A1`/`S4-A2`.

| Lát | Phạm vi | Bảng / Migration | Endpoint chính |
|---|---|---|---|
| **S6-01** | API Admin quản lý người dùng (tìm, lọc, chi tiết, khóa thu hồi toàn bộ token & chặn tự khóa, mở khóa, audit) | — | `GET /v1/admin/users`, `GET /v1/admin/users/{user}`, `POST /v1/admin/users/{user}/{lock\|unlock}` |
| **S6-02** | API Admin quản lý danh mục (khu vực, loại tôm, kích cỡ `max >= min`, bật/tắt `is_active`, audit) | — | `GET/POST/PATCH /v1/admin/{areas\|lobster-species\|size-grades}` |
| **S6-03** | API Admin theo dõi **Đơn hàng** chỉ đọc (mở rộng `S4-A1`, Resource riêng không PII, audit `order.admin.view` ở detail) | — | `GET /v1/admin/orders`, `GET /v1/admin/orders/{order}` |
| **S6-04** | API Admin thống kê KPI thật từ CSDL | — | `GET /v1/admin/stats` |
| **S6-05** | Migration `purchase_requests` & API B2C (Khách lẻ tạo/xem/hủy; Hộ nuôi xem/đã xem/phản hồi/đóng; tách biệt RFQ) | `purchase_requests` | `POST/GET /v1/purchase-requests`, `GET /v1/purchase-requests/{id}`, `POST .../{cancel\|view\|respond\|close}` |
| **S6-06** | Migration `notifications`, `NotificationService` gắn sự kiện chính & API thông báo | `notifications` | `GET /v1/notifications`, `GET /v1/notifications/unread-count`, `POST .../{read\|read-all}` |
| **S6-08** | UI Yêu cầu mua B2C (`CustomerWorkspaceLayout`, `CreatePurchaseRequestModal`, `/khach-hang/yeu-cau-mua`, `/ho-nuoi/yeu-cau-mua`) | — | — |
| **S6-09** | UI Chuông thông báo (`NotificationBell` trên `SiteHeader`) & `/thong-bao` | — | — |
| **S6-07** | UI Cổng Admin (`/admin` KPI Dashboard, `/admin/nguoi-dung`, `/admin/danh-muc`, mở rộng tab **Đơn hàng** chỉ đọc trên `/admin/giao-dich`) | — | — |
