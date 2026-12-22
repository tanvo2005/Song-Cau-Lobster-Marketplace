# API Thống kê công khai (Public Aggregate Stats)

Endpoint công khai cung cấp 3 chỉ số tổng hợp toàn hệ thống cho trang chủ (`/`), bảo đảm riêng tư tuyệt đối (BR24, NFR15): không trả danh sách, không chia theo khu vực, không ID, không PII và không tọa độ bè nuôi.

---

## `GET /api/v1/public/stats`

- **Xác thực:** Không yêu cầu (công khai).
- **Phương thức hợp lệ:** Chỉ `GET` (các phương thức khác trả `405 Method Not Allowed`).
- **Giới hạn tốc độ (`throttle:public-stats`):** mặc định **`120` yêu cầu / phút / IP** (cấu hình qua `config/public_stats.php` hoặc biến môi trường `PUBLIC_STATS_RATE_LIMIT_MAX_ATTEMPTS`). Vượt giới hạn trả `429 Too Many Requests` JSON tiếng Việt.
- **Bộ nhớ đệm (Cache):** `public:stats:v1`, **TTL mặc định 5 phút (`300` giây)** (cấu hình qua `PUBLIC_STATS_CACHE_TTL_SECONDS`). Độ trễ cập nhật tối đa bằng TTL cache; lỗi truy vấn CSDL không được lưu vào cache.

### Định nghĩa 3 trường dữ liệu
| Trường | Kiểu | Định nghĩa tính toán từ CSDL |
|---|---|---|
| `farms_count` | `integer` | Số hộ nuôi chưa bị xóa mềm (`farms.deleted_at IS NULL`) có chủ tài khoản đang hoạt động (`users.status = 'active'` và `users.deleted_at IS NULL`). |
| `rafts_count` | `integer` | Số bè nuôi đang hoạt động (`rafts.status = 'active'` và `rafts.deleted_at IS NULL`) thuộc các hộ nuôi hợp lệ ở trên. |
| `open_supply_quantity_kg` | `string` (`DECIMAL(12,3)`) | Tổng `supply_listings.available_quantity_kg` của các tin đang mở (`status = 'open'` và `deleted_at IS NULL`) thuộc các hộ nuôi hợp lệ ở trên, chuẩn hóa bằng `DecimalQuantity::normalize()` (`bcmath`, không qua `float`). Khi không có tin mở trả `"0.000"`. |

### Phản hồi `200 OK`
```json
{
  "data": {
    "farms_count": 12,
    "rafts_count": 48,
    "open_supply_quantity_kg": "1250.500"
  }
}
```

### Phản hồi lỗi `429 Too Many Requests`
```json
{
  "message": "Bạn đã gửi quá nhiều yêu cầu xem thống kê. Vui lòng thử lại sau ít phút."
}
```
