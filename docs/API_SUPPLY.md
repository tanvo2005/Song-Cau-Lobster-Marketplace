# Supply Listings, Images & Admin Moderation API Contract (Slices 2.7, 2.8 & 2.9)

Base URL: `/api/v1` (JSON only; Bearer token via Laravel Sanctum).

All endpoints in this document require:
- Valid Sanctum Bearer token (`auth:sanctum`)
- Active account (`active` — `locked` and `pending` accounts receive `403`)
- Role `FARMER` (`role:FARMER` — `TRADER`, `CUSTOMER`, and `ADMIN` receive `403`)

Business, moderation & privacy rules enforced at the server (`US08`, `US09`, `FR13–FR17`, `BR06–BR08`, `AC06`, `AC07`, `ADR-0004`):
- The farmer must have a farm profile (`farms`, Slice 2.2) before listing or creating supply listings (`409 Conflict` if missing). Unverified farms (`unsubmitted` / `pending` / `rejected`) are still allowed to create and submit listings.
- Protected fields (`farm_id`, `area_id`, `status`, `rejected_reason`, `published_at`, `closed_at`) are managed exclusively by the server. When sent alongside editable fields, they are ignored; when a `PATCH` body is empty or contains only protected/unknown fields, the server returns `422`.
- `area_id` is always derived server-side: from `raft.area_id` when `raft_id` is set, or from `farm.area_id` when `raft_id` is `null`. Switching or clearing `raft_id` resyncs `area_id`.
- Quantities (`expected_quantity_kg`, `available_quantity_kg`) are stored as `DECIMAL(12,3)`, validated and compared with `bcmath` (scale `3`, never via PHP `float`), and serialized as exact 3-decimal strings (e.g. `"150.500"`, `"0.000"`). Application invariant: `expected_quantity_kg > 0` and `0 <= available_quantity_kg <= expected_quantity_kg`.
- `reference_price` (`DECIMAL(15,0)`, VND/kg reference only — not a transaction price) is serialized as JSON `integer` or `null`.
- `expected_harvest_date` uses `Y-m-d`, is nullable, and validates a real calendar date without restricting past dates.
- Embedded `raft` object uses `RaftPublicSummaryResource` (`id`, `code`, `name`, `area_id`, `area`, `status`) and never leaks `latitude`, `longitude`, `location_visibility`, or `note`.
- Soft-deleted listings are excluded (`404` on item access), and `deleted_at` is never exposed.

## Endpoint summary

| Method | Path | Auth & Ownership | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/farmer/supply-listings` | `FARMER` (`active`) | Paginated list of own listings (`created_at DESC, id DESC`) | `200` | `401`, `403`, `409`, `422` |
| `POST` | `/api/v1/farmer/supply-listings` | `FARMER` (`active`) | Create a new `draft` listing | `201` | `401`, `403`, `409`, `422` |
| `GET` | `/api/v1/farmer/supply-listings/{listing}` | `FARMER` + `SupplyListingPolicy::view` | View own listing details | `200` | `401`, `403`, `404` |
| `PATCH` | `/api/v1/farmer/supply-listings/{listing}` | `FARMER` + `SupplyListingPolicy::update` | Partially update own listing (`draft`/`rejected`/`open`/`sold_out`) | `200` | `401`, `403`, `404`, `409`, `422` |
| `DELETE` | `/api/v1/farmer/supply-listings/{listing}` | `FARMER` + `SupplyListingPolicy::delete` | Soft-delete own `draft` listing only | `204` | `401`, `403`, `404`, `409` |
| `PATCH` | `/api/v1/farmer/supply-listings/{listing}/quantity` | `FARMER` + `SupplyListingPolicy::update` | Quick-update quantities (`draft`/`open`/`sold_out`) | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/farmer/supply-listings/{listing}/submit` | `FARMER` + `SupplyListingPolicy::update` | Submit `draft`/`rejected` -> `pending_review` (`available > 0`) | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/farmer/supply-listings/{listing}/mark-sold-out` | `FARMER` + `SupplyListingPolicy::update` | Transition `open` -> `sold_out` | `200` | `401`, `403`, `404`, `409` |
| `POST` | `/api/v1/farmer/supply-listings/{listing}/reopen` | `FARMER` + `SupplyListingPolicy::update` | Transition `sold_out` -> `open` (`available > 0`) | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/farmer/supply-listings/{listing}/close` | `FARMER` + `SupplyListingPolicy::update` | Close `draft`/`rejected`/`open`/`sold_out`/`hidden` -> `closed` | `200` | `401`, `403`, `404`, `409` |
| `POST` | `/api/v1/farmer/supply-listings/{listing}/images` | `FARMER` + `SupplyListingPolicy::update` + `throttle:supply-image-upload` | Upload 1..8 images (`jpg`/`png`/`webp`, `<= 5 MB`, total `<= 8`) to `public` disk | `201` | `401`, `403`, `404`, `409`, `422`, `429` |
| `PATCH` | `/api/v1/farmer/supply-listings/{listing}/images/{image}` | `FARMER` + `SupplyListingPolicy::update` + nested listing ownership | Update `is_cover` (`true`) and/or `sort_order` (`0..32767`) | `200` | `401`, `403`, `404`, `409`, `422` |
| `DELETE` | `/api/v1/farmer/supply-listings/{listing}/images/{image}` | `FARMER` + `SupplyListingPolicy::update` + nested listing ownership | Delete image, re-elect cover if needed, delete physical file after commit | `204` | `401`, `403`, `404`, `409` |

## Resource (`SupplyListingResource`)

```json
{
  "id": 1,
  "farm_id": 1,
  "raft_id": 2,
  "species_id": 2,
  "size_grade_id": 3,
  "area_id": 2,
  "title": "Tôm hùm xanh loại 1 tại bè Xuân Cảnh",
  "description": "Nguồn cung ổn định cho thương lái",
  "reference_price": 1450000,
  "expected_quantity_kg": "150.500",
  "available_quantity_kg": "120.125",
  "expected_harvest_date": "2026-12-25",
  "status": "draft",
  "rejected_reason": null,
  "published_at": null,
  "closed_at": null,
  "area": {
    "id": 2,
    "code": "PHUONG_SONG_CAU",
    "name": "Phường Sông Cầu",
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
    "name": "Cỡ 300–399g",
    "min_weight_g": 300,
    "max_weight_g": 399
  },
  "raft": {
    "id": 2,
    "code": "BE-01",
    "name": "Bè BE-01",
    "area_id": 2,
    "area": {
      "id": 2,
      "code": "PHUONG_SONG_CAU",
      "name": "Phường Sông Cầu",
      "level": "ward"
    },
    "status": "active"
  },
  "images": [
    {
      "id": 10,
      "listing_id": 1,
      "url": "http://localhost/storage/supply-images/1/550e8400-e29b-41d4-a716-446655440000.jpg",
      "sort_order": 0,
      "is_cover": true,
      "created_at": "2026-12-11T09:05:00.000000Z"
    }
  ],
  "created_at": "2026-12-11T09:00:00.000000Z",
  "updated_at": "2026-12-11T09:00:00.000000Z"
}
```

## State transitions & moderation rules (`ADR-0004`)

- **Editable via `PATCH /supply-listings/{listing}`:** `draft`, `rejected`, `open`, `sold_out`. Editing `pending_review`, `closed`, or `hidden` returns `409 Conflict`.
- **Re-moderation on `open`/`sold_out`:** If any core field (`title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price`) actually changes value, status transitions to `pending_review`. Sending identical core field values does not trigger re-review.
- **Auto `sold_out`:** Updating `available_quantity_kg` to `0` on an `open` listing (via `PATCH /{listing}` without core changes, or via `PATCH /{listing}/quantity`) automatically transitions status to `sold_out`.
- **Reopen (`POST /{listing}/reopen`):** Allowed only from `sold_out`. Accepts optional `available_quantity_kg`; resulting `available_quantity_kg` must satisfy `0 < available_quantity_kg <= expected_quantity_kg` (`422` otherwise).
- **Submit (`POST /{listing}/submit`):** Allowed from `draft` or `rejected` when `available_quantity_kg > 0`; transitions to `pending_review` and clears `rejected_reason`.
- **Close (`POST /{listing}/close`):** Allowed from `draft`, `rejected`, `open`, `sold_out`, `hidden`; sets `status = closed` and `closed_at = now()`.
- **Delete (`DELETE /{listing}`):** Allowed only when `status = draft` (soft delete, `204`). All other statuses return `409 Conflict`.

## Cross-slice synchronization (`ADR-0004`, executed inside `DB::transaction`)

- Updating `raft.area_id` (`PATCH /api/v1/farmer/rafts/{raft}`) synchronizes `supply_listings.area_id` for all non-`closed`, non-soft-deleted listings attached to that raft.
- Updating `farm.area_id` (`PATCH /api/v1/farmer/farm`) synchronizes `supply_listings.area_id` for all non-`closed`, non-soft-deleted farm-level listings (`raft_id IS NULL`) of that farm.
- Deactivating a raft (`POST /api/v1/farmer/rafts/{raft}/deactivate`, `active -> inactive`) records `audit_logs` (`raft.deactivated`), transitions all `open` non-soft-deleted listings attached to that raft to `pending_review`, and records `audit_logs` (`listing.returned_to_pending_review`) for each transitioned listing atomically in the same transaction.

## Supply listing images (`ADR-0003` & `ADR-0004`, Slice 2.8)

- **Storage & validation (`POST /api/v1/farmer/supply-listings/{listing}/images`):**
  - Accepts `multipart/form-data` field `images[]` (`1..8` files, each `<= 5 MB`, combined listing total `<= 8` checked atomically under `lockForUpdate()`).
  - Real MIME inspection via `finfo` (`image/jpeg`, `image/png`, `image/webp`) + `getimagesize()` image type & positive dimensions check; strictly rejects SVG, PDF, PHP/text spoofed extensions.
  - Stored on Laravel `public` disk under `supply-images/{listing_id}/{uuid}.{ext}`; DB `supply_images.url` stores the relative path (`cloudinary_public_id = null`), while `SupplyImageResource` resolves the public URL via `Storage::disk('public')->url(...)` and omits `cloudinary_public_id`.
  - First image uploaded to a listing is automatically marked `is_cover = true`; `sort_order` increments sequentially (`0`, `1`, ...). If the DB transaction fails after writing files, all written files are deleted in `catch`.
  - Rate-limited via `throttle:supply-image-upload` (configurable in `config/uploads.php`, default 30 requests / 10 minutes / user, returning `429` JSON).
  - Response `201`: `{ "data": [SupplyImageResource...], "meta": { "total_images": <int>, "listing_status": "<status>" }, "message": "..." }`.
- **Update image (`PATCH /api/v1/farmer/supply-listings/{listing}/images/{image}`):**
  - Editable fields: `is_cover` (`boolean`), `sort_order` (`0..32767`). Empty body or locked fields only return `422`.
  - Setting `is_cover: false` directly on the current cover image returns `422` (select another image with `is_cover: true` instead to preserve the single-cover invariant).
  - Response `200`: `{ "data": SupplyImageResource, "meta": { "listing_status": "<status>" }, "message": "..." }`.
- **Delete image (`DELETE /api/v1/farmer/supply-listings/{listing}/images/{image}`):**
  - Deletes the DB row inside `DB::transaction` + `lockForUpdate()`; if the deleted image was the cover, elects the next remaining image ordered by `sort_order ASC, id ASC` as cover; deleting the last image is permitted.
  - Physical file deletion on disk `public` executes **only after** the DB transaction commits.
  - Response `204 No Content`.
- **Moderation & access guards:**
  - Allowed only on editable listing statuses (`draft`, `rejected`, `open`, `sold_out`); returns `409 Conflict` on `pending_review`, `closed`, `hidden`.
  - Any real image mutation (upload, real `is_cover`/`sort_order` change, or delete) on an `open`/`sold_out` listing transitions the listing to `pending_review` (no-op `PATCH` preserves status; does not create `audit_logs`).
  - Passing an `{image}` belonging to another listing of the same farmer returns `404`; accessing another farmer's listing returns `403`.

---

## Admin Supply Listing Moderation Endpoints (Slice 2.9)

All endpoints below require `['auth:sanctum', 'active', 'role:ADMIN']` (`US24`, `FR18`, `FR49`, `BR05`, `NFR14`, `ADR-0004`). Guests receive `401`; non-admin roles (`FARMER` including listing owner, `TRADER`, `CUSTOMER`) and inactive admins receive `403`.

| Method | Path | Purpose | Success | Errors |
|---|---|---|---|---|
| `GET` | `/api/v1/admin/supply-listings` | Paginated moderation queue (`status` defaults to `pending_review` ordered FIFO `updated_at ASC, id ASC`; `status=all` or other statuses ordered `created_at DESC, id DESC`; filters `farm_id`, `species_id`, `area_id`, `per_page` `1..100` default `20`; excludes soft-deleted; omits `reviews` for lightweight listing) | `200` | `401`, `403`, `422` |
| `GET` | `/api/v1/admin/supply-listings/{listing}` | Listing details with `farm`, `area`, `species`, `size_grade`, `raft` (`RaftPublicSummaryResource`, no coordinates), `images` (no `cloudinary_public_id`), and `reviews` (`created_at DESC, id DESC` with summary `admin`) | `200` | `401`, `403`, `404` |
| `POST` | `/api/v1/admin/supply-listings/{listing}/approve` | Approve `pending_review` -> `open` (`available_quantity_kg > 0`) or `sold_out` (`= 0`, checked via `DecimalQuantity`/`bcmath`); optional `reason <= 500`; sets `published_at = now()`, clears `rejected_reason`; writes `listing_reviews(approve)` + `audit_logs(listing.approve)` atomically | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/admin/supply-listings/{listing}/reject` | Reject `pending_review` -> `rejected`; required `reason` (`5..500`); sets `rejected_reason`; writes `listing_reviews(reject)` + `audit_logs(listing.reject)` atomically | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/admin/supply-listings/{listing}/hide` | Hide `open` or `sold_out` -> `hidden`; required `reason` (`5..500`); writes `listing_reviews(hide)` + `audit_logs(listing.hide)` atomically | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/admin/supply-listings/{listing}/unhide` | Unhide `hidden` -> `open` (`available_quantity_kg > 0`) or `sold_out` (`= 0`); optional `reason <= 500`; writes `listing_reviews(unhide)` + `audit_logs(listing.unhide)` atomically | `200` | `401`, `403`, `404`, `409`, `422` |

- `listing_reviews` records are immutable (append-only; `update()`/`delete()` throw `LogicException`).
- Every moderation action runs inside `DB::transaction` + `lockForUpdate()` on `supply_listings`; any failure writing `listing_reviews` or `audit_logs` rolls back the entire transaction cleanly.


