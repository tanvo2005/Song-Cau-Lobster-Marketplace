# Public Catalog API Contract (Slice 2.1)

Base URL: `/api/v1` (JSON only; public read-only endpoints — no authentication required).

All endpoints return only active catalog records (`is_active = 1`) and omit the internal `is_active` flag from public JSON responses. Every list endpoint is paginated (`per_page` default `20`, max `100`).

## Endpoint summary

| Method | Path | Auth | Default ordering | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/areas` | Public | `sort_order ASC, id ASC` | `200` | `422` |
| `GET` | `/api/v1/lobster-species` | Public | `sort_order ASC, id ASC` | `200` | `422` |
| `GET` | `/api/v1/size-grades` | Public | `sort_order ASC, id ASC` | `200` | `422` |

## Response & error format

- Paginated success (`200`): standard Laravel resource collection with `{ "data": [...], "links": {...}, "meta": { "current_page", "last_page", "per_page", "total", ... } }`.
- Validation error (`422`): `{ "message": "Dữ liệu gửi lên không hợp lệ.", "errors": { "<field>": ["..."] } }`.
- JSON errors are always returned for `/api/*` even when the client omits `Accept: application/json`.

## 1. Areas (`GET /api/v1/areas`)

Returns active geographic/administrative areas (seeded with the 5 post-01/07/2025 commune-level units of the former Sông Cầu area, `latitude = null`, `longitude = null`, `sort_order = 1..5`).

- **Query parameters (optional):**
  - `level`: `district` | `ward` | `zone`
  - `parent_id`: integer `>= 1`
  - `per_page`: integer `1..100` (default `20`)
  - `page`: integer `>= 1`
- **Ordering:** `sort_order ASC, id ASC` (never alphabetical `name ASC`).
- **Item shape (`AreaResource`):**
  ```json
  {
    "id": 1,
    "parent_id": null,
    "code": "PHUONG_XUAN_DAI",
    "name": "Phường Xuân Đài",
    "level": "ward",
    "latitude": null,
    "longitude": null,
    "sort_order": 1
  }
  ```

## 2. Lobster Species (`GET /api/v1/lobster-species`)

Returns active lobster species (seeded with MVP scope: `TOM_HUM_BONG`, `TOM_HUM_XANH`).

- **Query parameters (optional):**
  - `per_page`: integer `1..100` (default `20`)
  - `page`: integer `>= 1`
- **Ordering:** `sort_order ASC, id ASC`.
- **Item shape (`LobsterSpeciesResource`):**
  ```json
  {
    "id": 1,
    "code": "TOM_HUM_BONG",
    "name": "Tôm hùm bông",
    "scientific_name": "Panulirus ornatus",
    "description": "...",
    "sort_order": 1
  }
  ```

## 3. Size Grades (`GET /api/v1/size-grades`)

Returns active commercial weight grades in grams (seeded with approved Option B — 8 contiguous, non-overlapping grades from `UNDER_200G` to `G2000_UP`).

- **Query parameters (optional):**
  - `per_page`: integer `1..100` (default `20`)
  - `page`: integer `>= 1`
- **Ordering:** `sort_order ASC, id ASC`.
- **Item shape (`SizeGradeResource`):**
  ```json
  {
    "id": 8,
    "code": "G2000_UP",
    "name": "Từ 2.000g/con trở lên (≥ 2,0 kg)",
    "min_weight_g": 2000,
    "max_weight_g": null,
    "sort_order": 8
  }
  ```
