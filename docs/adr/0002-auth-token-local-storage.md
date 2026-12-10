# ADR-0002: Lưu token xác thực frontend trong localStorage

- **Status:** Accepted (triển khai ở Lát 6B-1 đến 6C)
- **Date:** 2026-12-04 (cập nhật 2026-12-10)

## Bối cảnh (Context)

Frontend React/Vite (SPA tách origin với Laravel API ở môi trường dev và có thể tách subdomain ở môi trường triển khai) giao tiếp với backend Laravel Sanctum bằng Bearer token qua header `Authorization`. Cần thống nhất cơ chế giữ phiên đăng nhập trên trình duyệt giữa các lần tải lại trang.

## Quyết định (Decision)

Lưu Sanctum Bearer token trong `localStorage` dưới khóa `sc_lobster_auth_token`, đóng gói duy nhất tại `frontend/src/lib/tokenStorage.js` và đính kèm tự động trong `frontend/src/lib/httpClient.js`.

## Phương án đã loại (Rejected Alternatives)

1. **Sanctum SPA Cookie (`httpOnly` cookie + CSRF token):**
   - *Ưu điểm:* JS không đọc được cookie, giảm tác động nếu xảy ra XSS.
   - *Lý do loại cho MVP:* Đòi hỏi chung top-level domain (`SESSION_DOMAIN`), cấu hình `supports_credentials: true`, quản lý cookie CSRF (`/sanctum/csrf-cookie`) và phức tạp hơn khi tách frontend/backend hoặc mở rộng client di động về sau.
2. **`sessionStorage`:**
   - *Lý do loại:* Mất phiên đăng nhập mỗi khi mở tab mới hoặc đóng/mở lại trình duyệt, giảm trải nghiệm cho hộ nuôi và thương lái dùng điện thoại.
3. **Chỉ lưu trong bộ nhớ RAM (React state):**
   - *Lý do loại:* Mất phiên ngay khi tải lại trang (F5) vì backend hiện chưa có cơ chế refresh token cookie.

## Hệ quả & Biện pháp giảm thiểu (Consequences)

- **Đóng gói tập trung:** Mọi thao tác đọc/ghi/xóa token đi qua `tokenStorage.js` và `httpClient.js`; component UI không truy cập `localStorage` trực tiếp.
- **Không rò rỉ bí mật:** Không ghi token vào log, URL, analytics hay thông báo lỗi (`ApiError`).
- **Xử lý hết phiên tập trung:** Khi API trả `401` (token hết hạn 7 ngày hoặc bị thu hồi khi đăng xuất/khóa tài khoản), `AuthContext` xóa token và đưa người dùng về `/dang-nhap`.
- **Phòng vệ XSS bắt buộc:** Vì JS cùng origin đọc được `localStorage`, mọi lát cắt frontend không được chèn HTML không tin cậy (`dangerouslySetInnerHTML`), kiểm soát CSP và rà soát bảo mật XSS toàn diện tại Lát `R-01` trước khi phát hành chính thức.
