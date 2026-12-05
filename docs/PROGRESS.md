# Tiến độ SC-Lobster

| Sprint | Chức năng | Trạng thái | Commit | Ghi chú |
|---|---|---|---|---|
| 1 | Lát 1: users, roles, trader_profiles | Xong | 543df0c | |
| 1 | Lát 2: đăng ký theo vai trò | Xong | f52ac55 | |
| 1 | Lát 3: đăng nhập / đăng xuất | Xong | 73cd897 | |
| 1 | Lát 4: phân quyền theo vai trò | Xong | 1fc9544 | |
| 1 | Lát 5: xem/cập nhật hồ sơ cá nhân | Chờ xác nhận | This commit | Hoàn tất test HTTP, review và tài liệu |
| 2 | Lát 6A: nền tảng giao diện và trang chủ | Chờ xác nhận | | 5/5 test frontend, lint/build, runtime validation 4/4 và responsive đạt; `npm ci` sạch; production audit 0; còn 6 cảnh báo dependency dev chưa nâng cấp theo phạm vi. |
| 2 | Lát 6A: Section 1 - Navbar + Hero | Chờ xác nhận | This commit | 2 test mới; 5/5 test, lint/build và responsive 1280/768/360 đạt. |
| 2 | Lát 6A: Sections 2–8, 10 trang chủ công khai | Chờ xác nhận | This commit | Impeccable rendered scan vẫn có 15 cảnh báo như baseline; Mức 2 chỉ đề xuất, chưa áp dụng. Đã tối ưu wordmark PNG bằng cwebp; AVIF giữ nguyên theo phạm vi công cụ được duyệt. Frontend lint/build, 9 test và backend 80 test đạt; chờ người dùng duyệt đề xuất Mức 2. |

Trạng thái hợp lệ: Chưa làm \| Đang làm \| Chờ xác nhận \| Xong \| Bị chặn
