# Farmer Raft Management API Contract (Slice 2.3)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

All endpoints in this document require:
- Valid Sanctum Bearer token (`auth:sanctum`)
- Active account (`active` — `locked` and `pending` accounts receive `403`)
- Role `FARMER` (`role:FARMER` — `TRADER`, `CUSTOMER`, and `ADMIN` receive `403`)

Business & privacy rules enforced at the server (`US06`, `FR08`, `FR09`, `BR24`, `NFR15`, `AC04`, `AC18`, `ADR-0004`):
- The farmer must have a farm profile (`farms`, Slice 2.2) before listing or creating rafts (`409 Conflict` if missing).
- Protected fields (`farm_id`, `status`, `location_visibility`) are locked at the server (`location_visibility` is always `area_only` in MVP). When sent alongside editable fields, they are ignored; when a `PATCH` body is empty or contains only protected/unknown fields, the server returns `422`.
- Raft `code` is trimmed, uppercased, `1..30` characters matching `/^[A-Z0-9\/_-]+$/`, and unique per `farm_id` (different farms may reuse the same code).
- Exact coordinates (`latitude`, `longitude`) are private to the owning farmer (`RaftOwnerResource`), returned as JSON numbers when set or `null` when unset, and must always be a complete pair (both provided or both `null`) on both `POST` and the resulting state of `PATCH`.
- `RaftPublicSummaryResource` (for public listing embeddings in later slices) exposes only `id`, `code`, `name`, `area_id`, `area`, `status` — never `latitude`, `longitude`, `location_visibility`, `note`, `farm_id`, or `deleted_at`.
- No `DELETE /api/v1/farmer/rafts/{raft}` endpoint is exposed (`405 Method Not Allowed`).

## Endpoint summary

| Method | Path | Auth & Ownership | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/farmer/rafts` | `FARMER` (`active`) | Paginated list of own rafts (`code ASC, id ASC`) | `200` | `401`, `403`, `409`, `422` |
| `POST` | `/api/v1/farmer/rafts` | `FARMER` (`active`) | Create a new raft (`status = active`, `location_visibility = area_only`) | `201` | `401`, `403`, `409`, `422` |
| `GET` | `/api/v1/farmer/rafts/{raft}` | `FARMER` + `RaftPolicy::view` | View own raft details with private coordinates | `200` | `401`, `403`, `404` |
| `PATCH` | `/api/v1/farmer/rafts/{raft}` | `FARMER` + `RaftPolicy::update` | Partially update own raft | `200` | `401`, `403`, `404`, `422` |
| `POST` | `/api/v1/farmer/rafts/{raft}/deactivate` | `FARMER` + `RaftPolicy::update` | Transition `active -> inactive` | `200` | `401`, `403`, `404`, `409` |
| `POST` | `/api/v1/farmer/rafts/{raft}/activate` | `FARMER` + `RaftPolicy::update` | Transition `inactive -> active` | `200` | `401`, `403`, `404`, `409` |

## Resources

### `RaftOwnerResource` (owner-only endpoints)

```json
{
  "id": 1,
  "farm_id": 1,
  "code": "BE-01",
  "name": "Bè lồng khu A",
  "area_id": 1,
  "area": {
    "id": 1,
    "code": "PHUONG_XUAN_DAI",
    "name": "Phường Xuân Đài",
    "level": "ward"
  },
  "latitude": 13.4512345,
  "longitude": 109.2234567,
  "location_visibility": "area_only",
  "status": "active",
  "note": "Bè nuôi tôm hùm xanh",
  "created_at": "2026-12-11T07:00:00.000000Z",
  "updated_at": "2026-12-11T07:00:00.000000Z"
}
```

### `RaftPublicSummaryResource` (for public embeddings)

```json
{
  "id": 1,
  "code": "BE-01",
  "name": "Bè lồng khu A",
  "area_id": 1,
  "area": {
    "id": 1,
    "code": "PHUONG_XUAN_DAI",
    "name": "Phường Xuân Đài",
    "level": "ward"
  },
  "status": "active"
}
```

## 1. List own rafts (`GET /api/v1/farmer/rafts`)

- **Query parameters (optional):**
  - `status`: `active` | `inactive`
  - `area_id`: integer `>= 1`
  - `per_page`: integer `1..100` (default `20`)
  - `page`: integer `>= 1`
- **Ordering:** `code ASC, id ASC`.
- **`200 OK`**: paginated collection `{ "data": [RaftOwnerResource...], "links": {...}, "meta": {...} }`.
- **`409 Conflict`**: `{ "message": "Vui lòng khai báo hồ sơ hộ nuôi trước khi quản lý bè nuôi." }` when the farmer has no farm yet.

## 2. Create raft (`POST /api/v1/farmer/rafts`)

- **Request body (JSON):**
  - `code` (required, string, trimmed + uppercased, `1..30` chars, `/^[A-Z0-9\/_-]+$/`, unique per `farm_id`)
  - `name` (optional, nullable string, max `120` chars; blank strings normalized to `null`)
  - `area_id` (required, integer, exists in `areas` with `is_active = 1`)
  - `latitude` (optional, nullable numeric `-90..90`; must be paired with `longitude`)
  - `longitude` (optional, nullable numeric `-180..180`; must be paired with `latitude`)
  - `note` (optional, nullable string, max `500` chars; blank strings normalized to `null`)
- **`201 Created`**: `{ "data": RaftOwnerResource, "message": "Thêm bè nuôi thành công." }`.
- **`409 Conflict`**: farmer has no farm profile yet.
- **`422 Unprocessable Entity`**: invalid input, duplicate `code` within the same farm, inactive/non-existent `area_id`, or incomplete coordinate pair.

## 3. Show / Update / Activate / Deactivate

- **`GET /api/v1/farmer/rafts/{raft}`**: `200` `{ "data": RaftOwnerResource }`, `403` (IDOR), `404` (`{ "message": "Không tìm thấy dữ liệu yêu cầu." }`).
- **`PATCH /api/v1/farmer/rafts/{raft}`**: partial update of editable fields; validates resulting coordinate pair consistency after merging with current raft values; `200` `{ "data": RaftOwnerResource, "message": "Cập nhật bè nuôi thành công." }`.
- **`POST /api/v1/farmer/rafts/{raft}/deactivate`**: `active -> inactive` inside `DB::transaction` + `lockForUpdate()`; `200` or `409` if already `inactive`.
- **`POST /api/v1/farmer/rafts/{raft}/activate`**: `inactive -> active` inside `DB::transaction` + `lockForUpdate()`; `200` or `409` if already `active`.
