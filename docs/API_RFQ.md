# B2B RFQ API Contract (Sprint 4 — S4-01, S4-01b)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

## Scope (`S4-01`, `S4-01b`)

- Endpoint hiện có: `POST /api/v1/rfqs` (tạo và gửi yêu cầu báo giá cho tin đăng nguồn cung đang mở; `S4-01b` bổ sung chặn trùng RFQ đang hoạt động mỗi cặp thương lái – tin đăng).
- Cấu hình thời hạn hiệu lực (`Q9`, `backend/config/rfq.php`):
  - `RFQ_VALIDITY_DAYS` (mặc định `7` ngày)
  - `QUOTATION_VALIDITY_DAYS` (mặc định `3` ngày — dùng cho `S4-03` / `S4-05`)
  - Rate limit tạo RFQ (`throttle:rfq-create`): `RFQ_CREATE_MAX_ATTEMPTS` (mặc định `30`) / `RFQ_CREATE_DECAY_MINUTES` (mặc định `10`).

## Endpoint summary

| Method | Path | Auth & Role | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `POST` | `/api/v1/rfqs` | `TRADER` (`active`) + `throttle:rfq-create` | Tạo và gửi RFQ cho tin nguồn cung `open` | `201` | `401`, `403`, `404`, `409`, `422`, `429` |

## `POST /api/v1/rfqs` — Tạo và gửi RFQ (`US13`, `FR26`, `FR27`, `BR10`, `BR11`, `BR25`)

### Quy tắc nghiệp vụ bắt buộc
- Chỉ tài khoản `TRADER` ở trạng thái `active` được gọi endpoint này (`FARMER`, `CUSTOMER`, `ADMIN` và tài khoản `locked`/`pending` nhận `403`; chưa đăng nhập nhận `401`).
- Nguồn cung (`supply_listings`) và hộ nuôi (`farms`) phải tồn tại và chưa xóa mềm (`404` nếu không tồn tại/đã xóa mềm); tin đăng phải ở trạng thái `open` (`409` nếu ở `draft`, `pending_review`, `sold_out`, `closed`, `rejected`, `hidden`).
- **Chống RFQ trùng (`S4-01b`, `ADR-0006`):** mỗi thương lái chỉ được có **tối đa 1 RFQ đang hoạt động** (`status` thuộc `sent`, `responding`, `quoted`) cho mỗi tin đăng; nếu đã tồn tại, hệ thống trả **`409 Conflict`** và không tạo thêm RFQ/audit log (bảo vệ hai lớp: kiểm tra dưới khóa `supply_listings` trong `RfqService` + cột sinh `active_buyer_listing_key` có `UNIQUE uq_rfq_active_buyer_listing` ở CSDL). RFQ ở trạng thái kết thúc (`accepted`, `rejected`, `expired`, `cancelled`) không chặn việc gửi RFQ mới.
- Trạng thái khởi tạo sau khi tạo: `status = "sent"`, `sent_at = now()`, `expires_at = sent_at + rfq_validity_days` (mặc định 7 ngày).
- `requested_quantity_kg` được xử lý bằng `DecimalQuantity` / `bcmath` (không dùng `float`), bắt buộc `> 0.000`, **không chặn cứng** khi lớn hơn `listing.available_quantity_kg` và không trừ tồn kho.
- Quy tắc `size_grade_id`:
  - Nếu `listing.size_grade_id` có giá trị: RFQ bắt buộc dùng đúng `listing.size_grade_id` (tự động kế thừa nếu client không gửi; trả `422` nếu client gửi khác).
  - Nếu `listing.size_grade_id` là `null`: client được phép chọn `size_grade_id` đang hoạt động (`is_active = 1`) hoặc để `null`.
  - `size_grade_id` không tồn tại hoặc inactive luôn trả `422`.
- 7 trường nội bộ (`code`, `buyer_id`, `seller_farm_id`, `species_id`, `status`, `sent_at`, `expires_at`) do server kiểm soát, bỏ qua giá trị client gửi.
- Mã `code` sinh theo định dạng `RFQ-YYYYMMDD-XXXXXX` có ràng buộc `UNIQUE uq_rfq_code` ở CSDL và cơ chế retry khi trùng mã.
- Tạo RFQ và ghi `audit_logs` (`action = rfq.create`, `entity_type = rfq`) nằm trong cùng `DB::transaction` (rollback toàn bộ nếu ghi audit thất bại).

### Request body (JSON)

```json
{
  "listing_id": 10,
  "requested_quantity_kg": "50.25",
  "size_grade_id": 1,
  "target_unit_price": 1380000,
  "needed_by_date": "2026-12-20",
  "note": "Cần giao sáng sớm tại bến Xuân Đài, đóng thùng oxy"
}
```

| Trường | Bắt buộc | Quy tắc |
|---|---|---|
| `listing_id` | Có | Số nguyên `>= 1` |
| `requested_quantity_kg` | Có | Chuỗi thập phân `/^\d{1,9}(?:\.\d{1,3})?$/` (hoặc số nguyên), giá trị `> 0` |
| `size_grade_id` | Không | Số nguyên `>= 1`, tồn tại trong `size_grades` (`is_active = 1`), phải khớp `listing.size_grade_id` nếu listing có giá trị |
| `target_unit_price` | Không | Số nguyên dương `1..999999999999999` (VNĐ/kg) hoặc `null` |
| `needed_by_date` | Không | Chuỗi ngày `Y-m-d`, `>= today` theo timezone ứng dụng hoặc `null` |
| `note` | Không | Chuỗi tối đa `1000` ký tự (trim; chuỗi toàn khoảng trắng chuẩn hóa thành `null`) |

### Response `201 Created`

```json
{
  "data": {
    "id": 1,
    "code": "RFQ-20261216-A1B2C3",
    "listing_id": 10,
    "buyer_id": 5,
    "seller_farm_id": 2,
    "species_id": 1,
    "size_grade_id": 1,
    "requested_quantity_kg": "50.250",
    "target_unit_price": 1380000,
    "needed_by_date": "2026-12-20",
    "expires_at": "2026-12-23T03:30:00.000000Z",
    "note": "Cần giao sáng sớm tại bến Xuân Đài, đóng thùng oxy",
    "status": "sent",
    "sent_at": "2026-12-16T03:30:00.000000Z",
    "created_at": "2026-12-16T03:30:00.000000Z",
    "updated_at": "2026-12-16T03:30:00.000000Z",
    "listing": {
      "id": 10,
      "title": "Tôm hùm xanh thương phẩm loại 1",
      "reference_price": 1420000,
      "available_quantity_kg": "80.000",
      "status": "open"
    },
    "species": {
      "id": 1,
      "code": "TOM_HUM_XANH",
      "name": "Tôm hùm xanh"
    },
    "size_grade": {
      "id": 1,
      "code": "XANH_LOAI_1",
      "name": "Loại 1",
      "min_weight_g": 300,
      "max_weight_g": 500
    },
    "seller_farm": {
      "id": 2,
      "name": "Hộ nuôi Tôm hùm Xuân Đài",
      "verification_status": "verified",
      "area": {
        "id": 1,
        "code": "PHUONG_XUAN_DAI",
        "name": "Phường Xuân Đài",
        "level": "ward"
      }
    },
    "buyer": {
      "id": 5,
      "full_name": "Nguyễn Văn Thương Lái",
      "business_name": "Vựa hải sản Biển Đông"
    }
  },
  "message": "Gửi yêu cầu báo giá thành công."
}
```

### Response `409 Conflict` (khi đã có RFQ đang hoạt động cho cùng tin đăng — `S4-01b`)

```json
{
  "message": "Bạn đã có yêu cầu báo giá đang hoạt động cho nguồn cung này."
}
```

- Không tiết lộ `id` hay `code` của RFQ cũ; không trả cột nội bộ `active_buyer_listing_key` trong response `201`.
- Không trả tọa độ bè nuôi, số điện thoại, địa chỉ, email hay `owner_user_id`.
- Mọi lỗi (`401`, `403`, `404`, `409`, `422`, `429`) trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.
