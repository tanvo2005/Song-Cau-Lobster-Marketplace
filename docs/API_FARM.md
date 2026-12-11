# Farmer Farm Profile API Contract (Slice 2.2)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

All endpoints in this document require:
- Valid Sanctum Bearer token (`auth:sanctum`)
- Active account (`active` — `locked` and `pending` accounts receive `403`)
- Role `FARMER` (`role:FARMER` — `TRADER`, `CUSTOMER`, and `ADMIN` receive `403`)

Business rules enforced at the server (`US05`, `FR07`, `FR12`, `AC03`, `ADR-0004`):
- **1 FARMER = 1 Farm** (`uq_farms_owner`).
- The farm is always resolved from the authenticated user (`$request->user()`); client-supplied `farm_id` is ignored.
- Protected fields (`owner_user_id`, `verification_status`, `verified_at`) can never be set or changed through these endpoints. When sent alongside valid editable fields, protected fields are ignored; when a `PATCH` request contains only protected/unknown fields or an empty body, the server returns `422`.
- No `DELETE /api/v1/farmer/farm` endpoint is exposed (`405 Method Not Allowed`).

## Endpoint summary

| Method | Path | Auth & Role | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/farmer/farm` | `FARMER` (`active`) | View authenticated farmer's farm profile | `200` | `401`, `403`, `404` |
| `POST` | `/api/v1/farmer/farm` | `FARMER` (`active`) | Create farmer's farm profile (once) | `201` | `401`, `403`, `409`, `422` |
| `PATCH` | `/api/v1/farmer/farm` | `FARMER` (`active`) | Partially update farmer's farm profile | `200` | `401`, `403`, `404`, `422` |

## Response & error format

- Single resource success (`200` on `GET`): `{ "data": { ... } }`
- Mutation success (`201` on `POST`, `200` on `PATCH`): `{ "data": { ... }, "message": "..." }`
- Validation error (`422`): `{ "message": "Dữ liệu gửi lên không hợp lệ.", "errors": { "<field>": ["..."] } }`
- Other errors (`401`, `403`, `404`, `409`): `{ "message": "..." }`
- JSON errors are always returned for `/api/*` even when the client omits `Accept: application/json`.

## `FarmResource` shape (`data`)

```json
{
  "id": 1,
  "name": "Hộ nuôi Tôm hùm Xuân Đài",
  "representative_name": "Nguyễn Văn Hải",
  "phone": "0905123456",
  "address": "Khu phố Phú Mỹ, Phường Xuân Đài",
  "area_id": 1,
  "area": {
    "id": 1,
    "code": "PHUONG_XUAN_DAI",
    "name": "Phường Xuân Đài",
    "level": "ward"
  },
  "description": "Chuyên nuôi tôm hùm xanh thương phẩm",
  "verification_status": "unsubmitted",
  "verified_at": null,
  "created_at": "2026-12-11T06:30:00.000000Z",
  "updated_at": "2026-12-11T06:30:00.000000Z"
}
```

- `deleted_at` and internal columns are never exposed.
- `area` is always eager-loaded to prevent N+1 queries.

## 1. View own farm (`GET /api/v1/farmer/farm`)

- **`200 OK`**: returns `{ "data": FarmResource }`.
- **`404 Not Found`**: `{ "message": "Chưa khai báo hồ sơ hộ nuôi." }` when the authenticated farmer has not created a farm yet.

## 2. Create farm (`POST /api/v1/farmer/farm`)

- **Request body (JSON):**
  - `name` (required, string, trimmed, `2..160` characters)
  - `representative_name` (required, string, trimmed, `2..120` characters)
  - `phone` (required, Vietnamese phone number — spaces/dots/hyphens normalized via `VietnamesePhoneNumber`, matches `/^(?:0\d{9,10}|\+84\d{9,10})$/`)
  - `address` (required, string, trimmed, `5..255` characters)
  - `area_id` (required, integer, must exist in `areas` with `is_active = 1`)
  - `description` (optional, nullable string, max `2000` characters; whitespace-only strings normalized to `null`)
- **Server-enforced initial values:** `owner_user_id = auth user`, `verification_status = "unsubmitted"`, `verified_at = null`.
- **`201 Created`**: `{ "data": FarmResource, "message": "Khai báo hồ sơ hộ nuôi thành công." }`
- **`409 Conflict`**: `{ "message": "Tài khoản này đã khai báo hồ sơ hộ nuôi." }` if the farmer already has a farm.
- **`422 Unprocessable Entity`**: invalid input or inactive/non-existent `area_id`.

## 3. Update own farm (`PATCH /api/v1/farmer/farm`)

- **Request body (JSON — partial update, at least one editable field required):**
  - Any subset of: `name`, `representative_name`, `phone`, `address`, `area_id`, `description` (same validation & normalization rules as `POST`).
  - Sending `description: null` or whitespace-only string clears `description` to `null`.
- **`200 OK`**: `{ "data": FarmResource, "message": "Cập nhật hồ sơ hộ nuôi thành công." }`
- **`404 Not Found`**: `{ "message": "Chưa khai báo hồ sơ hộ nuôi." }` if the farmer has not created a farm yet.
- **`422 Unprocessable Entity`**: empty body, only protected/unknown fields, invalid field values, or inactive/non-existent `area_id`.
