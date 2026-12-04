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
