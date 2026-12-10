# ADR-0004: Quy tắc kiểm duyệt nguồn cung, vòng đời hộ/bè/tin đăng và quyền riêng tư vị trí trong MVP

- **Status:** Accepted
- **Date:** 2026-12-10

## Bối cảnh (Context)

Sprint 2 triển khai toàn bộ dữ liệu gốc phía người bán gồm hồ sơ hộ nuôi (`farms`), bè nuôi (`rafts`), hồ sơ xác minh (`verification_requests`, `verification_documents`), tin đăng nguồn cung (`supply_listings`, `supply_images`) và kiểm duyệt tin (`listing_reviews`). Trong quá trình đối chiếu PRD v1.1, SDPS, `sc_lobster_schema.sql` và `CONVENTIONS.md`, nhiều quy tắc giao thoa giữa trải nghiệm hộ nuôi, chống lách kiểm duyệt (`BR05`), toàn vẹn tham chiếu dữ liệu và bảo vệ quyền riêng tư tọa độ bè nuôi (`BR24`, `NFR15`) cần được chốt thống nhất trước khi lập trình.

## Quyết định (Decision)

1. **Sở hữu hộ nuôi và trạng thái xác minh (`farms`, `verification_requests`):**
   - Giữ ràng buộc `1 tài khoản FARMER = 1 hộ nuôi` (`UNIQUE owner_user_id`). Không cung cấp API xóa hộ nuôi trong MVP.
   - Hộ nuôi chưa xác minh vẫn được tạo và gửi duyệt tin đăng (nhưng phải có hồ sơ `farms` trước khi tạo bè hoặc tin đăng); xác minh chỉ gắn trạng thái tăng độ tin cậy.
   - Hồ sơ xác minh yêu cầu tối thiểu 1, tối đa 5 tệp thuộc nhóm `id_card`, `license`, `raft_photo`, `other` (chưa bắt buộc có đủ từng loại trong MVP).
   - Khi hộ nuôi đã ở trạng thái `verified` mà cập nhật thông tin định danh (`name`, `representative_name`, `address`, `area_id`), **vẫn giữ nguyên trạng thái `verified`**, nhưng bắt buộc ghi `audit_logs` với action `farm.updated_after_verified` (kèm `old_values`/`new_values`).

2. **Vòng đời bè nuôi (`rafts`) và ảnh hưởng tới tin đăng:**
   - Không cung cấp API xóa bè; chỉ sử dụng chuyển trạng thái `active` / `inactive` (`FR08`).
   - Cho phép chuyển bè đang gắn với tin hiện có sang `inactive`. Khi một bè chuyển sang `inactive`:
     - Mọi tin đăng đang ở trạng thái **`open`** gắn với bè đó phải tự chuyển về **`pending_review`** trong cùng `DB::transaction` để Admin kiểm tra lại trước khi công khai tiếp (ghi nhận lịch sử/audit phù hợp).
     - Tin đăng đã ở trạng thái **`closed`** giữ nguyên trạng thái.
     - **Không cho phép** chọn bè `inactive` khi tạo mới hoặc cập nhật tin đăng.

3. **Đồng bộ `supply_listings.area_id` (Single Source of Truth):**
   - Server tự suy ra `supply_listings.area_id`: lấy từ `raft.area_id` nếu tin có gắn `raft_id`; nếu `raft_id IS NULL` thì lấy từ `farm.area_id`. **Không cho phép client tự ghi đè `area_id`**.
   - Khi `raft.area_id` thay đổi: đồng bộ `supply_listings.area_id` cho mọi tin chưa `closed` đang gắn với bè đó trong cùng `DB::transaction`.
   - Khi `farm.area_id` thay đổi: đồng bộ `supply_listings.area_id` cho mọi tin chưa `closed` thuộc hộ nuôi đó mà **không gắn bè (`raft_id IS NULL`)** trong cùng `DB::transaction`.

4. **Kiểm duyệt, chỉnh sửa và số lượng tin đăng (`supply_listings`, `listing_reviews`):**
   - Mọi tin đăng đi qua luồng kiểm duyệt `draft -> pending_review -> open` (`BR05`); ở Sprint 2 Admin duyệt/từ chối/ẩn/gỡ ẩn qua API (chưa làm giao diện Admin). Mọi thao tác kiểm duyệt ghi đồng thời `listing_reviews` và `audit_logs` trong cùng `DB::transaction`.
   - Khi tin ở trạng thái `open` hoặc `sold_out`:
     - Được cập nhật trực tiếp các trường **số lượng** (`available_quantity_kg`, `expected_quantity_kg`) và **ngày dự kiến thu hoạch** (`expected_harvest_date`) mà không mất trạng thái duyệt (riêng `available_quantity_kg = 0` trên tin `open` tự chuyển `sold_out`).
     - Khi thay đổi nội dung cốt lõi (`title`, `description`, `species_id`, `size_grade_id`, `raft_id`, `reference_price`) hoặc thay đổi hình ảnh (thêm, đổi bìa/thứ tự, xóa ảnh) thì tin phải **tự chuyển về `pending_review`** để Admin duyệt lại.
   - Không cho phép sửa nội dung tin đang ở trạng thái `pending_review`, `closed`, `hidden` (`409`).
   - Số lượng & trạng thái `sold_out`: áp dụng ràng buộc `0 <= available_quantity_kg <= expected_quantity_kg` (`expected_quantity_kg > 0`) ở tầng ứng dụng; khi `available_quantity_kg = 0` thì tin `open` tự chuyển `sold_out`; muốn mở lại (`reopen`) phải có `available_quantity_kg > 0`.
   - Xóa mềm: tin đăng chỉ được xóa mềm khi đang ở trạng thái `draft`; tin đã công khai chỉ được chuyển sang `closed`.

5. **Quyền riêng tư vị trí bè nuôi (`BR24`, `NFR15`, `AC18`):**
   - Khóa cứng `rafts.location_visibility = 'area_only'` ở tầng API trong toàn bộ MVP (vẫn giữ cột và ràng buộc `CHECK` đúng schema).
   - Chủ hộ nuôi được phép lưu và quản lý tọa độ riêng tư của bè mình, nhưng hệ thống **tuyệt đối không** trả tọa độ chính xác (`rafts.latitude`, `rafts.longitude`) qua bất kỳ API công khai nào; hiển thị công khai chỉ sử dụng khu vực (`areas`).

## Phương án đã loại (Rejected Alternatives)

1. **Cho phép sửa thẳng tiêu đề/loại tôm/giá tham khảo/ảnh của tin `open` mà không duyệt lại:**
   - *Lý do loại:* Tạo lỗ hổng lách kiểm duyệt `BR05` (duyệt tin hợp lệ rồi đổi sang nội dung sai lệch/vi phạm).
2. **Chỉ đồng bộ `supply_listings.area_id` khi `raft.area_id` thay đổi, bỏ qua khi `farm.area_id` thay đổi:**
   - *Lý do loại:* Các tin không gắn bè (`raft_id IS NULL`) sẽ giữ mãi `area_id` cũ sau khi hộ nuôi đổi khu vực, làm sai kết quả lọc khu vực ở Sprint 3.
3. **Giữ nguyên trạng thái `open` cho tin gắn bè vừa chuyển sang `inactive`:**
   - *Lý do loại:* Có thể tiếp tục hiển thị công khai nguồn cung gắn với bè đã ngừng hoạt động mà chưa qua kiểm tra của Admin.
4. **Cung cấp API xóa mềm `farms`/`rafts` hoặc xóa mềm tin đã từng công khai:**
   - *Lý do loại:* Xung đột với ràng buộc `UNIQUE(owner_user_id)` và `UNIQUE(farm_id, code)` trong MySQL, đồng thời làm đứt tham chiếu lịch sử tin đăng, RFQ và đơn hàng ở các sprint sau.
5. **Hạ trạng thái `verified` của hộ về `unsubmitted` ngay khi sửa hồ sơ:**
   - *Lý do loại:* Gây gián đoạn lớn khi hộ nuôi chỉ cập nhật nhỏ (số điện thoại, lỗi chính tả); thay vào đó giữ `verified` và ghi vết `audit_logs` (`farm.updated_after_verified`) để Admin giám sát.

## Hệ quả (Consequences)

- **Tích cực:** Đảm bảo tính nhất quán dữ liệu giữa `farms`, `rafts` và `supply_listings` trên mọi thao tác đổi khu vực hoặc ngừng sử dụng bè; ngăn lách kiểm duyệt và chống rò rỉ tọa độ bè nuôi; bảo vệ toàn vẹn tham chiếu cho Sprint 3–5.
- **Đánh đổi cần lưu ý:**
  - Hộ nuôi sửa nội dung cốt lõi/ảnh của tin đang mở hoặc ngừng sử dụng bè đang gắn tin `open` sẽ phát sinh thêm lượt chờ Admin duyệt lại.
  - Ở tầng Service, các thao tác cập nhật `farm.area_id`, cập nhật `raft.area_id` và `raft.deactivate` cần mở rộng đồng bộ `supply_listings` (được nối và viết test tích hợp đầy đủ ngay khi bảng `supply_listings` ra đời ở Lát 2.7), và `FarmService::update` cần nối ghi `audit_logs` (`farm.updated_after_verified`) sau khi có Lát 2.4 (`audit_logs`) & Lát 2.6 (`verified`).
