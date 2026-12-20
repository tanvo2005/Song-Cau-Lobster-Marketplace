# ADR-0008: Quản trị Hệ thống, Yêu cầu mua B2C và Thông báo Trong ứng dụng (Sprint 6)

**Ngày:** 20/12/2026  
**Trạng thái:** Chấp thuận *(tự chốt `Q10` và quy tắc audit `S6-03` theo ủy quyền `docs/AUTORUN_PROMPT.md` §3)*  
**Liên quan:** `US25`–`US29`, `FR06`, `FR42`–`FR52`, `BR25`, `NFR14`, `AC16`, `AC17`, `ADR-0006` §19

---

## 1. Các quyết định đã chốt

### 1.1. `Q10` — Phạm vi Thông báo trong MVP (Rủi ro: Thấp)
- **Quyết định:** Chỉ triển khai **thông báo trong ứng dụng** (bảng `notifications` đúng cấu trúc chuẩn Laravel & `sc_lobster_schema.sql`), **chưa gửi Email/SMS** trong MVP.
- **Lý do:** Đáp ứng đầy đủ `US26`, tránh phụ thuộc nhà cung cấp SMTP/SMS bên thứ ba trước khi chốt `Q13`.
- **Cách đảo ngược:** Gắn thêm kênh `mail`/`sms` vào `NotificationService` ở giai đoạn sau mà không đổi bảng `notifications`.

### 1.2. `Q12` — Loại trừ CMS (`S6-C1..C3`)
- Theo chỉ thị `docs/AUTORUN_PROMPT.md` §1, không triển khai CMS (`content_categories`, `articles`, `local_places`, `lobster_dishes`).

### 1.3. `S6-03` — Audit khi Admin xem Đơn hàng chỉ đọc (kế thừa `ADR-0006` §19)
- Mở rộng phạm vi giám sát giao dịch chỉ đọc của Admin bằng 2 endpoint `GET /api/v1/admin/orders` (không ghi audit) và `GET /api/v1/admin/orders/{order}` (ghi `audit_logs` `order.admin.view` chỉ lưu `order_id` & `admin_id`, không lưu nội dung hay PII).
- Dùng Resource riêng (`AdminOrderSummaryResource`, `AdminOrderDetailResource`), tuyệt đối không lộ SĐT, email, địa chỉ hay tọa độ bè; không làm lại phần RFQ đã xong ở `S4-A1`/`S4-A2`.

### 1.4. Khóa tài khoản (`S6-01`, `FR06`, `AC16`)
- Admin không được tự khóa chính mình (`409`).
- Khi khóa tài khoản (`active/pending → locked`), bắt buộc nhập `locked_reason` (`5–500` ký tự), thu hồi toàn bộ Sanctum `personal_access_tokens` trong cùng `DB::transaction` (qua `TransactionRunner`), ghi `audit_logs` (`user.lock`).

### 1.5. Tách biệt tuyệt đối B2C `purchase_requests` khỏi B2B RFQ (`S6-05`, `BR25`)
- `purchase_requests` là bảng và cụm endpoint hoàn toàn độc lập (`/api/v1/purchase-requests*`), chỉ phục vụ `CUSTOMER` (tạo/xem/hủy) và `FARMER` (xem/đánh dấu đã xem/phản hồi/đóng). `TRADER` và `ADMIN` nhận `403`. Không có giỏ hàng hay thanh toán trực tuyến.
