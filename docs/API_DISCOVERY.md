# Public Discovery & Map API Contract (Sprint 3)

Base URL: `/api/v1` (JSON only; public read-only endpoints — no authentication required).

Privacy & business rules enforced at the server (`US10`, `US11`, `FR19–FR23`, `BR05`, `BR08`, `BR23`, `BR24`, `NFR15`, `AC08`):
- Only listings with `status = 'open'`, `supply_listings.deleted_at IS NULL`, and belonging to a non-deleted farm (`farms.deleted_at IS NULL`) are publicly visible.
- Public responses never expose raft details or exact raft coordinates (`raft`, `raft_id`, `latitude`, `longitude`, `location_visibility`), private farm contact/identity fields (`phone`, `address`, `representative_name`, `owner_user_id`), `verification_documents`, `storage_path`, `storage_disk`, `rejected_reason`, `deleted_at`, or `cloudinary_public_id`.
- Quantities (`expected_quantity_kg`, `available_quantity_kg`) are serialized as exact 3-decimal strings (`DECIMAL(12,3)`).
- `reference_price` is serialized as JSON `integer` or `null` (reference price only; final price is negotiated directly).

---

## 1. Public Supply Search & Filter (`S3-01`: `GET /api/v1/supply-listings`)

- **Auth:** Public (guests and all roles).
- **Query parameters (all optional):**
  - `q`: string (`max:100`, trimmed) — searches `supply_listings.title`, `supply_listings.description`, and `lobster_species.name` using parameterized `LIKE ... ESCAPE '!'` (escaping `!`, `%`, `_`) with `Đ`/`đ` normalized to `d` for Vietnamese accented/unaccented compatibility under `utf8mb4_unicode_ci`. *(FULLTEXT ngram benchmarking is deferred to `S3-07`.)*
  - `species_id`: integer (`>= 1`)
  - `size_grade_id`: integer (`>= 1`)
  - `area_id`: integer (`>= 1`)
  - `min_qty`: decimal string matching `/^\d{1,9}(?:\.\d{1,3})?$/` (filters `available_quantity_kg >= min_qty`)
  - `max_qty`: decimal string matching `/^\d{1,9}(?:\.\d{1,3})?$/` (filters `available_quantity_kg <= max_qty`; validated `max_qty >= min_qty` via `DecimalQuantity`/`bcmath`)
  - `sort`:
    - `newest` *(default)*: `published_at DESC, id DESC`
    - `qty_desc`: `available_quantity_kg DESC, id DESC`
    - `price_asc`: `reference_price IS NULL ASC, reference_price ASC, id DESC` (NULL prices always last)
    - `price_desc`: `reference_price IS NULL ASC, reference_price DESC, id DESC` (NULL prices always last)
  - `per_page`: integer `1..50` (default `12`; supports `per_page=3` for Homepage Section 4)
  - `page`: integer `>= 1`
- **Success (`200 OK`):** Paginated collection (`data`, `links`, `meta`).
  ```json
  {
    "data": [
      {
        "id": 1,
        "title": "Tôm hùm xanh loại 1 vịnh Xuân Đài",
        "reference_price": 1450000,
        "expected_quantity_kg": "150.500",
        "available_quantity_kg": "120.250",
        "expected_harvest_date": "2026-12-25",
        "status": "open",
        "published_at": "2026-12-11T09:00:00.000000Z",
        "area": {
          "id": 1,
          "code": "PHUONG_XUAN_DAI",
          "name": "Phường Xuân Đài",
          "level": "ward"
        },
        "species": {
          "id": 2,
          "code": "TOM_HUM_XANH",
          "name": "Tôm hùm xanh"
        },
        "size_grade": {
          "id": 3,
          "code": "G300_399",
          "name": "300–399g/con",
          "min_weight_g": 300,
          "max_weight_g": 399
        },
        "farm": {
          "id": 1,
          "name": "Hộ nuôi Tôm hùm Xuân Đài",
          "verification_status": "verified",
          "verified_at": "2026-12-01T08:00:00.000000Z"
        },
        "cover_image": {
          "id": 10,
          "url": "http://localhost:8000/storage/supply-images/1/550e8400-e29b-41d4-a716-446655440000.jpg"
        }
      }
    ],
    "meta": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 12,
      "total": 1
    }
  }
  ```
- **Validation error (`422 Unprocessable Entity`):** Always returns JSON even when `Accept: application/json` header is omitted.

---

## 2. Public Supply Listing Detail (`S3-02`: `GET /api/v1/supply-listings/{listing}`)

- **Auth:** Public (guests and all authenticated roles receive the exact same payload — stateless, no `owner_user_id`, no `is_owner`, no role-based branching).
- **Visibility rules (`US12`, `FR25`, `BR05`, `BR23`):**
  - Returns `200 OK` only when `supply_listings.status = 'open'`, `supply_listings.deleted_at IS NULL`, and `farms.deleted_at IS NULL`.
  - Any non-positive-integer `{listing}` (`abc`, `0`, `-1`, `1.5`, etc.), missing ID, non-`open` status (`draft`, `pending_review`, `sold_out`, `rejected`, `hidden`, `closed`), soft-deleted listing, or soft-deleted farm returns the uniform `404 Not Found` JSON payload (even without `Accept: application/json`):
    ```json
    {
      "message": "Không tìm thấy dữ liệu yêu cầu."
    }
    ```
- **Success (`200 OK`):**
  ```json
  {
    "data": {
      "id": 1,
      "title": "Tôm hùm xanh loại 1 vịnh Xuân Đài",
      "description": "Tôm khỏe, nuôi vùng nước sạch tại vịnh Xuân Đài.",
      "reference_price": 1450000,
      "expected_quantity_kg": "150.500",
      "available_quantity_kg": "120.250",
      "expected_harvest_date": "2026-12-25",
      "status": "open",
      "published_at": "2026-12-11T09:00:00.000000Z",
      "updated_at": "2026-12-11T09:30:00.000000Z",
      "area": {
        "id": 1,
        "code": "PHUONG_XUAN_DAI",
        "name": "Phường Xuân Đài",
        "level": "ward"
      },
      "species": {
        "id": 2,
        "code": "TOM_HUM_XANH",
        "name": "Tôm hùm xanh",
        "scientific_name": "Panulirus homarus"
      },
      "size_grade": {
        "id": 3,
        "code": "G300_399",
        "name": "300–399g/con",
        "min_weight_g": 300,
        "max_weight_g": 399
      },
      "farm": {
        "id": 1,
        "name": "Hộ nuôi Tôm hùm Xuân Đài",
        "description": "Hộ nuôi gia đình tại vịnh Xuân Đài.",
        "verification_status": "verified",
        "verified_at": "2026-12-01T08:00:00.000000Z",
        "area": {
          "id": 1,
          "code": "PHUONG_XUAN_DAI",
          "name": "Phường Xuân Đài",
          "level": "ward"
        }
      },
      "cover_image": {
        "id": 10,
        "url": "http://localhost:8000/storage/supply-images/1/550e8400-e29b-41d4-a716-446655440000.jpg"
      },
      "images": [
        {
          "id": 10,
          "listing_id": 1,
          "url": "http://localhost:8000/storage/supply-images/1/550e8400-e29b-41d4-a716-446655440000.jpg",
          "sort_order": 0,
          "is_cover": true,
          "created_at": "2026-12-11T08:00:00.000000Z"
        }
      ]
    }
  }
  ```
- **Images behavior:** `images` is ordered by `sort_order ASC, id ASC` (reusing `SupplyImageResource`, excluding `cloudinary_public_id`). If a listing has no images, `images` is `[]` and `cover_image` is `null`.
- **N+1 protection:** Eager-loads `area`, `species`, `sizeGrade`, `farm.area`, and `images` in a constant number of queries.
