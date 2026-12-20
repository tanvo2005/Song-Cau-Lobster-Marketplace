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

*(Sẽ bổ sung thêm trong quá trình lập kế hoạch Sprint 5 & Sprint 6 nếu có quyết định tự chốt ở mức Trung bình.)*

---

## 3. Rủi ro THẤP

| Mã quyết định | Tóm tắt một dòng | Lý do | Cách đảo ngược | Lát bị ảnh hưởng |
|---|---|---|---|---|
| **`Q-S4-7` (endpoint tách biệt `GET /api/v1/rfqs/{rfq}/contact`)** | Sau `accepted`, chỉ 2 bên thấy họ tên + SĐT của nhau (không email/địa chỉ/tọa độ bè) qua endpoint riêng `GET /api/v1/rfqs/{rfq}/contact` và ghi `audit_logs` (`rfq.contact.view`, không lưu SĐT) mỗi lần xem; `RfqDetailResource` chỉ thêm cờ `can_view_contact` | Bảo đảm ghi audit chính xác từng lần chủ động xem liên hệ (không spam audit khi reload/poll `GET /rfqs/{id}`), giảm tối đa bề mặt rò SĐT và giữ nguyên 100% test `S4-02b`/`S4-06a` | Có thể mở rộng trường trả về trong `RfqPartnerContactResource` mà không đổi schema | `S4-06b`, `S4-09` |
| **`Q-S4-13` (kéo sớm Admin giám sát RFQ)** | Admin đọc RFQ/báo giá qua `S4-A1` (sau `S4-H`) và `S4-A2` (sau `S2-14b`); Resource riêng không lộ liên hệ; audit `rfq.admin.view` chỉ khi xem chi tiết; `S6-03`/`S6-07` chỉ mở rộng tab Đơn hàng | Đáp ứng FR51 sớm và tách bạch hoàn toàn khỏi Resource hai bên | Tắt route `/api/v1/admin/rfqs*` nếu muốn thay đổi phạm vi | `S4-A1`, `S4-A2`, `S4-07..09`, `S6-03`, `S6-07` |

---

## 4. Các điểm triển khai cần chủ dự án quyết trước khi lên production

- **`Q13`:** môi trường triển khai, cấu hình crontab thật cho `php artisan schedule:run`, HTTPS, `Referrer-Policy` cho tile OpenStreetMap, giám sát lỗi cron.
- **Tối ưu ảnh AVIF trang chủ** (tồn đọng từ Lát 6A-3).
