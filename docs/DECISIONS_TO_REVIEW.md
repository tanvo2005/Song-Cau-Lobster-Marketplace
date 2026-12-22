# Quyết định cần rà soát & lưu ý trước khi mở thật (DECISIONS_TO_REVIEW)

Tài liệu tập hợp các quyết định tự chốt theo ủy quyền (`docs/AUTORUN_PROMPT.md`) và các lưu ý pháp lý/vận hành để chủ dự án rà soát sau phiên tự chạy, **xếp theo mức độ rủi ro giảm dần**.

---

## 1. Rủi ro CAO (chủ dự án ưu tiên rà soát đầu tiên)

| Mã quyết định | Tóm tắt một dòng | Lý do | Cách đảo ngược | Lát bị ảnh hưởng |
|---|---|---|---|---|
| **Pháp lý — Điều khoản & Bảo mật** | Cần điều khoản sử dụng và chính sách bảo mật do chủ dự án soạn và nhờ pháp lý soát trước khi mở thật | Admin có quyền xem chỉ đọc nội dung trao đổi RFQ/báo giá (FR51, `Q-S4-13`) để hỗ trợ giải quyết tranh chấp; đã gắn dòng nhắc minh bạch dưới ô ghi chú ở `S4-07`/`S4-08`/`S4-09` | Hoàn thiện văn bản pháp lý và gắn liên kết trên giao diện trước khi phát hành thật | `S4-A1`, `S4-A2`, `S4-07`, `S4-08`, `S4-09`, `R-05` |
| **Câu hỏi mở Sprint 5 (hệ quả `Q1`)** | Thỏa thuận `accepted` nhưng hết hàng khi tạo đơn ở `S5-01` → trả `409` nêu lượng còn lại, **giữ nguyên** trạng thái `accepted`, hai bên tạo RFQ mới để đàm phán lại | Khớp nguyên tắc không giữ chỗ (`Q1`) và điểm cuối không quay đầu (`Q-S4-2`), không làm mất dấu thỏa thuận đã chốt trong lịch sử | Thêm cơ chế giữ chỗ có thời hạn hoặc endpoint hủy thỏa thuận riêng bằng migration mới ở phiên bản sau | `S5-01`, `S5-07` |

---

## 2. Rủi ro TRUNG BÌNH

| Mã quyết định | Tóm tắt một dòng | Lý do | Cách đảo ngược | Lát bị ảnh hưởng |
|---|---|---|---|---|
| **`Q3` (`orders.order_status` giữ `pending_confirmation`, quyền chuyển từng bước)** | Giữ `pending_confirmation` khi tạo đơn (`TRADER` hoặc `FARMER` tạo từ RFQ `accepted`); `FARMER` xác nhận (`confirmed`) và bắt đầu (`in_progress`); 2 bên đều đánh dấu `delivered`/`completed` (khi `settlement_status = confirmed`) và `cancel` trước `delivered` (ở `pending_confirmation` hủy không phạt) | Khớp mặc định `sc_lobster_schema.sql`, bảo vệ bước hủy không phạt cho `Q-S4-4` (`ADR-0006` §17) và phù hợp vận hành hộ nuôi quản lý lịch thu hoạch bè | Điều chỉnh bảng quyền trong `OrderService` mà không cần đổi schema | `S5-01`, `S5-02`, `S5-07` |
| **`Q14` (1 dòng đối soát/đơn, sửa sau xác nhận tăng `revision_no`, lịch sử trong `order_events.payload`)** | Dùng 1 dòng `order_settlements` + cột sinh DB `final_amount = ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount` (`>= 0`); sửa sau khi đã có xác nhận bắt buộc `adjustment_note` 5–500 ký tự, tăng `revision_no`, lưu snapshot `old/new` trong `order_events.payload` và yêu cầu cả 2 bên xác nhận lại | Khớp 100% `sc_lobster_schema.sql` (`uq_settle_order`), đảm bảo `BR17`/`BR22`/`BR26` không phát sinh bảng thừa | Tách bảng `settlement_revisions` riêng bằng migration mới nếu sau MVP cần truy vấn phân tích sâu | `S5-03`, `S5-04`, `S5-08` |

---

## 3. Rủi ro THẤP

| Mã quyết định | Tóm tắt một dòng | Lý do | Cách đảo ngược | Lát bị ảnh hưởng |
|---|---|---|---|---|
| **`Q-S4-7` (endpoint tách biệt `GET /api/v1/rfqs/{rfq}/contact`)** | Sau `accepted`, chỉ 2 bên thấy họ tên + SĐT của nhau (không email/địa chỉ/tọa độ bè) qua endpoint riêng `GET /api/v1/rfqs/{rfq}/contact` và ghi `audit_logs` (`rfq.contact.view`, không lưu SĐT) mỗi lần xem; `RfqDetailResource` chỉ thêm cờ `can_view_contact` | Bảo đảm ghi audit chính xác từng lần chủ động xem liên hệ (không spam audit khi reload/poll `GET /rfqs/{id}`), giảm tối đa bề mặt rò SĐT và giữ nguyên 100% test `S4-02b`/`S4-06a` | Có thể mở rộng trường trả về trong `RfqPartnerContactResource` mà không đổi schema | `S4-06b`, `S4-09` |
| **`Q-S4-13` (kéo sớm Admin giám sát RFQ)** | Admin đọc RFQ/báo giá qua `S4-A1` (sau `S4-H`) và `S4-A2` (sau `S2-14b`); Resource riêng không lộ liên hệ; audit `rfq.admin.view` chỉ khi xem chi tiết; `S6-03`/`S6-07` chỉ mở rộng tab Đơn hàng | Đáp ứng FR51 sớm và tách bạch hoàn toàn khỏi Resource hai bên | Tắt route `/api/v1/admin/rfqs*` nếu muốn thay đổi phạm vi | `S4-A1`, `S4-A2`, `S4-07..09`, `S6-03`, `S6-07` |
| **`Q10` (Thông báo chỉ trong ứng dụng — `ADR-0008`)** | Triển khai bảng `notifications` chuẩn Laravel & API in-app, chưa gửi Email/SMS trong MVP | Đáp ứng `US26` không phụ thuộc nhà cung cấp SMTP/SMS trước `Q13` | Bổ sung kênh gửi mail/SMS trong `NotificationService` mà không đổi schema | `S6-06`, `S6-09` |
| **`S6-03` (Audit Admin xem chi tiết Đơn hàng — `ADR-0008`)** | Ghi `audit_logs` `order.admin.view` (chỉ `order_id` & `admin_id`, không PII) khi Admin mở chi tiết đơn; không ghi khi xem danh sách | Nhất quán 100% với quy tắc `rfq.admin.view` của `S4-A1` | Tắt hoặc mở rộng ghi audit ngay trong `AdminOrderService` | `S6-03`, `S6-07` |
| **Ngưỡng hiển thị khối thống kê trang chủ (`VITE_PUBLIC_STATS_MIN_FARMS`)** | Mặc định `0` (hiển thị số liệu thật ngay khi ít nhất 1 trong 3 chỉ số > 0, chỉ ẩn khi cả 3 bằng 0 hoặc API lỗi/`429`) | Tránh hard-code dữ liệu mẫu và cho phép kiểm tra số liệu thật ngay trên môi trường dev | Đổi biến môi trường `VITE_PUBLIC_STATS_MIN_FARMS` trong `.env` khi build production (không cần sửa code) | Trang chủ `/` (`PublicStatsSection`) |

---

## 4. Các điểm triển khai cần chủ dự án quyết trước khi lên production

- **`Q13`:** môi trường triển khai, cấu hình crontab thật cho `php artisan schedule:run`, HTTPS, `Referrer-Policy` cho tile OpenStreetMap, giám sát lỗi cron.
- **Khối thống kê trang chủ (`VITE_PUBLIC_STATS_MIN_FARMS`):** trước khi mở thật phải dọn sạch dữ liệu thử trong CSDL và cân nhắc nâng `VITE_PUBLIC_STATS_MIN_FARMS` (ví dụ `5` hoặc `10`) để không hiển thị các con số quá nhỏ giai đoạn mới ra mắt.
- **Tối ưu ảnh trang chủ (`banner_home.webp` ~1,32 MB và các ảnh AVIF)** (tồn đọng từ Lát 6A-3; ảnh Hero ~1,32 MB là nguyên nhân chính khiến LCP trên Mobile Slow 4G ở mức ~19 giây).
