# Authentication API

Base path: `/api/v1/auth`

## Register

`POST /register` is public and limited to 10 requests per minute per IP.

Request fields: `full_name`, `email`, `phone`, `password`,
`password_confirmation`, and `role`.

On success, returns `201` with the created user, a seven-day Bearer token, and
the message `Đăng ký thành công.` A TRADER registration also creates an empty
trader profile.

## Login

`POST /login` is public and limited to five attempts per minute per normalized
email and IP address.

Request fields: `email` and `password`. Successful login returns `200` with the
user, a new seven-day Bearer token, and `Đăng nhập thành công.` Existing tokens
remain valid, and `last_login_at` is updated.

Invalid credentials return `401` with the same message whether the email is
unknown or the password is incorrect. A correct password for a locked or
pending account returns `403`.

## Logout

`POST /logout` requires a Bearer token. It revokes only the token used for the
request and returns `200` with `Đăng xuất thành công.` Reusing that token
returns `401`.

Requests to authenticated routes are rejected with `403` if the account is no
longer active. API errors are returned as JSON, including when the request
omits `Accept: application/json`.

## Role authorization

Protected routes apply middleware in this order: `auth:sanctum`, `active`, then
`role`. The role middleware accepts one or more exact `RoleCode` values, for
example `role:FARMER,TRADER`. A user whose role is not listed receives `403`;
ADMIN is not implicitly exempt and must be listed explicitly when allowed.
Invalid role values in route middleware are configuration errors and fail fast.

## Personal profile

`GET /api/v1/me` and `PATCH /api/v1/me` require a Bearer token and an active
account. Both endpoints act only on the authenticated user. The response
includes the shared user resource and a trader profile object (`user_id`,
`business_name`, `address`, `note`, `created_at`, `updated_at`) for TRADER
accounts; all other roles, or a trader without a profile row, receive
`trader_profile: null`.

PATCH accepts partial updates to `full_name` and `phone` for every role. TRADER
accounts can also update `business_name`, `address`, and `note`; empty strings
clear those values. Identity, role, status, password, and unknown fields are
ignored. A request without an editable field returns `422`.

## Admin provisioning (Artisan CLI)

ADMIN accounts cannot be registered via HTTP API (`POST /api/v1/auth/register`
always rejects `ADMIN`). Provision administrators from the server CLI after
running `php artisan db:seed --class=RoleSeeder`:

```bash
php artisan sc-lobster:create-admin
```

Optional non-secret flags `--name`, `--email`, and `--phone` may be provided;
passwords are always prompted securely via hidden input (`secret`) and are never
accepted as CLI arguments or printed to output.
