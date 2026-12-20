# Quyết định cần rà soát & lưu ý trước khi mở thật (DECISIONS_TO_REVIEW)

Tài liệu tập hợp các quyết định sản phẩm/pháp lý/vận hành đã được ghi nhận trong quá trình triển khai để chủ dự án rà soát định kỳ và hoàn thiện trước khi phát hành chính thức.

---

## 1. Pháp lý & minh bạch dữ liệu (bắt buộc trước khi mở thật)

- **Điều khoản sử dụng & Chính sách bảo mật (liên quan `Q-S4-13` / `S4-A1` / `S4-A2`):**
  - **Cần điều khoản sử dụng và chính sách bảo mật do chủ dự án soạn và nhờ pháp lý soát trước khi mở thật.**
  - Lý do: Quản trị viên (`ADMIN`) có quyền xem **chỉ đọc** nội dung trao đổi RFQ và báo giá (bao gồm ghi chú, điều kiện giao nhận/thanh toán, lý do từ chối/hủy) nhằm hỗ trợ và giải quyết tranh chấp (`FR51`, `ADR-0006` §19).
  - Biện pháp minh bạch ngay trên giao diện (`S4-07`, `S4-08`, `S4-09`): hiển thị rõ dòng nhắc dưới các ô ghi chú ở RFQ và báo giá (chuỗi tập trung tại file copy):
    > *"Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại."*

---

## 2. Quyết định kiến trúc vừa cập nhật

- **`Q-S4-13` (cập nhật 20/12/2026 — xem `docs/adr/0006-rfq-negotiation-and-agreement-rules.md` §19):**
  - Kéo sớm chức năng Admin giám sát RFQ/báo giá **chỉ đọc** thành 2 lát mới:
    - **`S4-A1`** (API Admin đọc RFQ & báo giá): làm **ngay sau `S4-H`**.
    - **`S4-A2`** (UI Admin `/admin/giao-dich`, tab `"Yêu cầu báo giá"`, chỉ đọc): làm **ngay sau `S2-14b`** (tái sử dụng `AdminWorkspaceLayout`).
  - `S6-03` và `S6-07` sau này chỉ mở rộng thêm tab **Đơn hàng**, không làm lại phần RFQ.
  - Chính sách audit cho `S4-A1`: ghi `audit_logs` (`rfq.admin.view`, chỉ lưu `rfq_id` và `admin_id`, không lưu nội dung) khi Admin mở **chi tiết** RFQ; **không** ghi audit khi xem danh sách.
  - Riêng tư `S4-A1`: dùng Resource riêng cho Admin, không trả SĐT, email, địa chỉ, tọa độ bè, `closed_by`/user id nội bộ; chỉ trả tên hiển thị của hộ nuôi và thương lái.

---

## 3. Quyết định đang chờ chủ dự án chốt

| Mã | Nội dung cần chốt | Lát đang bị chặn |
|---|---|---|
| **`Q-S4-7`** | Phạm vi thông tin liên hệ đối tác được phép hiển thị sau khi RFQ `accepted` (`BR23`, đề xuất ở `SPRINT4_PLAN.md`: hai bên thấy họ tên + SĐT của nhau, thương lái thấy thêm địa chỉ hộ nuôi; không lộ email hay tọa độ bè) | **`S4-06b`** (lát kế tiếp) |
| **`Q13`** | Môi trường triển khai và cấu hình cron/scheduler thật cho `rfq:expire-stale` | `R-04` / triển khai thực tế |
| **`Q1(b)` / `Q3` / Câu hỏi mở Sprint 5** | Hoàn tồn kho khi hủy đơn trước `delivered`; hủy đơn `pending_confirmation` không phạt; xử lý thỏa thuận `accepted` nhưng hết hàng khi tạo đơn | Lập kế hoạch Sprint 5 (`S5-01`/`S5-02`) |
