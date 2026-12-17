# ADR-0003: Lưu trữ tệp trên disk public/private của Laravel và chính sách kiểm soát upload ở Sprint 2

- **Status:** Accepted
- **Date:** 2026-12-10

## Bối cảnh (Context)

Sprint 2 bổ sung hai luồng tải tệp có mức độ nhạy cảm và yêu cầu truy cập khác nhau hoàn toàn:

1. **Ảnh tin đăng nguồn cung (`supply_images`):** hiển thị cho người mua trên các trang nguồn cung công khai (FR16).
2. **Tài liệu xác minh hộ nuôi (`verification_documents`):** chứa thông tin/giấy tờ định danh nhạy cảm, chỉ người có thẩm quyền mới được phép truy cập theo `BR23`, `NFR05` và `AC18`.

PRD v1.1 và SDPS đề xuất Cloudinary như phương án tham khảo cho lưu trữ ảnh, nhưng ở Sprint 2 cần giữ hệ thống gọn, không phụ thuộc dịch vụ bên thứ ba và không thêm thư viện ngoài chưa cần thiết. Ngoài ra, `backend/config/filesystems.php` mặc định của Laravel 12 hiện chỉ có disk `local` (`root => storage_path('app/private')`, `'serve' => true`) và chưa có disk tên `'private'` khớp với giá trị mặc định `storage_disk = 'private'` trong `sc_lobster_schema.sql`.

## Quyết định (Decision)

1. **Lưu trữ ảnh tin đăng (`supply_images`):**
   - Lưu trên disk `public` của Laravel (`storage/app/public`), **không** tích hợp Cloudinary trong Sprint 2.
   - Giữ nguyên cột `supply_images.cloudinary_public_id` (để `NULL`) theo schema để không phải đổi cấu trúc bảng nếu mở rộng sau MVP.
   - Đổi tên tệp bằng `UUID` khi lưu (ví dụ `supply-images/{listing_id}/{uuid}.{ext}`), **lưu đường dẫn tương đối** trong cột `supply_images.url` và ghép URL công khai ở API Resource (`Storage::disk('public')->url(...)`).
   - Định dạng cho phép: `JPG`, `JPEG`, `PNG`, `WEBP`; **cấm tuyệt đối `SVG`** và các tệp kịch bản/HTML.
   - Giới hạn: tối đa **5 MB/ảnh**, tối đa **8 ảnh/tin**.

2. **Lưu trữ và kiểm soát truy cập tài liệu xác minh (`verification_documents`):**
   - Khai báo disk riêng tên `'private'` trong `backend/config/filesystems.php` trỏ tới `storage_path('app/private')`, đặt `'serve' => false`, `'visibility' => 'private'`. Không cho phép truy cập trực tiếp qua web server hoặc `public/storage`.
   - Thiết lập `'serve' => false` chỉ là lớp phòng vệ hạ tầng, **không thay thế** việc kiểm tra xác thực (`auth:sanctum`, `active`) và phân quyền (`role` + `Policy`) tại endpoint tải tài liệu.
   - Phân quyền tải tài liệu (`GET /api/v1/verification-documents/{document}/download`):
     - `FARMER` chỉ được xem/tải tài liệu thuộc hộ nuôi của chính mình (`document.request.farm.owner_user_id === user.id`).
     - `ADMIN` được xem/tải theo quyền quản trị (`role:ADMIN`), và **mọi lần tải tài liệu của Admin bắt buộc ghi `audit_logs`** (`farm.verification.document.view`, không lưu nội dung tệp hay `storage_path`).
     - `TRADER`, `CUSTOMER`, khách chưa đăng nhập, `FARMER` khác và tài khoản bị khóa đều bị từ chối (`401`/`403`).
   - Định dạng cho phép: `JPG`, `PNG`, `PDF`; tối đa **5 MB/file**, từ **1 đến 5 file/lần gửi**; đổi tên tệp bằng `UUID` trên disk `private`; phản hồi tải xuống kèm header `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, `Content-Disposition: attachment`.

3. **Kiểm tra MIME thật & nội dung tệp ở phía server:**
   - Cả hai luồng upload bắt buộc kiểm tra MIME thực tế từ nội dung tệp trên server (`finfo` / Laravel `mimetypes:`), kết hợp kiểm tra nội dung ảnh (`getimagesize()` cho `supply_images` và ảnh xác minh), **không** dựa vào phần mở rộng tên tệp hay header `Content-Type` do client gửi lên.
   - Tên tệp gốc (`original_name`) không bao giờ dùng để tạo đường dẫn lưu trữ (chống Path Traversal) và phải được làm sạch trước khi trả ở header tải về.

4. **Rate limit tách riêng theo luồng upload và có thể cấu hình:**
   - Áp dụng hai named rate limiter riêng biệt cho luồng upload tài liệu xác minh (`throttle:verification-upload`) và luồng upload ảnh tin đăng (`throttle:supply-image-upload`), trả về lỗi `429` tiếng Việt thống nhất.
   - Giá trị khởi điểm đề xuất (chưa khóa cứng, đặt trong file `config/` để dễ điều chỉnh theo tải thực tế sau khi đo): `verification-upload` = 10 yêu cầu / 15 phút / tài khoản; `supply-image-upload` = 30 yêu cầu / 10 phút / tài khoản.

5. **Cấu hình PHP bắt buộc cho môi trường chạy ứng dụng:**
   - `upload_max_filesize`: tối thiểu `5M` (khuyến nghị `6M`).
   - `post_max_size`: tối thiểu `50M` (đảm bảo đủ cho trường hợp tải đồng thời 8 ảnh × 5 MB cộng phần overhead multipart; không dùng `30M`).
   - `max_file_uploads`: tối thiểu `8`.

## Phương án đã loại (Rejected Alternatives)

1. **Tích hợp Cloudinary ngay trong Sprint 2:**
   - *Lý do loại:* Tăng độ phức tạp cấu hình khóa bí mật, thêm phụ thuộc dịch vụ ngoài và thư viện SDK khi MVP còn đang phát triển cục bộ.
2. **Dùng lại disk `local` mặc định của Laravel 12 (`'serve' => true`) cho tài liệu xác minh:**
   - *Lý do loại:* Không khớp tên disk `'private'` của schema và bật sẵn cơ chế phục vụ signed route tự động của framework thay vì tập trung kiểm soát tại một endpoint có Policy và ghi `audit_logs`.
3. **Lưu URL tuyệt đối (`http://.../storage/...`) vào cột `supply_images.url`:**
   - *Lý do loại:* Làm vỡ toàn bộ đường dẫn ảnh cũ khi đổi tên miền, cổng chạy hoặc chuyển sang HTTPS.
4. **Đặt `post_max_size = 30M`:**
   - *Lý do loại:* Không đủ dung lượng khi người dùng tải lên đồng thời 8 ảnh, mỗi ảnh tối đa 5 MB (~40 MB chưa tính overhead multipart).

## Hệ quả (Consequences)

- **Tích cực:** Không cần thêm thư viện hay dịch vụ ngoài trong Sprint 2; đảm bảo yêu cầu bảo mật tệp nhạy cảm (`BR23`, `NFR05`, `AC18`); giữ sẵn khả năng chuyển đổi sang Cloudinary/S3 sau MVP nhờ lưu đường dẫn tương đối và giữ cột `cloudinary_public_id`.
- **Yêu cầu vận hành cần tuân thủ:**
  - Môi trường dev/staging/prod phải chạy `php artisan storage:link` cho disk `public` và cấu hình PHP đạt tối thiểu `upload_max_filesize >= 5M` (khuyến nghị `6M`), `post_max_size >= 50M`, `max_file_uploads >= 8`.
  - Quy trình sao lưu (`NFR10`) phải sao lưu cả `storage/app/private` và `storage/app/public` đồng bộ với CSDL.
  - Nếu transaction CSDL thất bại sau khi ghi tệp lên đĩa, Service phải xóa các tệp vừa ghi để tránh rác bộ nhớ.
