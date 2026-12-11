# Farm Verification Submission & Private Document Download API Contract (Slice 2.5)

Base URL: `/api/v1` (JSON for API responses; binary stream for document downloads; Bearer token via Laravel Sanctum).

Security & storage rules enforced at the server (`US07`, `FR10`, `FR12`, `BR23`, `NFR05`, `NFR14`, `AC18`, `ADR-0003`, `ADR-0004`):
- Verification documents are stored strictly on Laravel's `'private'` disk (`storage/app/private`, `serve => false`, `visibility => private`; `local.serve` is also `false`). Never stored in `public/`.
- Server inspects actual file bytes using `finfo` (`image/jpeg`, `image/png`, `application/pdf`), verifies image content via `getimagesize()` (matching JPEG/PNG type) and PDF header `%PDF-`. Spoofed extensions, SVG, HTML, PHP scripts, corrupt images, and files exceeding 5 MB (`5120 KB`) are rejected with `422`.
- Stored paths use UUID filenames (`verification/{farm_id}/{request_id}/{uuid}.{ext}`), never trusting `original_name`.
- Public/API JSON metadata (`VerificationDocumentResource`) never exposes `storage_path` or `storage_disk`.
- Upload endpoint is protected by configurable rate limiter `throttle:verification-upload` (default `10` requests / `15` minutes / user via `config/uploads.php`).
- If the database transaction fails after writing files to disk `private`, written files are deleted cleanly (no orphan files).
- Every `ADMIN` document download records an immutable `audit_logs` entry (`farm.verification.document.view`, without `storage_path` or file contents).

## Endpoint summary

| Method | Path | Auth & Role / Policy | Purpose | Success | Errors |
|---|---|---|---|---|---|
| `GET` | `/api/v1/farmer/verification` | `FARMER` (`active`) | View current verification status, latest request, and paginated history (`submitted_at DESC, id DESC`) | `200` | `401`, `403`, `409`, `422` |
| `POST` | `/api/v1/farmer/verification-requests` | `FARMER` (`active`), `throttle:verification-upload` | Submit verification request with `1..5` private documents (`multipart/form-data`) | `201` | `401`, `403`, `409`, `422`, `429` |
| `GET` | `/api/v1/verification-documents/{document}/download` | `FARMER,ADMIN` (`active`) + `VerificationDocumentPolicy::download` | Stream private verification document with security headers | `200` (stream) | `401`, `403`, `404` |

## 1. View verification status & history (`GET /api/v1/farmer/verification`)

- **Query parameters (optional):**
  - `per_page`: integer `1..100` (default `20`)
  - `page`: integer `>= 1`
- **`200 OK`:**
  ```json
  {
    "data": {
      "verification_status": "pending",
      "verified_at": null,
      "latest_request": {
        "id": 3,
        "farm_id": 1,
        "status": "pending",
        "submitted_at": "2026-12-11T08:00:00.000000Z",
        "reviewed_at": null,
        "review_note": null,
        "documents": [
          {
            "id": 5,
            "doc_type": "id_card",
            "original_name": "cccd_truoc.png",
            "mime_type": "image/png",
            "size_bytes": 102400,
            "download_url": "/api/v1/verification-documents/5/download",
            "created_at": "2026-12-11T08:00:00.000000Z"
          }
        ],
        "created_at": "2026-12-11T08:00:00.000000Z",
        "updated_at": "2026-12-11T08:00:00.000000Z"
      },
      "history": {
        "data": [],
        "meta": {
          "current_page": 1,
          "last_page": 1,
          "per_page": 20,
          "total": 1
        }
      }
    }
  }
  ```
- **`409 Conflict`**: farmer has not created a farm profile (`farms`) yet.

## 2. Submit verification request (`POST /api/v1/farmer/verification-requests`)

- **Request body (`multipart/form-data`):**
  - `documents[]`: `1..5` uploaded files (`image/jpeg`, `image/png`, `application/pdf`, max `5 MB` / file)
  - `doc_types[]`: `1..5` strings in `id_card | license | raft_photo | other`, must match `documents[]` length 1-to-1
- **Allowed farm statuses:** `unsubmitted` or `rejected` (when `pending` or `verified`, returns `409 Conflict`).
- **`201 Created`**: `{ "data": VerificationRequestResource, "message": "Gửi hồ sơ xác minh thành công." }`.
- **Side effects inside `DB::transaction` + `lockForUpdate()` on `farms`:** creates `verification_requests(status = pending)`, stores files on disk `private`, creates `verification_documents`, updates `farms.verification_status = pending`, records `audit_logs(farm.verification.submit)`.
- **`429 Too Many Requests`**: `{ "message": "Bạn đã gửi hồ sơ xác minh quá nhiều lần. Vui lòng thử lại sau." }`.

## 3. Download verification document (`GET /api/v1/verification-documents/{document}/download`)

- **Authorization:** owning `FARMER` (`document.request.farm.owner_user_id === user.id`) OR `ADMIN` (`active`). All other roles, other farmers (IDOR), and inactive accounts receive `403`; guests receive `401`.
- **Security headers on `200 OK` stream:**
  - `X-Content-Type-Options: nosniff`
  - `Cache-Control: private, no-store`
  - `Content-Disposition: attachment; filename="<sanitized_original_name>"`
  - `Content-Type: <verified mime_type>`
- **Audit:** every `ADMIN` download writes `audit_logs` (`farm.verification.document.view`, `entity_type = verification_document`, `entity_id = document.id`, no `storage_path`).
- **`404 Not Found`**: document ID does not exist or physical file is missing on disk `private`.

---

## Admin Verification Review Endpoints (Slice 2.6)

All endpoints below require `['auth:sanctum', 'active', 'role:ADMIN']` (`BR04`). Non-admin roles (`FARMER`, `TRADER`, `CUSTOMER`) and inactive admins receive `403`.

| Method | Path | Purpose | Success | Errors |
|---|---|---|---|---|
| `GET` | `/api/v1/admin/verification-requests` | Paginated verification queue (`submitted_at ASC, id ASC`; default `status=pending`; supports `pending\|approved\|rejected\|all`) | `200` | `401`, `403`, `422` |
| `GET` | `/api/v1/admin/verification-requests/{verificationRequest}` | View request details with `farm`, `farm.area`, `reviewer`, and `documents` (with `download_url`, without `storage_path`/`storage_disk`) | `200` | `401`, `403`, `404` |
| `POST` | `/api/v1/admin/verification-requests/{verificationRequest}/approve` | Approve `pending -> approved` (optional `review_note <= 500`), set `farms.verification_status = verified` & `verified_at = now()`, record `audit_logs(farm.verification.approve)` | `200` | `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/v1/admin/verification-requests/{verificationRequest}/reject` | Reject `pending -> rejected` (required `review_note` `5..500`), set `farms.verification_status = rejected` & `verified_at = null` (unlocking resubmission), record `audit_logs(farm.verification.reject)` | `200` | `401`, `403`, `404`, `409`, `422` |

### Verified Farm Identity Update Audit (`ADR-0004`, `S2-Q8`)

- When a `verified` farm updates any of the 4 identity fields (`name`, `representative_name`, `address`, `area_id`) via `PATCH /api/v1/farmer/farm`, `farms.verification_status` remains `verified` and `verified_at` is preserved, while an immutable `audit_logs` record (`action = farm.updated_after_verified`, `entity_type = farm`) is written in the same transaction containing only the changed identity fields (`old_values`/`new_values`).

