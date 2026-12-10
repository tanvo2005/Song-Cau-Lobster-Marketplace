# Authentication & Profile API Contract

Base URL: `/api/v1` (JSON only; Sanctum Bearer token in `Authorization: Bearer <token>`).
Token storage strategy on frontend: see [ADR-0002](./adr/0002-auth-token-local-storage.md).

## Endpoint summary

| Method | Path | Middleware | Success | Common errors |
|---|---|---|---|---|
| `POST` | `/api/v1/auth/register` | `throttle:registration` (10/min/IP) | `201` | `422`, `429` |
| `POST` | `/api/v1/auth/login` | `throttle:login` (5/min/email+IP) | `200` | `401`, `403`, `422`, `429` |
| `POST` | `/api/v1/auth/logout` | `auth:sanctum`, `active` | `200` | `401`, `403` |
| `GET` | `/api/v1/me` | `auth:sanctum`, `active` | `200` | `401`, `403` |
| `PATCH` | `/api/v1/me` | `auth:sanctum`, `active` | `200` | `401`, `403`, `422` |

## Response & error format

- Success: `{ "data": ..., "message": "..." }` (when a message is returned).
- Validation error (`422`): `{ "message": "Dữ liệu gửi lên không hợp lệ.", "errors": { "<field>": ["..."] } }`.
- Other errors (`401`, `403`, `404`, `429`): `{ "message": "..." }` in Vietnamese.
- All `/api/*` routes return JSON errors even when the client omits `Accept: application/json`.

## CORS policy

Configured in `backend/config/cors.php` via `CORS_ALLOWED_ORIGINS` (defaults to `http://localhost:5173,http://127.0.0.1:5173`). Wildcard `*` is filtered out and `supports_credentials` is `false` because authentication uses Bearer tokens rather than cookies.

## Register (`POST /api/v1/auth/register`)

Public endpoint limited to 10 requests per minute per IP.

- Request fields: `full_name` (2–120), `email` (unique, lowercased, max 190), `phone` (Vietnamese `0...` or `+84...`), `password` (min 8, letters + numbers), `password_confirmation`, `role` (`FARMER`, `TRADER`, `CUSTOMER` only; `ADMIN` is always rejected).
- Success (`201`): returns `{ data: { user, token, token_type: "Bearer" }, message: "Đăng ký thành công." }` with a seven-day Bearer token. New accounts start as `active`. A `TRADER` registration also creates an empty `trader_profiles` row.

## Login (`POST /api/v1/auth/login`)

Public endpoint limited to 5 attempts per minute per normalized email and IP address.

- Request fields: `email`, `password`.
- Success (`200`): returns `{ data: { user, token, token_type: "Bearer" }, message: "Đăng nhập thành công." }` with a new seven-day Bearer token. Existing tokens remain valid and `last_login_at` is updated.
- Invalid credentials return `401` with the same message (`Email hoặc mật khẩu không đúng.`) whether the email is unknown or the password is incorrect.
- Correct password for a `locked` or `pending` account returns `403`.

## Logout (`POST /api/v1/auth/logout`)

Requires Bearer token and an `active` account. Revokes only the current token and returns `200` with `Đăng xuất thành công.` Reusing that token returns `401`.

Requests to authenticated routes are rejected with `403` if the account is no longer `active`.

## Role authorization

Protected routes apply middleware in order: `auth:sanctum`, `active`, then `role:<CODES>` (e.g. `role:FARMER,TRADER`).

- Exact `RoleCode` values are required; invalid or empty values fail fast as configuration errors.
- A user whose role is not listed receives `403`; `ADMIN` is not implicitly exempt and must be listed explicitly when allowed.

## Personal profile (`GET /api/v1/me`, `PATCH /api/v1/me`)

Require Bearer token and an `active` account. Both endpoints act strictly on the authenticated user.

- Response shape: `{ data: { user, trader_profile } }` (plus `message: "Cập nhật hồ sơ thành công."` on `PATCH`).
- `trader_profile` contains `{ user_id, business_name, address, note, created_at, updated_at }` for `TRADER` accounts; all other roles (or a trader without a row) receive `null`.
- `PATCH` accepts partial updates to `full_name` and `phone` for every role. `TRADER` accounts can also update `business_name` (max 160), `address` (max 255), and `note` (max 500); empty strings clear those fields. Identity, role, status, password, and unknown fields are ignored. A request without an editable field returns `422`.

## Admin provisioning (Artisan CLI)

`ADMIN` accounts cannot be registered via HTTP API. Provision administrators from the server CLI after running `php artisan db:seed --class=RoleSeeder`:

```bash
php artisan sc-lobster:create-admin
```

Optional non-secret flags `--name`, `--email`, and `--phone` may be provided; passwords and confirmations are always prompted securely via hidden input (`secret`) and are never accepted as CLI arguments or printed to output.
