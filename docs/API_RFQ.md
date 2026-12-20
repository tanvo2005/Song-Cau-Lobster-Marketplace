# B2B RFQ API Contract (Sprint 4 — S4-01, S4-01b, S4-02a, S4-02b, S4-03b, S4-04, S4-05a, S4-05b, S4-06a)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

## Scope (`S4-01`, `S4-01b`, `S4-02a`, `S4-02b`, `S4-03b`, `S4-04`, `S4-05a`, `S4-05b`, `S4-06a`)

- Endpoint hiện có:
  - `POST /api/v1/rfqs` (tạo và gửi yêu cầu báo giá cho tin đăng nguồn cung đang mở; `S4-01b` bổ sung chặn trùng RFQ đang hoạt động mỗi cặp thương lái – tin đăng).
  - `GET /api/v1/rfqs` (`S4-02a` — danh sách RFQ phân trang theo vai trò `TRADER` và `FARMER`; `S4-03b` bổ sung `deadline_at` và `latest_quotation`; `S4-05a` bổ sung `close_reason`, `closed_at`, `closed_by_side`; `S4-05b` bổ sung `is_expired`, `display_status` và trả `turn = null` khi quá hạn chưa quét; Admin đọc RFQ dời sang `S6-03` theo `ADR-0006` `Q-S4-13`).
  - `GET /api/v1/rfqs/{rfq}` (`S4-02b` — chi tiết một RFQ theo vai trò `TRADER` và `FARMER`; `S4-03b` bổ sung `deadline_at` và `quotations[]`; `S4-05a` bổ sung `close_reason`, `closed_at`, `closed_by_side`, `quotations[].reject_reason`; `S4-05b` bổ sung `is_expired`, `display_status` và `turn = null` khi quá hạn chưa quét; `S4-06a` bổ sung khối `agreement` suy ra từ phiên bản `accepted`; người ngoài cuộc và ID không hợp lệ nhận `404` thống nhất theo `ADR-0006` `Q-S4-8`).
  - `POST /api/v1/rfqs/{rfq}/quotations` (`S4-03b` — hộ nuôi gửi báo giá đầu tiên V1 cho RFQ đang ở trạng thái `sent`; ngoại lệ trả `201` + `QuotationResource`, UI tải lại chi tiết RFQ).
  - `POST /api/v1/quotations/{quotation}/counter` (`S4-04` — thương lượng nhiều vòng: bên nhận đề xuất mới nhất gửi phiên bản điều chỉnh `V(n+1)`; ngoại lệ trả `201` + `QuotationResource`, UI tải lại chi tiết RFQ).
  - `POST /api/v1/quotations/{quotation}/reject` (`S4-05a` — bên nhận từ chối phiên bản đề xuất hiện hành, trả `200` + `RfqDetailResource`).
  - `POST /api/v1/rfqs/{rfq}/reject` (`S4-05a`, `Q-S4-15` — hộ nuôi từ chối RFQ ở trạng thái `sent` chưa có báo giá, trả `200` + `RfqDetailResource`).
  - `POST /api/v1/rfqs/{rfq}/cancel` (`S4-05a` — thương lái hủy RFQ đang hoạt động `sent`/`quoted`/`responding`, đóng báo giá `sent` trong cùng transaction, trả `200` + `RfqDetailResource`).
  - `POST /api/v1/quotations/{quotation}/confirm` (`S4-06a` — bên nhận chấp nhận phiên bản đề xuất hiện hành để chốt thỏa thuận `accepted`, trả `200` + `RfqDetailResource` kèm khối `agreement`).
- **Quy tắc phản hồi hành động (`ADR-0006` §18):** từ `S4-05a` trở đi, mọi endpoint hành động làm đổi trạng thái RFQ (bao gồm `reject`/`cancel` ở `S4-05a` và `confirm` ở `S4-06a`) trả **`200 OK` + `RfqDetailResource`** (kèm `quotations[]` đã cập nhật) + `message` tiếng Việt. Hai ngoại lệ đã hoàn thành trước đó là gửi báo giá đầu V1 (`POST /api/v1/rfqs/{rfq}/quotations`) và đề xuất lại (`POST /api/v1/quotations/{quotation}/counter`) trả `QuotationResource` (`201 Created`) và giao diện tải lại chi tiết sau hai thao tác đó.
- Cấu hình thời hạn hiệu lực, giới hạn vòng & rate limit (`Q9`, `Q-S4-3`, `Q-S4-11`, `backend/config/rfq.php`):
  - `RFQ_VALIDITY_DAYS` (mặc định `7` ngày)
  - `QUOTATION_VALIDITY_DAYS` (mặc định `3` ngày)
  - `RFQ_MAX_QUOTATION_VERSIONS` (mặc định `10` phiên bản/RFQ, tính cả V1; đạt tối đa chỉ chặn `counter`, bên nhận vẫn được `confirm`/`reject`)
  - **RÀNG BUỘC hạn hiệu lực (`ADR-0006` `Q-S4-11` — Phương án A):** `rfqs.expires_at` **chỉ chi phối** RFQ ở trạng thái `sent` (hạn gửi báo giá đầu V1). Khi tạo báo giá, `quotations.valid_until = now + QUOTATION_VALIDITY_DAYS` (không cắt theo `rfqs.expires_at`, không sửa `rfqs.expires_at`). Khi RFQ đã `quoted` hoặc `responding`, hạn hiệu lực là `valid_until` của báo giá còn hiệu lực (`status = "sent"`) mới nhất — các lát `S4-04`, `S4-05a`, `S4-05b`, `S4-06a` **bắt buộc** kiểm tra theo `quotations.valid_until`, không theo `rfqs.expires_at`.
  - Rate limit tạo RFQ (`throttle:rfq-create`): `RFQ_CREATE_MAX_ATTEMPTS` (mặc định `30`) / `RFQ_CREATE_DECAY_MINUTES` (mặc định `10`).
  - Rate limit đọc RFQ (`throttle:rfq-read`): `RFQ_READ_MAX_ATTEMPTS` (mặc định `120`) / `RFQ_READ_DECAY_MINUTES` (mặc định `1`).
  - Rate limit gửi báo giá / đề xuất lại (`throttle:rfq-negotiate`): `RFQ_NEGOTIATE_MAX_ATTEMPTS` (mặc định `30`) / `RFQ_NEGOTIATE_DECAY_MINUTES` (mặc định `10`).
  - Rate limit hành động kết thúc (`throttle:rfq-action`): `RFQ_ACTION_MAX_ATTEMPTS` (mặc định `60`) / `RFQ_ACTION_DECAY_MINUTES` (mặc định `10`).

## Endpoint summary

| Method | Path | Auth & Role | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/rfqs` | `TRADER` hoặc `FARMER` (`active`) + `throttle:rfq-read` | Danh sách RFQ theo vai trò (lọc, phân trang) | `200` | `401`, `403`, `422`, `429` |
| `GET` | `/api/v1/rfqs/{rfq}` | `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`) + `throttle:rfq-read` | Xem chi tiết một RFQ kèm lịch sử báo giá | `200` | `401`, `403`, `404`, `429` |
| `POST` | `/api/v1/rfqs` | `TRADER` (`active`) + `throttle:rfq-create` | Tạo và gửi RFQ cho tin nguồn cung `open` | `201` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/rfqs/{rfq}/quotations` | `FARMER` chủ `seller_farm` (`active`) + `throttle:rfq-negotiate` | Hộ nuôi gửi báo giá đầu tiên (V1) cho RFQ `sent` | `201` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/quotations/{quotation}/counter` | `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`, đúng lượt nhận) + `throttle:rfq-negotiate` | Gửi đề xuất điều chỉnh phiên bản mới `V(n+1)` | `201` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/quotations/{quotation}/reject` | `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`, đúng lượt nhận) + `throttle:rfq-action` | Từ chối đề xuất hiện hành (`rejected`) và kết thúc RFQ | `200` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/rfqs/{rfq}/reject` | `FARMER` chủ `seller_farm` (`active`) + `throttle:rfq-action` | Hộ nuôi từ chối RFQ đang ở `sent` (chưa có báo giá) | `200` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/rfqs/{rfq}/cancel` | `TRADER` chủ RFQ (`active`) + `throttle:rfq-action` | Thương lái hủy RFQ đang hoạt động (`sent`/`quoted`/`responding`) | `200` | `401`, `403`, `404`, `409`, `422`, `429` |
| `POST` | `/api/v1/quotations/{quotation}/confirm` | `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`, đúng lượt nhận) + `throttle:rfq-action` | Chốt thỏa thuận (`accepted`) từ phiên bản báo giá hiện hành | `200` | `401`, `403`, `404`, `409`, `429` |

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
      "deadline_at": "2026-12-20T03:30:00.000000Z",
      "sent_at": "2026-12-17T03:00:00.000000Z",
      "created_at": "2026-12-17T03:00:00.000000Z",
      "updated_at": "2026-12-17T03:00:00.000000Z",
      "viewer_side": "buyer",
      "turn": "buyer",
      "latest_quotation": {
        "id": 7,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1390000,
        "quantity_kg": "45.500",
        "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
        "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
        "delivery_date": "2026-12-21",
        "note": "Tôm khỏe, đóng thùng oxy",
        "valid_until": "2026-12-20T03:30:00.000000Z",
        "status": "sent",
        "proposed_by": {
          "id": 3,
          "full_name": "Nguyễn Văn Hải"
        },
        "responded_at": null,
        "created_at": "2026-12-17T03:30:00.000000Z"
      },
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
- Giá trị `turn`: `"seller"` (`sent`, `responding`), `"buyer"` (`quoted`), `null` (`new`, `accepted`, `rejected`, `expired`, `cancelled`, **hoặc khi `is_expired = true`** dù cron chưa kịp quét — `S4-05b` Phương án A).
- **Trạng thái quá hạn khi cron chưa quét (`S4-05b`):**
  - `status`: luôn là giá trị **thật trong DB** (`sent`/`quoted`/`responding` trước khi cron chạy, `expired` sau khi cron chạy).
  - `is_expired` (`bool`): `true` nếu `status = "expired"` hoặc `deadline_at <= now` (theo `Q-S4-11`); ngược lại `false`.
  - `display_status` (`string`): `"expired"` khi `is_expired = true`, ngược lại bằng `status` — giao diện dùng trường này để hiển thị nhãn trạng thái tức thì không phải đợi cron.
  - `deadline_at`: **giữ nguyên mốc đã qua** (không về `null`) trong khoảng trễ trước khi cron quét để giao diện hiển thị *"Hết hạn lúc ..."*; chỉ về `null` sau khi `status` chuyển hẳn sang `expired` (lúc đó `closed_at` ghi thời điểm đóng).
  - **Lưu ý bộ lọc `?status=expired`:** lọc theo giá trị **`rfqs.status` thật trong DB** (không bao gồm bản ghi quá hạn chưa kịp quét). Độ trễ tối đa của scheduler là **5 phút** (`everyFiveMinutes()`).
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
    "deadline_at": "2026-12-20T03:30:00.000000Z",
    "note": "Cần hàng tươi đóng thùng oxy lúc 5h sáng",
    "status": "quoted",
    "sent_at": "2026-12-17T03:00:00.000000Z",
    "created_at": "2026-12-17T03:00:00.000000Z",
    "updated_at": "2026-12-17T03:00:00.000000Z",
    "viewer_side": "buyer",
    "turn": "buyer",
    "agreement": null,
    "quotations": [
      {
        "id": 7,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1390000,
        "quantity_kg": "45.500",
        "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
        "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
        "delivery_date": "2026-12-21",
        "note": "Tôm khỏe, đóng thùng oxy",
        "valid_until": "2026-12-20T03:30:00.000000Z",
        "status": "sent",
        "proposed_by": {
          "id": 3,
          "full_name": "Nguyễn Văn Hải"
        },
        "responded_at": null,
        "created_at": "2026-12-17T03:30:00.000000Z"
      }
    ],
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

- `deadline_at` (UTC/ISO-8601): `sent` → `rfqs.expires_at`; `quoted`/`responding` → `valid_until` của báo giá còn hiệu lực (`status = "sent"`) mới nhất; trạng thái kết thúc (`accepted`/`rejected`/`expired`/`cancelled`) và `new` → `null`.
- `agreement` luôn là `null` trong `S4-02b`/`S4-03b` (sẽ được điền ở `S4-06a`/`S4-06b`).
- Mọi lỗi (`401`, `403`, `404`, `429`) trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## `POST /api/v1/rfqs/{rfq}/quotations` — Hộ nuôi gửi báo giá đầu tiên V1 (`S4-03b`, `US15`, `FR29`, `BR12`)

### Quy tắc nghiệp vụ & phân quyền (`ADR-0006` `Q-S4-2`, `Q-S4-5`, `Q-S4-6`, `Q-S4-8`, `Q-S4-11`)
- Chỉ tài khoản `FARMER` ở trạng thái `active` và là chủ hộ (`seller_farm_id`) của RFQ được gọi endpoint này (`throttle:rfq-negotiate`, mặc định `30` lượt/`10` phút/user).
- `TRADER` (kể cả chủ RFQ), `CUSTOMER`, `ADMIN` và tài khoản `locked`/`pending` nhận **`403`** ngay tại middleware vai trò; chưa đăng nhập nhận **`401`**.
- `FARMER` khác, `FARMER` chưa tạo hồ sơ hộ, `{rfq}` không phải số nguyên dương (`abc`, `0`, `-1`, `1.5`) hoặc không tồn tại đều nhận cùng **`404`** `{"message": "Không tìm thấy dữ liệu yêu cầu."}`.
- Thực thi trong `DB::transaction` theo thứ tự khóa `rfqs → supply_listings`:
  - RFQ phải ở trạng thái `sent` (gửi trùng lần hai khi RFQ đã chuyển `quoted`, hoặc bất kỳ trạng thái nào khác `sent`, đều trả **`409`**; khóa DB `uq_quote_version` cũng được ánh xạ từ MySQL `1062` sang **`409`**).
  - RFQ chưa hết hạn (`expires_at > now`, biên bằng coi là đã hết hạn → **`409`**).
  - Tin đăng phải ở trạng thái `open` và tin đăng/hộ nuôi chưa bị xóa mềm (`Q-S4-5(a)` → không đạt trả **`409`**).
  - `quantity_kg` không được vượt `listing.available_quantity_kg` hiện tại (so sánh bằng `DecimalQuantity`, `Q-S4-6` → vượt trả **`422`** kèm thông báo nêu rõ khối lượng còn lại).
  - Server tự đặt `version_no = 1`, `proposer_side = "seller"`, `proposed_by = user.id`, `status = "sent"`, `valid_until = now + quotation_validity_days` (Phương án A `Q-S4-11`: không cắt theo `rfqs.expires_at`, không sửa `rfqs.expires_at`), chuyển `rfqs.status` từ `sent → quoted` và ghi `audit_logs` (`action = quotation.create`, `entity_type = quotation`, không lưu văn bản tự do `note`/`delivery_terms`/`payment_terms`).

### Request body (JSON)

```json
{
  "unit_price": 1390000,
  "quantity_kg": "45.500",
  "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
  "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
  "delivery_date": "2026-12-21",
  "note": "Tôm khỏe, đóng thùng oxy"
}
```

| Trường | Bắt buộc | Quy tắc |
|---|---|---|
| `unit_price` | Có | Số nguyên dương `1..999999999999999` (VNĐ/kg) |
| `quantity_kg` | Có | Chuỗi thập phân `/^\d{1,9}(?:\.\d{1,3})?$/` (hoặc số nguyên), `> 0.000` và `<= listing.available_quantity_kg` hiện tại |
| `delivery_terms` | Không | Chuỗi tối đa `500` ký tự (trim; toàn khoảng trắng → `null`) |
| `payment_terms` | Không | Chuỗi tối đa `500` ký tự (trim; toàn khoảng trắng → `null`; chỉ mô tả điều kiện ngoại tuyến, không xử lý tiền — `BR18`/`BR27`) |
| `delivery_date` | Không | Chuỗi ngày `Y-m-d`, `>= today` theo timezone ứng dụng hoặc `null` |
| `note` | Không | Chuỗi tối đa `1000` ký tự (trim; toàn khoảng trắng → `null`) |

### Response `201 Created`

```json
{
  "data": {
    "id": 7,
    "rfq_id": 12,
    "version_no": 1,
    "proposer_side": "seller",
    "unit_price": 1390000,
    "quantity_kg": "45.500",
    "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
    "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
    "delivery_date": "2026-12-21",
    "note": "Tôm khỏe, đóng thùng oxy",
    "valid_until": "2026-12-22T03:00:00.000000Z",
    "status": "sent",
    "proposed_by": {
      "id": 3,
      "full_name": "Nguyễn Văn Hải"
    },
    "responded_at": null,
    "created_at": "2026-12-19T03:00:00.000000Z"
  },
  "message": "Gửi báo giá thành công."
}
```

### Mã lỗi & thông báo tiếng Việt tiêu biểu

| HTTP | Tình huống | Thông báo mẫu |
|---|---|---|
| `401` | Chưa đăng nhập / token hết hạn | `"Vui lòng đăng nhập để tiếp tục."` |
| `403` | `TRADER`/`CUSTOMER`/`ADMIN` hoặc tài khoản `locked`/`pending` | `"Bạn không có quyền thực hiện thao tác này."` |
| `404` | `FARMER` khác, chưa có hộ, `{rfq}` sai định dạng hoặc không tồn tại | `"Không tìm thấy dữ liệu yêu cầu."` |
| `409` | Gửi trùng lần hai (RFQ đã `quoted`) hoặc RFQ không ở trạng thái `sent` | `"Yêu cầu báo giá không còn ở trạng thái chờ gửi báo giá đầu tiên."` |
| `409` | RFQ đã hết hạn (`expires_at <= now`) | `"Yêu cầu báo giá đã hết hạn, không thể gửi báo giá."` |
| `409` | Tin đăng không còn `open` hoặc tin/hộ nuôi đã xóa mềm | `"Nguồn cung hiện không ở trạng thái đang mở giao dịch."` |
| `422` | `quantity_kg` vượt `listing.available_quantity_kg` hoặc trường không hợp lệ | `"Số lượng báo giá không được vượt quá khối lượng còn lại của nguồn cung (80.000 kg)."` |
| `429` | Vượt `throttle:rfq-negotiate` | `"Bạn đã thực hiện thao tác thương lượng quá nhiều lần. Vui lòng thử lại sau ít phút."` |

- Không lộ SĐT, email, địa chỉ, tọa độ bè nuôi hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).
- Mọi lỗi trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## Nhóm endpoint Từ chối & Hủy (`S4-05a`, `FR31`, `US16`, `US17`, `throttle:rfq-action`)

> **Trường mới trong Resource (`S4-05a`):**
> - `RfqSummaryResource` và `RfqDetailResource` bổ sung `close_reason` (`string|null`), `closed_at` (`UTC ISO|null`), và `closed_by_side` (`"buyer" | "seller" | null`, suy ra từ `closed_by`; **KHÔNG** trả `closed_by` user id). Khi kết thúc, `deadline_at = null` và `turn = null`.
> - `QuotationResource` bổ sung `reject_reason` (`string|null`).
> - **Ngữ nghĩa hiển thị cho giao diện:** một phiên bản báo giá có `status = "rejected"` và `reject_reason = null` nằm dưới RFQ có `status = "cancelled"` nghĩa là **báo giá đó bị đóng cùng yêu cầu** khi thương lái hủy RFQ; giao diện hiển thị lý do từ trường `rfq.close_reason`.

### 1. `POST /api/v1/quotations/{quotation}/reject` — Bên nhận từ chối đề xuất hiện hành
- **Quyền:** `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`), bắt buộc là bên **nhận** `{quotation}`. `CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; người ngoài cuộc / ID sai → `404`.
- **Body:** `{"reason": "..."}` — bắt buộc, chuỗi `trim`, độ dài **`5–500` ký tự** (`422` nếu thiếu/trắng/`< 5`/`> 500`).
- **Quy tắc & thứ tự báo lỗi `409` cố định (khóa `rfqs` PK → `quotations` PK; KHÔNG khóa `supply_listings` theo `Q-S4-5(c)`; KHÔNG chặn ở `max_quotation_versions` theo `Q-S4-3`):**
  1. `(i)` RFQ không ở `{quoted, responding}` → `409` `"Yêu cầu báo giá không còn trong trạng thái thương lượng."`
  2. `(ii)` `{quotation}` không ở `status = "sent"` → `409` `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."`
  3. `(iii)` Sai lượt (bên gửi tự từ chối bản của mình) → `409` `"Chưa đến lượt bạn phản hồi đề xuất này."`
  4. `(iv)` Quá hạn (`target.valid_until <= now`, `Q-S4-11`) → `409` `"Đề xuất báo giá đã hết hạn, không thể từ chối."`
- **Hiệu ứng:** `{quotation}` `sent → rejected` (`responded_by/at`, `reject_reason = reason`), `rfq` `→ rejected` (`closed_by`, `close_reason = reason`, `closed_at`), audit `quotation.reject` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã từ chối đề xuất báo giá."`).

### 2. `POST /api/v1/rfqs/{rfq}/reject` — Hộ nuôi từ chối RFQ ở trạng thái `sent` (`Q-S4-15`)
- **Quyền:** chỉ `FARMER` chủ `seller_farm` (`active`). `TRADER`/`CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; `FARMER` khác / chưa có hộ / ID sai → `404`.
- **Body:** `{"reason": "..."}` — bắt buộc, chuỗi `trim`, độ dài **`5–500` ký tự** (`422` nếu không hợp lệ).
- **Quy tắc & thứ tự báo lỗi `409` cố định (chỉ khóa `rfqs` PK; không khóa `supply_listings` theo `Q-S4-5(c)`):**
  1. `(i)` RFQ không ở `sent` → `409` `"Yêu cầu báo giá không còn ở trạng thái chờ phản hồi ban đầu."`
  2. `(ii)` Quá hạn (`rfqs.expires_at <= now`) → `409` `"Yêu cầu báo giá đã hết hạn, không thể từ chối."`
- **Hiệu ứng:** `rfq` `sent → rejected` (`closed_by`, `close_reason = reason`, `closed_at`), audit `rfq.reject` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã từ chối yêu cầu báo giá."`).

### 3. `POST /api/v1/rfqs/{rfq}/cancel` — Thương lái hủy RFQ đang hoạt động
- **Quyền:** chỉ `TRADER` chủ RFQ (`active`). `FARMER`/`CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; `TRADER` khác / ID sai → `404`.
- **Body:** `{"reason": "..."}` — tùy chọn (`nullable`, `trim`, trắng → `null`, tối đa **`500` ký tự**; `> 500` → `422`).
- **Quy tắc & thứ tự báo lỗi `409` cố định (khóa `rfqs` PK → nếu `quoted`/`responding`, đọc thường tìm `id` báo giá `sent` rồi khóa theo PK và kiểm lại `status = 'sent'`; không khóa `supply_listings` theo `Q-S4-5(c)`):**
  1. `(i)` RFQ đã kết thúc (`accepted`/`rejected`/`expired`/`cancelled`) → `409` `"Yêu cầu báo giá đã kết thúc, không thể hủy."`
  2. `(ii)` Quá hạn theo mốc hiện hành (`sent`: `rfqs.expires_at <= now`; `quoted`/`responding`: `activeQuotation.valid_until <= now`, `Q-S4-11`) → `409` `"Yêu cầu báo giá đã hết hạn, không thể hủy."`
- **Hiệu ứng (bảo toàn bất biến 0 quotation `sent` dưới RFQ kết thúc):**
  - `rfq` `→ cancelled` (`closed_by = buyer.id`, `close_reason = reason`, `closed_at = now`).
  - Nếu có báo giá `sent` đang chờ: đóng thành **`rejected`** (`reject_reason = null`) nếu báo giá của hộ nuôi (`quoted`), hoặc **`withdrawn`** (`reject_reason = null`) nếu báo giá của chính thương lái (`responding`).
  - Ghi audit `rfq.cancel` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã hủy yêu cầu báo giá."`).

### Response `200 OK` mẫu (`POST /api/v1/quotations/{quotation}/reject`)

```json
{
  "data": {
    "id": 12,
    "code": "RFQ-20261219-REJ001",
    "status": "rejected",
    "deadline_at": null,
    "close_reason": "Giá hiện tại cao hơn mức thu mua dự kiến của vựa.",
    "closed_at": "2026-12-19T10:00:00.000000Z",
    "closed_by_side": "buyer",
    "viewer_side": "buyer",
    "turn": null,
    "agreement": null,
    "quotations": [
      {
        "id": 7,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1500000,
        "quantity_kg": "30.000",
        "status": "rejected",
        "reject_reason": "Giá hiện tại cao hơn mức thu mua dự kiến của vựa.",
        "responded_at": "2026-12-19T10:00:00.000000Z"
      }
    ]
  },
  "message": "Đã từ chối đề xuất báo giá."
}
```

- Rate limit `429` (`throttle:rfq-action`): `{"message": "Bạn đã thực hiện thao tác trên yêu cầu báo giá quá nhiều lần. Vui lòng thử lại sau ít phút."}`.
- Không lộ `closed_by` (user id), SĐT, email, địa chỉ, tọa độ bè nuôi hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).
- Mọi lỗi trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## Cron & Hết hạn tự động (`S4-05b`, `rfq:expire-stale`)

### 1. Lệnh Artisan & hành vi xử lý
- **Lệnh:** `php artisan rfq:expire-stale` (tùy chọn nội bộ `--trigger=command|schedule`, mặc định `command`).
- **Đăng ký lịch ([backend/routes/console.php](../backend/routes/console.php)):**
  ```php
  Schedule::command('rfq:expire-stale --trigger=schedule')
      ->everyFiveMinutes()
      ->withoutOverlapping(10);
  ```
- **Hai nhóm quét theo `chunkById(100)` (tuân `Q-S4-11` và 3 luật khóa `ADR-0006` §15 — xử lý TỪNG RFQ trong giao dịch riêng, cấm `UPDATE` hàng loạt, không khóa `supply_listings`):**
  1. **Nhóm 1 (`sent`):** `rfqs.status = 'sent'` và `expires_at <= now` → khóa `rfqs` theo PK, cập nhật `status = 'expired'`, `closed_by = NULL`, `close_reason = NULL`, `closed_at = now`, ghi audit `rfq.expire` (`actor_user_id = NULL`, `trigger`).
  2. **Nhóm 2 (`quoted`/`responding`):** `quotations.status = 'sent'` và `valid_until <= now` (KHÔNG xét `rfqs.expires_at`) → khóa `rfqs` theo PK rồi khóa `quotations` theo PK, chuyển cả báo giá và RFQ sang `expired` (`closed_by = NULL`, `closed_at = now`), ghi cả 2 audit `quotation.expire` và `rfq.expire` (`actor_user_id = NULL`, `trigger`) trong cùng transaction.
- **Cách ly lỗi & mã thoát:** lỗi ở 1 RFQ rollback riêng RFQ đó, ghi `Log::error` có cấu trúc (không log nội dung `note`/`reason`), tiếp tục hết lô và in tóm tắt (`expired_rfqs`, `expired_quotations`, `skipped`, `failed`). Trả exit code **`0`** (`Command::SUCCESS`) khi `failed = 0`, trả **`1`** (`Command::FAILURE`) khi `failed > 0`.
- **Cơ chế chống chạy chồng (`withoutOverlapping(10)`):**
  - Cache driver: `database` ở môi trường dev (`CACHE_STORE=database` dùng bảng `cache_locks`), và shared cache store (`database` hoặc `redis`) ở production.
  - Khóa cache thời hạn ngắn (`10` phút) **chỉ để tránh chạy thừa lãng phí tài nguyên**; tính đúng đắn được bảo đảm hoàn toàn bởi khóa hàng PK trong CSDL (hai tiến trình chạy chồng vẫn an toàn, không ghi trùng `audit_logs`).

### 2. Cách chạy lịch ở máy dev & Crontab Linux mẫu
- **Môi trường dev (Windows/Linux):**
  - Chạy lịch liên tục cục bộ: `php artisan schedule:work`
  - Chạy 1 lượt ngay lập tức: `php artisan schedule:run` (thực thi tác vụ đến hạn theo phút chia hết cho 5) hoặc chạy trực tiếp `php artisan rfq:expire-stale`.
  - Xem danh sách lịch đã đăng ký: `php artisan schedule:list`.
- **Crontab Linux mẫu cho production** *(lưu ý `Q13`: nơi triển khai và hạ tầng chạy cron thực tế do chủ dự án quyết định ở `R-04`; không kèm cấu hình Docker/máy chủ trong lát này)*:
  ```cron
  * * * * * cd /path/to/sc-lobster/backend && php artisan schedule:run >> /dev/null 2>&1
  ```

---

## `POST /api/v1/quotations/{quotation}/confirm` — Chốt thỏa thuận (`S4-06a`, `US18`, `FR32`, `BR09`, `AC10`)

### Quy tắc nghiệp vụ, phân quyền & khóa (`ADR-0006` `Q1`, `Q2`, `Q-S4-3`, `Q-S4-5(b)`, `Q-S4-8`, `Q-S4-10`, `Q-S4-11`, `Q-S4-16`, §15 & §18)
- Chỉ tài khoản `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`) và **là bên NHẬN** phiên bản `{quotation}` hiện hành được phép chốt thỏa thuận (`throttle:rfq-action`, `60` lượt/`10` phút/user). Bên gửi **cấm tự chấp nhận** đề xuất của chính mình (`409`).
- Hành động `confirm` dẫn tới trạng thái **`accepted`** và **tách bạch hoàn toàn** với `POST /api/v1/orders/{order}/confirm` ở Sprint 5.
- Không yêu cầu trường body. Không tạo đơn hàng, không trừ `available_quantity_kg`, không đổi `supply_listings.status` (`Q1` — tồn kho chỉ trừ khi tạo đơn ở Sprint 5; giữa lúc chốt và lúc tạo đơn tồn kho chưa phản ánh thỏa thuận).
- Thực thi trong `DB::transaction` theo **thứ tự khóa toàn cục** `rfqs (PK) → supply_listings (PK) → quotations (PK)` (cấm `ORDER BY ... FOR UPDATE`), chốt chặn DB `uq_quote_one_accepted` (`1062 → 409`). **Không** chặn ở `max_quotation_versions` (`Q-S4-3`).
- **Thứ tự ưu tiên báo lỗi `409` cố định (`(i) → (vi)`):**
  1. `(i)` RFQ không ở `{quoted, responding}` → **`409`** `"Yêu cầu báo giá không còn trong trạng thái thương lượng."`
  2. `(ii)` `{quotation}` không ở `status = "sent"` (hoặc va chạm `uq_quote_one_accepted`) → **`409`** `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."`
  3. `(iii)` Sai lượt / bên gửi tự chấp nhận bản của chính mình → **`409`** `"Chưa đến lượt bạn phản hồi đề xuất này."`
  4. `(iv)` Quá hạn hiệu lực (`target.valid_until <= now`, `Q-S4-11`) → **`409`** `"Đề xuất báo giá đã hết hạn, không thể chấp nhận."`
  5. `(v)` Tin đăng `hidden`/`closed`/xóa mềm hoặc hộ nuôi xóa mềm (`Q-S4-5(b)`; cho phép `open`/`pending_review`/`sold_out`/`rejected`) → **`409`** `"Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể chốt thỏa thuận."`
  6. `(vi)` Tồn kho không đủ (`target.quantity_kg > listing.available_quantity_kg` so bằng `DecimalQuantity`, `Q1(a)`) → **`409`** `"Nguồn cung không còn đủ khối lượng để chốt thỏa thuận (còn lại :available kg)."`
- **Hiệu ứng:** `{quotation}` `sent → accepted` (`responded_by`, `responded_at`), `rfq` `→ accepted` (giữ `closed_by = null`, `close_reason = null`, `closed_at = null`), ghi `audit_logs` (`action = quotation.confirm`, `entity_type = quotation`, ghi đủ `proposed_by`, `responded_by`, `rfq_status` cũ & mới, `unit_price`, `quantity_kg`; không lưu văn bản tự do).

### Response `200 OK` (`RfqDetailResource` kèm khối `agreement`)

```json
{
  "data": {
    "id": 12,
    "code": "RFQ-20261220-CFM001",
    "status": "accepted",
    "display_status": "accepted",
    "is_expired": false,
    "deadline_at": null,
    "close_reason": null,
    "closed_at": null,
    "closed_by_side": null,
    "viewer_side": "buyer",
    "turn": null,
    "agreement": {
      "quotation_id": 8,
      "version_no": 1,
      "unit_price": 1380000,
      "quantity_kg": "45.500",
      "estimated_total_vnd": 62790000,
      "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
      "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
      "delivery_date": "2026-12-24",
      "proposed_by_side": "seller",
      "confirmed_by_side": "buyer",
      "confirmed_at": "2026-12-20T08:00:00.000000Z"
    },
    "quotations": [
      {
        "id": 8,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1380000,
        "quantity_kg": "45.500",
        "status": "accepted",
        "reject_reason": null,
        "responded_at": "2026-12-20T08:00:00.000000Z"
      }
    ]
  },
  "message": "Chốt thỏa thuận thành công."
}
```

- `agreement` được suy ra trực tiếp từ dòng `quotations` `accepted` (không lưu bản sao); `estimated_total_vnd` là số nguyên VNĐ tạm tính bằng `bcmath` theo `ROUND(quantity_kg * unit_price, 0)` (chỉ trả trong khối `agreement`; giá trị chính thức do cân thực tế ở Sprint 5).
- Không lộ liên hệ đối tác (`BR23` — chỉ mở ở `S4-06b` sau khi chốt `Q-S4-7`), tọa độ bè (`NFR15`) hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).

### Lưu ý cho giao diện (`S4-09`)
- Hành động `confirm` **không thể hoàn tác** (không có endpoint `withdraw` trong MVP — `Q-S4-4`, nguyên tắc điểm cuối `Q-S4-2`).
- Hộp xác nhận trước khi gọi `POST /api/v1/quotations/{quotation}/confirm` ở `S4-09` **BẮT BUỘC** hiển thị tóm tắt đầy đủ:
  - Đơn giá (`unit_price`)
  - Số lượng (`quantity_kg`)
  - Giá trị tạm tính (`estimated_total_vnd` — ghi rõ đây là giá trị tạm tính, giá trị chính thức sẽ tính theo khối lượng cân thực tế khi giao nhận ở bước đơn hàng)
  - Điều kiện giao nhận (`delivery_terms`) và điều kiện thanh toán ngoại tuyến (`payment_terms`)
  - Ngày giao dự kiến (`delivery_date`)
  - Cảnh báo rõ ràng rằng thao tác này là **cam kết thỏa thuận chính thức và không thể hoàn tác**.

---

## `POST /api/v1/quotations/{quotation}/counter` — Đề xuất điều chỉnh nhiều vòng (`S4-04`, `US16`, `US17`, `FR30`, `BR13`)

### Quy tắc nghiệp vụ, phân quyền & khóa (`ADR-0006` `Q-S4-2`, `Q-S4-3`, `Q-S4-5(b)`, `Q-S4-6`, `Q-S4-8`, `Q-S4-11`, `Q-S4-12`, `Q-S4-16`, §15)
- Chỉ tài khoản `TRADER` chủ RFQ (`buyer_id`) hoặc `FARMER` chủ hộ nuôi (`seller_farm_id`) ở trạng thái `active`, và **là bên NHẬN** của phiên bản `{quotation}`, được phép gọi (`throttle:rfq-negotiate`, mặc định `30` lượt/`10` phút/user).
- `CUSTOMER`, `ADMIN` và tài khoản `locked`/`pending` nhận **`403`** tại middleware vai trò; chưa đăng nhập nhận **`401`**.
- Người ngoài cuộc cùng vai trò (`TRADER` khác, `FARMER` khác, `FARMER` chưa có hộ), `{quotation}` không phải số nguyên dương (`abc`, `0`, `-1`) hoặc không tồn tại nhận cùng **`404`** `{"message": "Không tìm thấy dữ liệu yêu cầu."}` (`Q-S4-8`).
- Thực thi trong `DB::transaction` theo **3 luật khóa `ADR-0006` §15**: đọc cột bất biến `rfq_id` ngoài transaction → khóa dòng `rfqs` theo PK (mutex) → khóa `supply_listings` theo PK → khóa bản ghi `{quotation}` mục tiêu theo PK (`WHERE id = ? AND rfq_id = ? FOR UPDATE`, cấm `ORDER BY ... FOR UPDATE`). Dựa trên bất biến máy trạng thái (chỉ phiên bản mới nhất mới ở `status = "sent"`), `version_no` mới = `target.version_no + 1`, chốt chặn DB `uq_quote_version` (`1062 → 409`).
- **Thứ tự ưu tiên kiểm tra lỗi bắt buộc (`(i) → (viii)`):**
  1. `(i)` RFQ không ở `{quoted, responding}` → **`409`** `"Yêu cầu báo giá không còn trong trạng thái thương lượng."`
  2. `(ii)` `{quotation}` không ở `status = "sent"` (không còn là phiên bản mới nhất / đã phản hồi — `Q-S4-16`) → **`409`** `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."`
  3. `(iii)` Sai lượt (bên vừa gửi tự counter phiên bản của chính mình hoặc không khớp trạng thái lượt của RFQ) → **`409`** `"Chưa đến lượt bạn phản hồi đề xuất này."`
  4. `(iv)` Quá hạn hiệu lực theo `Q-S4-11` Phương án A (`target.valid_until <= now`, **KHÔNG** xét `rfqs.expires_at`) → **`409`** `"Đề xuất báo giá đã hết hạn, không thể đề xuất lại."`
  5. `(v)` Đạt giới hạn số phiên bản `config('rfq.max_quotation_versions', 10)` (`Q-S4-3`; đạt tối đa chỉ chặn `counter`, bên nhận vẫn được `confirm`/`reject`; hạ cấu hình thấp hơn số phiên bản cũ không sửa dữ liệu cũ) → **`409`** `"Yêu cầu báo giá đã đạt giới hạn tối đa :max phiên bản thương lượng. Bạn chỉ có thể chấp nhận hoặc từ chối đề xuất hiện tại."`
  6. `(vi)` Nguồn cung không còn khả dụng theo `Q-S4-5(b)`: chỉ chặn **`409`** khi tin đăng ở `hidden`, `closed`, tin đã xóa mềm hoặc hộ nuôi đã xóa mềm (**cho phép** tiếp tục thương lượng khi tin đang ở `open`, `pending_review`, `sold_out`, `rejected`) → **`409`** `"Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể tiếp tục đề xuất lại."`
  7. `(vii)` `quantity_kg > listing.available_quantity_kg` hiện tại (so sánh bằng `DecimalQuantity`, `Q-S4-6`) → **`422`** (`errors.quantity_kg` nêu rõ khối lượng còn lại).
  8. `(viii)` Đề xuất lại giống hệt phiên bản mục tiêu trên 5 trường thương mại (`unit_price`, `quantity_kg`, `delivery_terms`, `payment_terms`, `delivery_date`) sau chuẩn hóa (`trim`, chuỗi rỗng = `null`, `DecimalQuantity`); `note` **không** tham gia so sánh (`Q-S4-12`) → **`422`** (`errors.proposal` hướng người dùng sang thao tác "Chấp nhận").
- **Hiệu ứng trong cùng transaction:** phiên bản mục tiêu chuyển `sent → countered` (gán `responded_by`, `responded_at`, giữ nguyên 100% nội dung thương mại bất biến); tạo phiên bản mới `V(n+1)` (`proposer_side = buyer|seller`, `status = "sent"`, `valid_until = now + QUOTATION_VALIDITY_DAYS`); `rfqs.status` đổi `quoted → responding` (nếu thương lái đề xuất lại) hoặc `responding → quoted` (nếu hộ nuôi đề xuất lại); ghi `audit_logs` (`action = quotation.counter`, `entity_type = quotation`, không lưu văn bản tự do `note`/`delivery_terms`/`payment_terms`).

### Request body (JSON)
Giống hợp đồng body của `POST /api/v1/rfqs/{rfq}/quotations` (`unit_price`, `quantity_kg`, `delivery_terms`, `payment_terms`, `delivery_date`, `note`). Mọi trường hệ thống (`rfq_id`, `version_no`, `proposer_side`, `proposed_by`, `status`, `valid_until`, `responded_by`, `responded_at`) do server kiểm soát và bỏ qua nếu client gửi.

### Response `201 Created`

```json
{
  "data": {
    "id": 8,
    "rfq_id": 12,
    "version_no": 2,
    "proposer_side": "buyer",
    "unit_price": 1360000,
    "quantity_kg": "45.500",
    "delivery_terms": "Giao sáng sớm tại bến Xuân Đài lúc 5h",
    "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
    "delivery_date": "2026-12-21",
    "note": "Đề xuất giảm nhẹ đơn giá cho đơn lớn",
    "valid_until": "2026-12-22T05:00:00.000000Z",
    "status": "sent",
    "proposed_by": {
      "id": 5,
      "full_name": "Nguyễn Văn Thương Lái"
    },
    "responded_at": null,
    "created_at": "2026-12-19T05:00:00.000000Z"
  },
  "message": "Gửi đề xuất điều chỉnh thành công."
}
```

### Mã lỗi & thông báo tiếng Việt tiêu biểu

| HTTP | Tình huống | Thông báo mẫu |
|---|---|---|
| `401` | Chưa đăng nhập / token hết hạn | `"Vui lòng đăng nhập để tiếp tục."` |
| `403` | `CUSTOMER`/`ADMIN` hoặc tài khoản `locked`/`pending` | `"Bạn không có quyền thực hiện thao tác này."` |
| `404` | Người ngoài cuộc (`TRADER`/`FARMER` khác, `FARMER` chưa có hộ), `{quotation}` sai định dạng hoặc không tồn tại | `"Không tìm thấy dữ liệu yêu cầu."` |
| `409` | `(i)` RFQ không ở `quoted`/`responding` | `"Yêu cầu báo giá không còn trong trạng thái thương lượng."` |
| `409` | `(ii)` Phiên bản không còn ở `sent` / đã có đề xuất mới hơn / va chạm `uq_quote_version` | `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."` |
| `409` | `(iii)` Bên vừa gửi tự counter phiên bản của mình / sai lượt | `"Chưa đến lượt bạn phản hồi đề xuất này."` |
| `409` | `(iv)` `target.valid_until <= now` | `"Đề xuất báo giá đã hết hạn, không thể đề xuất lại."` |
| `409` | `(v)` Đạt `rfq.max_quotation_versions` | `"Yêu cầu báo giá đã đạt giới hạn tối đa 10 phiên bản thương lượng. Bạn chỉ có thể chấp nhận hoặc từ chối đề xuất hiện tại."` |
| `409` | `(vi)` Tin đăng `hidden`/`closed`/xóa mềm hoặc hộ nuôi đã xóa mềm | `"Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể tiếp tục đề xuất lại."` |
| `422` | `(vii)` `quantity_kg` vượt `listing.available_quantity_kg` | `"Số lượng báo giá không được vượt quá khối lượng còn lại của nguồn cung (80.000 kg)."` |
| `422` | `(viii)` Giống hệt phiên bản hiện tại trên 5 trường thương mại | `"Đề xuất mới giống hệt phiên bản hiện tại. Nếu đồng ý các điều kiện này, vui lòng chọn \"Chấp nhận\"."` |
| `429` | Vượt `throttle:rfq-negotiate` | `"Bạn đã thực hiện thao tác thương lượng quá nhiều lần. Vui lòng thử lại sau ít phút."` |

- Không lộ SĐT, email, địa chỉ, tọa độ bè nuôi hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).
- Mọi lỗi trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## Nhóm endpoint Từ chối & Hủy (`S4-05a`, `FR31`, `US16`, `US17`, `throttle:rfq-action`)

> **Trường mới trong Resource (`S4-05a`):**
> - `RfqSummaryResource` và `RfqDetailResource` bổ sung `close_reason` (`string|null`), `closed_at` (`UTC ISO|null`), và `closed_by_side` (`"buyer" | "seller" | null`, suy ra từ `closed_by`; **KHÔNG** trả `closed_by` user id). Khi kết thúc, `deadline_at = null` và `turn = null`.
> - `QuotationResource` bổ sung `reject_reason` (`string|null`).
> - **Ngữ nghĩa hiển thị cho giao diện:** một phiên bản báo giá có `status = "rejected"` và `reject_reason = null` nằm dưới RFQ có `status = "cancelled"` nghĩa là **báo giá đó bị đóng cùng yêu cầu** khi thương lái hủy RFQ; giao diện hiển thị lý do từ trường `rfq.close_reason`.

### 1. `POST /api/v1/quotations/{quotation}/reject` — Bên nhận từ chối đề xuất hiện hành
- **Quyền:** `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`), bắt buộc là bên **nhận** `{quotation}`. `CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; người ngoài cuộc / ID sai → `404`.
- **Body:** `{"reason": "..."}` — bắt buộc, chuỗi `trim`, độ dài **`5–500` ký tự** (`422` nếu thiếu/trắng/`< 5`/`> 500`).
- **Quy tắc & thứ tự báo lỗi `409` cố định (khóa `rfqs` PK → `quotations` PK; KHÔNG khóa `supply_listings` theo `Q-S4-5(c)`; KHÔNG chặn ở `max_quotation_versions` theo `Q-S4-3`):**
  1. `(i)` RFQ không ở `{quoted, responding}` → `409` `"Yêu cầu báo giá không còn trong trạng thái thương lượng."`
  2. `(ii)` `{quotation}` không ở `status = "sent"` → `409` `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."`
  3. `(iii)` Sai lượt (bên gửi tự từ chối bản của mình) → `409` `"Chưa đến lượt bạn phản hồi đề xuất này."`
  4. `(iv)` Quá hạn (`target.valid_until <= now`, `Q-S4-11`) → `409` `"Đề xuất báo giá đã hết hạn, không thể từ chối."`
- **Hiệu ứng:** `{quotation}` `sent → rejected` (`responded_by/at`, `reject_reason = reason`), `rfq` `→ rejected` (`closed_by`, `close_reason = reason`, `closed_at`), audit `quotation.reject` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã từ chối đề xuất báo giá."`).

### 2. `POST /api/v1/rfqs/{rfq}/reject` — Hộ nuôi từ chối RFQ ở trạng thái `sent` (`Q-S4-15`)
- **Quyền:** chỉ `FARMER` chủ `seller_farm` (`active`). `TRADER`/`CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; `FARMER` khác / chưa có hộ / ID sai → `404`.
- **Body:** `{"reason": "..."}` — bắt buộc, chuỗi `trim`, độ dài **`5–500` ký tự** (`422` nếu không hợp lệ).
- **Quy tắc & thứ tự báo lỗi `409` cố định (chỉ khóa `rfqs` PK; không khóa `supply_listings` theo `Q-S4-5(c)`):**
  1. `(i)` RFQ không ở `sent` → `409` `"Yêu cầu báo giá không còn ở trạng thái chờ phản hồi ban đầu."`
  2. `(ii)` Quá hạn (`rfqs.expires_at <= now`) → `409` `"Yêu cầu báo giá đã hết hạn, không thể từ chối."`
- **Hiệu ứng:** `rfq` `sent → rejected` (`closed_by`, `close_reason = reason`, `closed_at`), audit `rfq.reject` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã từ chối yêu cầu báo giá."`).

### 3. `POST /api/v1/rfqs/{rfq}/cancel` — Thương lái hủy RFQ đang hoạt động
- **Quyền:** chỉ `TRADER` chủ RFQ (`active`). `FARMER`/`CUSTOMER`/`ADMIN`/`locked`/`pending` → `403`; `TRADER` khác / ID sai → `404`.
- **Body:** `{"reason": "..."}` — tùy chọn (`nullable`, `trim`, trắng → `null`, tối đa **`500` ký tự**; `> 500` → `422`).
- **Quy tắc & thứ tự báo lỗi `409` cố định (khóa `rfqs` PK → nếu `quoted`/`responding`, đọc thường tìm `id` báo giá `sent` rồi khóa theo PK và kiểm lại `status = 'sent'`; không khóa `supply_listings` theo `Q-S4-5(c)`):**
  1. `(i)` RFQ đã kết thúc (`accepted`/`rejected`/`expired`/`cancelled`) → `409` `"Yêu cầu báo giá đã kết thúc, không thể hủy."`
  2. `(ii)` Quá hạn theo mốc hiện hành (`sent`: `rfqs.expires_at <= now`; `quoted`/`responding`: `activeQuotation.valid_until <= now`, `Q-S4-11`) → `409` `"Yêu cầu báo giá đã hết hạn, không thể hủy."`
- **Hiệu ứng (bảo toàn bất biến 0 quotation `sent` dưới RFQ kết thúc):**
  - `rfq` `→ cancelled` (`closed_by = buyer.id`, `close_reason = reason`, `closed_at = now`).
  - Nếu có báo giá `sent` đang chờ: đóng thành **`rejected`** (`reject_reason = null`) nếu báo giá của hộ nuôi (`quoted`), hoặc **`withdrawn`** (`reject_reason = null`) nếu báo giá của chính thương lái (`responding`).
  - Ghi audit `rfq.cancel` (không lưu văn bản lý do). Trả **`200 OK`** + `RfqDetailResource` (`message: "Đã hủy yêu cầu báo giá."`).

### Response `200 OK` mẫu (`POST /api/v1/quotations/{quotation}/reject`)

```json
{
  "data": {
    "id": 12,
    "code": "RFQ-20261219-REJ001",
    "status": "rejected",
    "deadline_at": null,
    "close_reason": "Giá hiện tại cao hơn mức thu mua dự kiến của vựa.",
    "closed_at": "2026-12-19T10:00:00.000000Z",
    "closed_by_side": "buyer",
    "viewer_side": "buyer",
    "turn": null,
    "agreement": null,
    "quotations": [
      {
        "id": 7,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1500000,
        "quantity_kg": "30.000",
        "status": "rejected",
        "reject_reason": "Giá hiện tại cao hơn mức thu mua dự kiến của vựa.",
        "responded_at": "2026-12-19T10:00:00.000000Z"
      }
    ]
  },
  "message": "Đã từ chối đề xuất báo giá."
}
```

- Rate limit `429` (`throttle:rfq-action`): `{"message": "Bạn đã thực hiện thao tác trên yêu cầu báo giá quá nhiều lần. Vui lòng thử lại sau ít phút."}`.
- Không lộ `closed_by` (user id), SĐT, email, địa chỉ, tọa độ bè nuôi hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).
- Mọi lỗi trả JSON tiếng Việt kể cả khi thiếu header `Accept: application/json`.

---

## Cron & Hết hạn tự động (`S4-05b`, `rfq:expire-stale`)

### 1. Lệnh Artisan & hành vi xử lý
- **Lệnh:** `php artisan rfq:expire-stale` (tùy chọn nội bộ `--trigger=command|schedule`, mặc định `command`).
- **Đăng ký lịch ([backend/routes/console.php](../backend/routes/console.php)):**
  ```php
  Schedule::command('rfq:expire-stale --trigger=schedule')
      ->everyFiveMinutes()
      ->withoutOverlapping(10);
  ```
- **Hai nhóm quét theo `chunkById(100)` (tuân `Q-S4-11` và 3 luật khóa `ADR-0006` §15 — xử lý TỪNG RFQ trong giao dịch riêng, cấm `UPDATE` hàng loạt, không khóa `supply_listings`):**
  1. **Nhóm 1 (`sent`):** `rfqs.status = 'sent'` và `expires_at <= now` → khóa `rfqs` theo PK, cập nhật `status = 'expired'`, `closed_by = NULL`, `close_reason = NULL`, `closed_at = now`, ghi audit `rfq.expire` (`actor_user_id = NULL`, `trigger`).
  2. **Nhóm 2 (`quoted`/`responding`):** `quotations.status = 'sent'` và `valid_until <= now` (KHÔNG xét `rfqs.expires_at`) → khóa `rfqs` theo PK rồi khóa `quotations` theo PK, chuyển cả báo giá và RFQ sang `expired` (`closed_by = NULL`, `closed_at = now`), ghi cả 2 audit `quotation.expire` và `rfq.expire` (`actor_user_id = NULL`, `trigger`) trong cùng transaction.
- **Cách ly lỗi & mã thoát:** lỗi ở 1 RFQ rollback riêng RFQ đó, ghi `Log::error` có cấu trúc (không log nội dung `note`/`reason`), tiếp tục hết lô và in tóm tắt (`expired_rfqs`, `expired_quotations`, `skipped`, `failed`). Trả exit code **`0`** (`Command::SUCCESS`) khi `failed = 0`, trả **`1`** (`Command::FAILURE`) khi `failed > 0`.
- **Cơ chế chống chạy chồng (`withoutOverlapping(10)`):**
  - Cache driver: `database` ở môi trường dev (`CACHE_STORE=database` dùng bảng `cache_locks`), và shared cache store (`database` hoặc `redis`) ở production.
  - Khóa cache thời hạn ngắn (`10` phút) **chỉ để tránh chạy thừa lãng phí tài nguyên**; tính đúng đắn được bảo đảm hoàn toàn bởi khóa hàng PK trong CSDL (hai tiến trình chạy chồng vẫn an toàn, không ghi trùng `audit_logs`).

### 2. Cách chạy lịch ở máy dev & Crontab Linux mẫu
- **Môi trường dev (Windows/Linux):**
  - Chạy lịch liên tục cục bộ: `php artisan schedule:work`
  - Chạy 1 lượt ngay lập tức: `php artisan schedule:run` (thực thi tác vụ đến hạn theo phút chia hết cho 5) hoặc chạy trực tiếp `php artisan rfq:expire-stale`.
  - Xem danh sách lịch đã đăng ký: `php artisan schedule:list`.
- **Crontab Linux mẫu cho production** *(lưu ý `Q13`: nơi triển khai và hạ tầng chạy cron thực tế do chủ dự án quyết định ở `R-04`; không kèm cấu hình Docker/máy chủ trong lát này)*:
  ```cron
  * * * * * cd /path/to/sc-lobster/backend && php artisan schedule:run >> /dev/null 2>&1
  ```

---

## `POST /api/v1/quotations/{quotation}/confirm` — Chốt thỏa thuận (`S4-06a`, `US18`, `FR32`, `BR09`, `AC10`)

### Quy tắc nghiệp vụ, phân quyền & khóa (`ADR-0006` `Q1`, `Q2`, `Q-S4-3`, `Q-S4-5(b)`, `Q-S4-8`, `Q-S4-10`, `Q-S4-11`, `Q-S4-16`, §15 & §18)
- Chỉ tài khoản `TRADER` chủ RFQ hoặc `FARMER` chủ `seller_farm` (`active`) và **là bên NHẬN** phiên bản `{quotation}` hiện hành được phép chốt thỏa thuận (`throttle:rfq-action`, `60` lượt/`10` phút/user). Bên gửi **cấm tự chấp nhận** đề xuất của chính mình (`409`).
- Hành động `confirm` dẫn tới trạng thái **`accepted`** và **tách bạch hoàn toàn** với `POST /api/v1/orders/{order}/confirm` ở Sprint 5.
- Không yêu cầu trường body. Không tạo đơn hàng, không trừ `available_quantity_kg`, không đổi `supply_listings.status` (`Q1` — tồn kho chỉ trừ khi tạo đơn ở Sprint 5; giữa lúc chốt và lúc tạo đơn tồn kho chưa phản ánh thỏa thuận).
- Thực thi trong `DB::transaction` theo **thứ tự khóa toàn cục** `rfqs (PK) → supply_listings (PK) → quotations (PK)` (cấm `ORDER BY ... FOR UPDATE`), chốt chặn DB `uq_quote_one_accepted` (`1062 → 409`). **Không** chặn ở `max_quotation_versions` (`Q-S4-3`).
- **Thứ tự ưu tiên báo lỗi `409` cố định (`(i) → (vi)`):**
  1. `(i)` RFQ không ở `{quoted, responding}` → **`409`** `"Yêu cầu báo giá không còn trong trạng thái thương lượng."`
  2. `(ii)` `{quotation}` không ở `status = "sent"` (hoặc va chạm `uq_quote_one_accepted`) → **`409`** `"Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất."`
  3. `(iii)` Sai lượt / bên gửi tự chấp nhận bản của chính mình → **`409`** `"Chưa đến lượt bạn phản hồi đề xuất này."`
  4. `(iv)` Quá hạn hiệu lực (`target.valid_until <= now`, `Q-S4-11`) → **`409`** `"Đề xuất báo giá đã hết hạn, không thể chấp nhận."`
  5. `(v)` Tin đăng `hidden`/`closed`/xóa mềm hoặc hộ nuôi xóa mềm (`Q-S4-5(b)`; cho phép `open`/`pending_review`/`sold_out`/`rejected`) → **`409`** `"Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể chốt thỏa thuận."`
  6. `(vi)` Tồn kho không đủ (`target.quantity_kg > listing.available_quantity_kg` so bằng `DecimalQuantity`, `Q1(a)`) → **`409`** `"Nguồn cung không còn đủ khối lượng để chốt thỏa thuận (còn lại :available kg)."`
- **Hiệu ứng:** `{quotation}` `sent → accepted` (`responded_by`, `responded_at`), `rfq` `→ accepted` (giữ `closed_by = null`, `close_reason = null`, `closed_at = null`), ghi `audit_logs` (`action = quotation.confirm`, `entity_type = quotation`, ghi đủ `proposed_by`, `responded_by`, `rfq_status` cũ & mới, `unit_price`, `quantity_kg`; không lưu văn bản tự do).

### Response `200 OK` (`RfqDetailResource` kèm khối `agreement`)

```json
{
  "data": {
    "id": 12,
    "code": "RFQ-20261220-CFM001",
    "status": "accepted",
    "display_status": "accepted",
    "is_expired": false,
    "deadline_at": null,
    "close_reason": null,
    "closed_at": null,
    "closed_by_side": null,
    "viewer_side": "buyer",
    "turn": null,
    "agreement": {
      "quotation_id": 8,
      "version_no": 1,
      "unit_price": 1380000,
      "quantity_kg": "45.500",
      "estimated_total_vnd": 62790000,
      "delivery_terms": "Giao sáng sớm tại bến Xuân Đài",
      "payment_terms": "Chuyển khoản ngoại tuyến sau khi cân thực tế",
      "delivery_date": "2026-12-24",
      "proposed_by_side": "seller",
      "confirmed_by_side": "buyer",
      "confirmed_at": "2026-12-20T08:00:00.000000Z"
    },
    "quotations": [
      {
        "id": 8,
        "rfq_id": 12,
        "version_no": 1,
        "proposer_side": "seller",
        "unit_price": 1380000,
        "quantity_kg": "45.500",
        "status": "accepted",
        "reject_reason": null,
        "responded_at": "2026-12-20T08:00:00.000000Z"
      }
    ]
  },
  "message": "Chốt thỏa thuận thành công."
}
```

- `agreement` được suy ra trực tiếp từ dòng `quotations` `accepted` (không lưu bản sao); `estimated_total_vnd` là số nguyên VNĐ tạm tính bằng `bcmath` theo `ROUND(quantity_kg * unit_price, 0)` (chỉ trả trong khối `agreement`; giá trị chính thức do cân thực tế ở Sprint 5).
- Không lộ liên hệ đối tác (`BR23` — chỉ mở ở `S4-06b` sau khi chốt `Q-S4-7`), tọa độ bè (`NFR15`) hay cột nội bộ (`accepted_rfq_id`, `active_buyer_listing_key`).

### Lưu ý cho giao diện (`S4-09`)
- Hành động `confirm` **không thể hoàn tác** (không có endpoint `withdraw` trong MVP — `Q-S4-4`, nguyên tắc điểm cuối `Q-S4-2`).
- Hộp xác nhận trước khi gọi `POST /api/v1/quotations/{quotation}/confirm` ở `S4-09` **BẮT BUỘC** hiển thị tóm tắt đầy đủ:
  - Đơn giá (`unit_price`)
  - Số lượng (`quantity_kg`)
  - Giá trị tạm tính (`estimated_total_vnd` — ghi rõ đây là giá trị tạm tính, giá trị chính thức sẽ tính theo khối lượng cân thực tế khi giao nhận ở bước đơn hàng)
  - Điều kiện giao nhận (`delivery_terms`) và điều kiện thanh toán ngoại tuyến (`payment_terms`)
  - Ngày giao dự kiến (`delivery_date`)
  - Cảnh báo rõ ràng rằng thao tác này là **cam kết thỏa thuận chính thức và không thể hoàn tác**.
