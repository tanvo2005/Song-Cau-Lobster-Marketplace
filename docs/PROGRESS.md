# Tiến độ SC-Lobster

| Sprint | Chức năng | Trạng thái | Commit | Ghi chú |
|---|---|---|---|---|
| 1 | Lát 1: users, roles, trader_profiles | Xong | 543df0c | |
| 1 | Lát 2: đăng ký theo vai trò | Xong | f52ac55 | |
| 1 | Lát 3: đăng nhập / đăng xuất | Xong | 73cd897 | |
| 1 | Lát 4: phân quyền theo vai trò | Xong | 1fc9544 | |
| 1 | Lát 5: xem/cập nhật hồ sơ cá nhân | Xong | cbbf4b5 | Hoàn tất test HTTP, review và tài liệu |
| 1 | Lát 6A-1: nền tảng giao diện và trang chủ giữ chỗ | Xong | 1446e72 | 5/5 test frontend, lint/build, runtime validation 4/4 và responsive đạt; `npm ci` sạch; production audit 0; còn 6 cảnh báo dependency dev chưa nâng cấp theo phạm vi. |
| 1 | Lát 6A-2: Section 1 - Navbar + Hero | Xong | c4dc74f | 2 test mới; 5/5 test, lint/build và responsive 1280/768/360 đạt. |
| 1 | Lát 6A-3: Sections 2–8, 10 trang chủ công khai | Xong | 1b52788..8a0ab78 | Mức 2 được duyệt và áp dụng: bỏ eyebrow Sections 2–8, đặt icon cạnh tiêu đề Section 2, dùng nền trắng, sửa xuống dòng. `npx impeccable detect http://localhost:4173` báo 4 cảnh báo có chủ đích (không vi phạm WCAG AA chữ thường): (1) `[low-contrast]` `#a3d5d3` trên `#ffffff` (1.6:1) ở 3 số thứ tự bước trang trí `aria-hidden="true"` trong `ProcessSection`; (2–4) 3 cảnh báo `[gray-on-color]` `#b7c8cb` trên `#072b36` trong `SiteFooter` (độ tương phản thực tế 8.62:1, đạt WCAG AA). Frontend lint/build, 10 test và backend 80 test đạt; AVIF chưa tối ưu theo phạm vi cwebp đã duyệt. |
| 1 | 6B-1: nền tảng gọi API, CORS, kho token, AuthContext và trạng thái tải/lỗi | Xong | 7857de6 | Backend `CorsTest` (3 test) + hồi quy 83 test; frontend 19 test mới + hồi quy 29 test; Pint, ESLint, Vite build và chạy thử HTTP/CORS thật đạt. |
| 1 | 6B-2: màn hình đăng ký (chọn vai trò, kiểm tra phía client, lỗi 422, tự đăng nhập) | Xong | 7090349, cf6d150 | Frontend 8 test cho đăng ký (2 test focus vào ô lỗi viết trước, đã đỏ) + hồi quy, tổng 37/37; backend 83/83; ESLint, build, `impeccable detect http://localhost:4173/dang-ky` sạch (0 cảnh báo). Đã rút giá trị cứng thành token (`width-auth-card`, `size-choice-indicator`, `opacity-disabled`, `duration-fast`, `ease-standard`), thêm focus ring cho thẻ vai trò, reduced-motion và chuyển focus tới ô lỗi đầu tiên. Chạy thử API thật: 201 + CORS, 422 email trùng, 422 dữ liệu sai; đã xóa tài khoản thử. Chưa chạy `/impeccable audit` và `polish`, chưa thử giao diện trên trình duyệt thật (Chrome chưa bật remote debugging). |
| 1 | 6B-3: màn hình đăng nhập, nút đăng xuất, Navbar theo trạng thái và thông báo tài khoản bị khóa | Chờ xác nhận | d6356c4 | Frontend 11 test mới (`LoginPage` 7, `SiteHeader` 4) + hồi quy, tổng 48/48 (11 file); backend 83/83; ESLint, Vite build, `impeccable detect http://localhost:4173/dang-nhap` sạch (0 cảnh báo). Đã thực hiện Impeccable audit/polish/harden, sửa 5 điểm UI/UX (link `/#...` ngoài trang chủ, `aria-current="page"`, cắt gọn tên dài bằng token `--width-user-name`, tối ưu nhập Email mobile, focus lại Email khi 401 & hướng dẫn liên hệ QTV khi 403) và kiểm tra ảnh chụp thực tế ở 360px/768px/1280px bằng `impeccable shot` (đạt, không tràn ngang). Chạy thử API thật: 401, 200 đăng nhập + CORS, 200 đăng xuất + 401 dùng lại token, 403 bị khóa; đã xóa tài khoản thử (`remaining=0, tokens=0`). |

Trạng thái hợp lệ: Chưa làm \| Đang làm \| Chờ xác nhận \| Xong \| Bị chặn
