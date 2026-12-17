# B2B RFQ API Contract (Sprint 4 — S4-01, S4-01b, S4-02a, S4-02b)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

## Scope (`S4-01`, `S4-01b`, `S4-02a`, `S4-02b`)

- Endpoint hiện có:
  - `POST /api/v1/rfqs` (tạo và gửi yêu cầu báo giá cho tin đăng nguồn cung đang mở; `S4-01b` bổ sung chặn trùng RFQ đang hoạt động mỗi cặp thương lái – tin đăng).
  - `GET /api/v1/rfqs` (`S4-02a` — danh sách RFQ phân trang theo vai trò `TRADER` và `FARMER`; Admin đọc RFQ dời sang `S6-03` theo `ADR-0006` `Q-S4-13`).
  - `GET /api/v1/rfqs/{rfq}` (`S4-02b` — chi tiết một RFQ theo vai trò `TRADER` và `FARMER`; người ngoài cuộc và ID không hợp lệ nhận `404` thống nhất theo `ADR-0006` `Q-S4-8`).
- Cấu hình thời hạn hiệu lực & rate limit (`Q9`, `backend/config/rfq.php`):
  - `RFQ_VALIDITY_DAYS` (mặc định `7` ngày)
  - `QUOTATION_VALIDITY_DAYS` (mặc định `3` ngày — dùng cho `S4-03` / `S4-05`)
  - Rate limit tạo RFQ (`throttle:rfq-create`): `RFQ_CREATE_MAX_ATTEMPTS` (mặc định `30`) / `RFQ_CREATE_DECAY_MINUTES` (mặc định `10`).
  - Rate limit đọc RFQ (`throttle:rfq-read`): `RFQ_READ_MAX_ATTEMPTS` (mặc định `120`) / `RFQ_READ_DECAY_MINUTES` (mặc định `1`).

## Endpoint summary

| Method | Path | Auth & Role | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/rfqs` | `TRADER` hoặc `FARMER` (`active`) + `throttle:rfq-read` | Danh sách RFQ theo vai trò (lọc, phân trang) | `200` | `401`, `403`, `422`, `429` |
| `GET` | `/api/v1/rfqs/{rfq}` | `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`) + `throttle:rfq-read` | Xem chi tiết một RFQ | `200` | `401`, `403`, `404`, `429` |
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

---

## `GET /api/v1/rfqs` — Danh sách RFQ theo vai trò (`S4-02a`, `US14`, `FR28`, `BR23`)

### Quy tắc nghiệp vụ & phân quyền
- Chỉ tài khoản `TRADER` hoặc `FARMER` ở trạng thái `active` được truy cập (`CUSTOMER`, `ADMIN` và tài khoản `locked`/`pending` nhận `403`; chưa đăng nhập nhận `401`). Admin đọc danh sách/chi tiết RFQ được dời sang `S6-03` (`ADR-0006` `Q-S4-13`).
- Phạm vi dữ liệu do **server** áp đặt tại tầng truy vấn SQL (bỏ qua mọi `buyer_id`/`seller_farm_id`/`farm_id` do client tự truyền):
  - `TRADER`: lọc `rfqs.buyer_id = user.id` (dùng index `idx_rfq_buyer`).
  - `FARMER`: lọc `rfqs.seller_farm_id = farm.id` của chính hộ nuôi (tìm kèm `withTrashed()` để giữ lịch sử giao dịch); nếu chưa tạo hồ sơ hộ nuôi thì trả `200 OK` với `data: []`, `meta.total = 0` (dùng index `idx_rfq_seller`).
- Sắp xếp cố định: `created_at DESC, id DESC`.
- Giao dịch không biến mất khi `supply_listings`, `farms` hoặc `users` bị xóa mềm (`withTrashed()` trên quan hệ eager-load).
- **Bảo vệ quyền riêng tư (`BR23`, `NFR15`):** tuyệt đối không trả SĐT, email, địa chỉ, `owner_user_id`, thông tin/tọa độ bè nuôi hay `active_buyer_listing_key` (kể cả khi `status = "accepted"` — việc hiển thị liên hệ sau thỏa thuận thuộc `S4-06b`).

### Query parameters

| Tham số | Bắt buộc | Quy tắc |
|---|---|---|
| `status` | Không | 1 trạng thái hoặc danh sách phân tách dấu phẩy (VD: `sent,responding`, `rejected,cancelled,expired`). Mọi phần tử phải thuộc 8 trạng thái (`new`, `sent`, `responding`, `quoted`, `accepted`, `rejected`, `expired`, `cancelled`). Chuỗi trắng toàn phần coi như không lọc; phần tử rỗng giữa dấu phẩy hoặc giá trị lạ → `422`. |
| `listing_id` | Không | Số nguyên `>= 1` (lọc trong phạm vi người gọi). |
| `page` | Không | Số nguyên `>= 1` (mặc định `1`). |
| `per_page` | Không | Số nguyên `1..100` (mặc định `20`). |

### Response `200 OK` (ví dụ góc nhìn `TRADER`)

```json
{
  "data": [
    {
      "id": 12,
      "code": "RFQ-20261217-A1B2C3",
      "status": "quoted",
      "requested_quantity_kg": "45.500",
      "target_unit_price": 1450000,
      "needed_by_date": "2026-12-24",
      "expires_at": "2026-12-24T03:00:00.000000Z",
      "sent_at": "2026-12-17T03:00:00.000000Z",
      "created_at": "2026-12-17T03:00:00.000000Z",
      "updated_at": "2026-12-17T03:00:00.000000Z",
      "viewer_side": "buyer",
      "turn": "buyer",
      "listing": {
        "id": 10,
        "title": "Tôm hùm xanh thương phẩm loại 1",
        "status": "open",
        "area": {
          "id": 1,
          "code": "PHUONG_XUAN_DAI",
          "name": "Phường Xuân Đài",
          "level": "ward"
        }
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
      "counterparty": {
        "type": "seller_farm",
        "id": 2,
        "name": "Hộ nuôi Tôm hùm Xuân Đài",
        "verification_status": "verified",
        "area": {
          "id": 1,
          "code": "PHUONG_XUAN_DAI",
          "name": "Phường Xuân Đài",
          "level": "ward"
        }
      }
    }
  ],
  "links": {
    "first": "...?page=1",
    "last": "...?page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "per_page": 20,
    "to": 1,
    "total": 1
  }
}
```

- Khi người gọi là `FARMER`: `viewer_side` là `"seller"`, `counterparty` có dạng `{ "type": "buyer", "id": 5, "full_name": "...", "business_name": "..." }`.
- Giá trị `turn`: `"seller"` (`sent`, `responding`), `"buyer"` (`quoted`), `null` (`new`, `accepted`, `rejected`, `expired`, `cancelled`).
- Mọi lỗi (`401`, `403`, `422`, `429`) trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## `GET /api/v1/rfqs/{rfq}` — Chi tiết RFQ theo vai trò (`S4-02b`, `US14`, `FR28`, `BR23`)

### Quy tắc nghiệp vụ & chống IDOR (`ADR-0006` `Q-S4-8`, `Q-S4-13`)
- Chỉ tài khoản `TRADER` chủ RFQ (`buyer_id = user.id`) hoặc `FARMER` chủ hộ nuôi nhận RFQ (`seller_farm_id = farm.id`) ở trạng thái `active` được xem chi tiết.
- `CUSTOMER`, `ADMIN` (dời sang `S6-03`) và tài khoản `locked`/`pending` nhận `403`; chưa đăng nhập nhận `401`.
- Tham số `{rfq}` không phải số nguyên dương (`abc`, `0`, `-1`, `1.5`, vượt biên integer), RFQ không tồn tại, hoặc người gọi là người ngoài cuộc (`TRADER` khác, `FARMER` khác, `FARMER` chưa có hộ) đều nhận **cùng một phản hồi `404 Not Found`** JSON tiếng Việt `{"message": "Không tìm thấy dữ liệu yêu cầu."}` (kể cả khi thiếu `Accept: application/json`).
- Giao dịch vẫn xem được đầy đủ khi `supply_listings`, `farms` hoặc `users` đã bị xóa mềm (`withTrashed()`).
- **Bảo vệ quyền riêng tư (`BR23`, `NFR15`):** tuyệt đối không trả SĐT, email, địa chỉ, `owner_user_id`, tọa độ bè hay `active_buyer_listing_key` (kể cả khi `status = "accepted"` — khối liên hệ sau thỏa thuận thuộc `S4-06b`).

### Response `200 OK`

```json
{
  "data": {
    "id": 12,
    "code": "RFQ-20261217-A1B2C3",
    "listing_id": 10,
    "buyer_id": 5,
    "seller_farm_id": 2,
    "species_id": 1,
    "size_grade_id": 1,
    "requested_quantity_kg": "55.750",
    "target_unit_price": 1390000,
    "needed_by_date": "2026-12-28",
    "expires_at": "2026-12-24T03:00:00.000000Z",
    "note": "Cần hàng tươi đóng thùng oxy lúc 5h sáng",
    "status": "quoted",
    "sent_at": "2026-12-17T03:00:00.000000Z",
    "created_at": "2026-12-17T03:00:00.000000Z",
    "updated_at": "2026-12-17T03:00:00.000000Z",
    "viewer_side": "buyer",
    "turn": "buyer",
    "agreement": null,
    "listing": {
      "id": 10,
      "title": "Tôm hùm xanh thương phẩm loại 1",
      "reference_price": 1420000,
      "available_quantity_kg": "80.000",
      "status": "open",
      "area": {
        "id": 1,
        "code": "PHUONG_XUAN_DAI",
        "name": "Phường Xuân Đài",
        "level": "ward"
      }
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
    "counterparty": {
      "type": "seller_farm",
      "id": 2,
      "name": "Hộ nuôi Tôm hùm Xuân Đài",
      "verification_status": "verified",
      "area": {
        "id": 1,
        "code": "PHUONG_XUAN_DAI",
        "name": "Phường Xuân Đài",
        "level": "ward"
      }
    }
  }
}
```

- `agreement` luôn là `null` trong `S4-02b` (sẽ được điền ở `S4-06a`/`S4-06b`).
- Mọi lỗi (`401`, `403`, `404`, `429`) trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.
