# ROADMAP – Các lát cắt để hoàn thành giai đoạn đầu (MVP) của SC-Lobster

> Dành cho AI-agent và người phát triển. Đọc cùng `CONVENTIONS.md`, `AI_WORKFLOW.md`, `docs/PROGRESS.md`, PRD v1.1 (mã US/FR/BR/NFR/AC dưới đây là mã của PRD v1.1).
> "Giai đoạn đầu" = MVP gồm Sprint 1 đến Sprint 6 của PRD v1.1, cộng một giai đoạn hoàn thiện và nghiệm thu (R).
> Cập nhật lần đầu: 07/12/2026. Cỡ lát (S, M, L) là mức độ tương đối, không phải thời gian.

---

## 0. Quy tắc dùng file này (bắt buộc cho AI)

1. **MỘT lát tại một thời điểm**, theo đúng thứ tự trong file, theo `AI_WORKFLOW.md` (đặc tả ngắn → chờ xác nhận → test trước, phải đỏ → code → hồi quy → chạy thử thật → chất lượng → tự review → cập nhật PROGRESS → commit → báo cáo và dừng).
2. **Không bắt đầu lát có cột "Chặn bởi" khác rỗng** khi quyết định tương ứng (mục 3) chưa được người dùng chốt: DỪNG và hỏi.
3. **Không bắt đầu lát khi lát trong cột "Phụ thuộc" chưa "Xong"** (trạng thái "Xong" do người dùng xác nhận trong `docs/PROGRESS.md`).
4. Tên lát trong `PROGRESS.md` dùng đúng mã ở đây. Lát đã làm của Sprint 1 giữ tên cũ (Lát 1 đến 6A).
5. Cột "Nội dung" chỉ là **phạm vi gợi ý**. Đặc tả chi tiết (endpoint, trường, mã lỗi, ca biên) do AI trình bày ở bước 2 và chờ xác nhận. Không làm thêm ngoài phạm vi lát; việc phát sinh ghi vào "Phát hiện thêm".
6. Mọi lát có migration phải: bám thiết kế `docs/database/sc_lobster_schema.sql` (nếu mâu thuẫn với quyết định đã chốt hoặc migration đã có thì **migration là sự thật**, báo người dùng), kèm factory/seeder khi cần, và test chạy trên DB `sc_lobster_test`.
7. Lát giao diện luôn đi sau lát API tương ứng, theo Impeccable (`shape` → code → `audit` → `polish`; `npx impeccable detect src/` sạch).
8. **Bắt buộc đọc đặc tả UI trước mọi lát cắt giao diện (UI):** trước khi viết đặc tả ngắn (Bước 2) hoặc triển khai code cho bất kỳ lát cắt UI nào, AI ĐỀU PHẢI đọc kỹ file đặc tả UI tương ứng đã có trong repo (bảng ánh xạ ngay bên dưới) và bám sát 100% quy chuẩn Impeccable, UI/UX Pro Max, route, cấu trúc file, các trạng thái giao diện và kịch bản TDD trong file đó. Nếu hợp đồng API thực tế đã triển khai khác tên trường hoặc endpoint so với spec UI thì PHẢI báo rõ khác biệt tại đặc tả Bước 2 và **ưu tiên hợp đồng API thực tế**.

### Bảng ánh xạ file đặc tả UI (bắt buộc tra cứu với mọi lát UI)

| Các lát cắt UI | File đặc tả UI tương ứng |
|---|---|
| `S4-07`, `S4-08`, `S4-09` | `docs/ui_spec_sprint4_rfq_and_negotiation.md` |
| `S5-07`, `S5-08`, `S5-09` | `docs/ui_spec_sprint5_orders_and_settlement.md` |
| `S6-08`, `S6-09`, `S2-14`, `S6-07` | `docs/ui_spec_sprint6_b2c_notifications_and_admin.md` |

---

## 1. Trạng thái hiện tại (theo docs/PROGRESS.md)

| Hạng mục | Trạng thái |
|---|---|
| Sprint 1 (Lát 1 đến 7B + sửa lỗi header 6B) | Xong |
| Sprint 2 (`S2-01` đến `S2-13` + nâng cấp định vị/bản đồ bè 2.10) | Xong (`S2-14` UI Admin dời sang làm cùng Sprint 6 theo quyết định Sprint 2) |
| Sprint 3 (`S3-01` đến `S3-06`: tìm kiếm, chi tiết, bản đồ khu vực Leaflet + OSM) | Xong (`S3-07` tạm hoãn, chuyển đánh giá sang giai đoạn `R-03`) |
| Sprint 4 (Giao dịch B2B: RFQ, báo giá, thương lượng, xác nhận thỏa thuận) | Đang bắt đầu từ `S4-01` (đã chốt `Q9`: RFQ 7 ngày, báo giá 3 ngày, có thể cấu hình) |

---

## 2. Danh sách lát cắt

Chú thích: **API** = backend, **UI** = frontend. "Q#" là quyết định ở mục 3.

### Sprint 1: Nền tảng hệ thống (còn lại)

Mốc M1: người dùng đăng ký, đăng nhập, đăng xuất và sửa hồ sơ trên giao diện; trang chủ chạy; có tài khoản Admin; nền tảng chất lượng đã thiết lập. Nghiệm thu: AC01, AC02.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| 6B-1 | UI: nền tảng gọi API: http client (base URL qua biến môi trường), cấu hình CORS phía backend cho origin của frontend, kho token ở `localStorage` (ADR về token), React context xác thực, xử lý 401/403 tập trung, trạng thái tải/lỗi dùng chung | NFR04, NFR07 | Lát 5, 6A xác nhận | M | |
| 6B-2 | UI: màn hình đăng ký (chọn vai trò, kiểm tra dữ liệu phía client, hiển thị lỗi 422 từ server, tự đăng nhập sau khi đăng ký) | US01, FR01, AC01 | 6B-1 | M | |
| 6B-3 | UI: màn hình đăng nhập và nút đăng xuất; Navbar đổi theo trạng thái đăng nhập; thông báo tài khoản bị khóa | US02, US03, FR02, FR03 | 6B-1 | M | |
| 6B-4 | UI: route bảo vệ theo vai trò, trang 403, khung trang chính (dashboard giữ chỗ) cho từng vai trò | FR05, AC02 | 6B-3 | M | |
| 6C | UI: trang hồ sơ cá nhân (xem, sửa; thương lái có thêm hồ sơ kinh doanh) | US04, FR04 | 6B-4 | M | |
| 7A | API: tạo tài khoản Admin an toàn bằng lệnh artisan (không có API tự đăng ký Admin), kèm test và tài liệu | BR02, NFR04 | Lát 4 | S | Q15 |
| 7B | Củng cố nền tảng: cài Larastan (PHPStan), đưa Pint về xanh toàn dự án (commit `style:` riêng), rà soát 6 cảnh báo dependency dev, hợp nhất tài liệu API xác thực, ADR token | NFR13 | 6C, 7A | M | |

### Sprint 2: Hộ nuôi và nguồn cung

Mốc M2: hộ nuôi khai báo hộ nuôi và bè, gửi xác minh; Admin duyệt; hộ nuôi đăng tin; Admin duyệt tin; tin ở trạng thái đang mở. Nghiệm thu: AC03 đến AC07, AC18 (phần xác minh và vị trí).

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S2-01 | API: danh mục `areas`, `lobster_species`, `size_grades` (migration, model, seeder với dữ liệu khởi tạo, endpoint đọc công khai) | FR09, FR50 (phần đọc) | 7B | M | Q5 |
| S2-02 | API: hồ sơ hộ nuôi `farms` (tạo, xem, sửa; chỉ FARMER; chủ sở hữu) | US05, FR07, AC03 | S2-01 | M | Q4 |
| S2-03 | API: bè nuôi `rafts` (thêm, sửa, ngừng sử dụng); tọa độ chính xác riêng tư, công khai chỉ theo khu vực | US06, FR08, AC04, BR24, NFR15 | S2-02 | M | |
| S2-04 | API: hạ tầng nhật ký `audit_logs` (dịch vụ ghi vết dùng chung, test) | NFR14 | 7B | S | |
| S2-05 | API: gửi hồ sơ xác minh (`verification_requests`, `verification_documents`; tải tệp lên disk riêng tư, kiểm MIME/kích thước, tải xuống có kiểm quyền); mỗi hộ tối đa một hồ sơ đang chờ | US07, FR10, FR12, NFR05, BR23 | S2-02, S2-04 | L | Q7 |
| S2-06 | API: Admin duyệt hoặc từ chối hồ sơ xác minh, kèm lý do; cập nhật trạng thái hộ nuôi; ghi nhật ký | US23, FR11, FR48, BR04, AC05 | S2-05, 7A | M | |
| S2-07 | API: tin đăng nguồn cung `supply_listings` (tạo, sửa, bản nháp, xem của tôi); giá tham khảo tách khỏi giá giao dịch | US08, FR13, FR14, FR16, BR08, AC06, AC07 | S2-03 | L | |
| S2-08 | API: ảnh tin đăng `supply_images` (tải lên, thứ tự, ảnh bìa, xóa) | FR16 | S2-07 | M | Q7 |
| S2-09 | API: số lượng và trạng thái tin đăng (dự kiến, còn lại không âm, gửi duyệt, tạm hết, kết thúc) theo bảng chuyển trạng thái | US09, FR15, FR17, BR06, BR07 | S2-07 | M | Q6 |
| S2-10 | API: Admin kiểm duyệt tin đăng (duyệt, ẩn, từ chối kèm lý do; `listing_reviews`; chỉ tin được duyệt mới công khai) | US24, FR18, FR49, BR05 | S2-09, S2-04 | M | Q6 |
| S2-11 | UI: hộ nuôi khai báo hồ sơ hộ nuôi và quản lý bè nuôi | US05, US06 | S2-03, 6C | M | |
| S2-12 | UI: hộ nuôi gửi hồ sơ xác minh và xem trạng thái | US07, FR12 | S2-05, S2-11 | M | |
| S2-13 | UI: hộ nuôi tạo, sửa, đăng tin, quản lý ảnh, số lượng, trạng thái | US08, US09 | S2-09, S2-08 | L | |
| S2-14 | UI: Admin duyệt xác minh và kiểm duyệt tin đăng *(dời làm cùng Sprint 6; đọc `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`)* | US23, US24 | S2-06, S2-10 | M | |

### Sprint 3: Tìm kiếm

Mốc M3: người dùng (kể cả khách chưa đăng nhập) tìm, lọc, xem chi tiết và xem bản đồ theo khu vực nguồn cung đang mở; trang chủ dùng dữ liệu thật. Nghiệm thu: AC08.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S3-01 | API: tìm kiếm và lọc công khai (từ khóa, loại tôm, kích cỡ, khoảng số lượng, khu vực), phân trang, sắp xếp; chỉ tin đang mở; chỉ mục CSDL | US10, US11, FR19 đến FR23, AC08 | S2-10 | L | |
| S3-02 | API: chi tiết nguồn cung công khai (thông tin người bán được phép công khai, không lộ dữ liệu riêng tư) | US12, FR25, BR23 | S3-01 | M | |
| S3-03 | API: dữ liệu bản đồ theo khu vực (không tọa độ hộ nuôi hoặc bè) | FR24, BR24, NFR15 | S2-03 | M | Q8 |
| S3-04 | UI: trang tìm kiếm nguồn cung (bộ lọc, danh sách, phân trang); nối khu vực "Nguồn cung" của trang chủ vào dữ liệu thật, bỏ dữ liệu minh họa | US10, US11 | S3-01 | L | |
| S3-05 | UI: trang chi tiết nguồn cung (ảnh, thông tin, giá tham khảo, nút gửi RFQ/yêu cầu mua theo vai trò) | US12 | S3-02, S3-04 | M | |
| S3-06 | UI: bản đồ vùng nuôi (trang riêng và khu vực "Bản đồ" của trang chủ) | FR24 | S3-03, S3-04 | M | Q8 |
| S3-07 | Hiệu năng tìm kiếm: sinh dữ liệu lớn bằng factory, `EXPLAIN`, tinh chỉnh chỉ mục, đo thời gian | NFR01, NFR02 | S3-01 | S | |

### Sprint 4: Giao dịch B2B

Mốc M4: thương lái gửi RFQ; hộ nuôi báo giá; hai bên thương lượng nhiều vòng; xác nhận thỏa thuận; lịch sử thương lượng đầy đủ và bất biến. Nghiệm thu: AC09, AC10.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S4-01 | API: tạo RFQ (chỉ TRADER; nguồn cung phải đang mở; thông tin tối thiểu về sản phẩm và số lượng; hạn hiệu lực theo `Q9` đã chốt) | US13, FR26, FR27, BR10, BR11 | S2-10, 6C | L | |
| S4-02 | API: danh sách và chi tiết RFQ cho hai bên; phân quyền chống IDOR; bảng chuyển trạng thái RFQ | US14, FR28 | S4-01 | M | |
| S4-03 | API: người bán gửi báo giá (đơn giá, số lượng, điều kiện giao dịch; lưu người gửi và thời điểm) | US15, FR29, BR12 | S4-02 | M | |
| S4-04 | API: thương lượng: đề xuất điều chỉnh nhiều vòng, mỗi đề xuất là một phiên bản bất biến | US17, FR30, BR13 | S4-03 | L | |
| S4-05 | API: từ chối đề xuất, hủy RFQ, hết hạn tự động (lệnh theo lịch, theo `Q9` đã chốt) | FR31 | S4-04 | M | |
| S4-06 | API: xác nhận thỏa thuận (ghi nhận phiên bản điều kiện cuối; chống xác nhận trùng và đồng thời) | US18, FR32, BR09, AC10 | S4-04 | L | Q1, Q2 |
| S4-07 | UI: thương lái tạo RFQ từ trang chi tiết; danh sách "RFQ của tôi" *(đọc `docs/ui_spec_sprint4_rfq_and_negotiation.md`)* | US13 | S4-01, S4-02, S3-05 | M | |
| S4-08 | UI: hộ nuôi hộp RFQ và gửi báo giá *(đọc `docs/ui_spec_sprint4_rfq_and_negotiation.md`)* | US14, US15 | S4-03 | M | |
| S4-09 | UI: luồng thương lượng (dòng thời gian các phiên bản), phản hồi, từ chối, xác nhận thỏa thuận *(đọc `docs/ui_spec_sprint4_rfq_and_negotiation.md`)* | US16, US17, US18 | S4-06, S4-07, S4-08 | L | |

### Sprint 5: Đơn hàng và đối soát

Mốc M5: từ thỏa thuận đã xác nhận, hệ thống tạo đơn; hai bên theo dõi trạng thái, nhập cân thực tế và giá cuối, hệ thống tính giá trị cuối; đối soát hai bên; khai báo thanh toán ngoại tuyến; lịch sử đầy đủ. Nghiệm thu: AC11 đến AC15.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S5-01 | API: tạo đơn từ thỏa thuận đã xác nhận (sao chép điều kiện vào đơn; một thỏa thuận chỉ một đơn; transaction và khóa; xử lý số lượng nguồn cung) | US19, FR33, BR14, BR15, NFR12, AC11 | S4-06 | L | Q1, Q3 |
| S5-02 | API: xem đơn và chuyển trạng thái đơn (bảng chuyển trạng thái, quyền theo bên) kèm `order_events` | FR34, FR35, BR20 | S5-01, S2-04 | L | Q3 |
| S5-03 | API: ghi nhận khối lượng cân thực tế và giá cuối; tổng giá trị do CSDL tính | US20, US21, FR36 đến FR38, BR16, BR17, AC12, AC13 | S5-02 | M | Q14 |
| S5-04 | API: đối soát xác nhận hai bên theo phiên bản; sửa sau hoàn tất có lưu vết | FR40, BR22, BR26, NFR12 | S5-03 | L | Q14 |
| S5-05 | API: khai báo và xác nhận thanh toán ngoại tuyến (phương thức, số tiền; không lưu số thẻ hay tài khoản); trạng thái thanh toán độc lập | US22, FR39, BR18 đến BR21, BR27, AC14, AC15 | S5-02 | M | |
| S5-06 | API: lịch sử giao dịch (dòng thời gian đơn, thanh toán, đối soát) | FR41, NFR14 | S5-04, S5-05 | S | |
| S5-07 | UI: danh sách và chi tiết đơn hàng theo vai trò *(đọc `docs/ui_spec_sprint5_orders_and_settlement.md`)* | US19 | S5-02 | M | |
| S5-08 | UI: nhập cân thực tế, giá cuối và đối soát hai bên *(đọc `docs/ui_spec_sprint5_orders_and_settlement.md`)* | US20, US21 | S5-04, S5-07 | L | |
| S5-09 | UI: khai báo thanh toán ngoại tuyến và xem lịch sử *(đọc `docs/ui_spec_sprint5_orders_and_settlement.md`)* | US22 | S5-05, S5-06, S5-07 | M | |

### Sprint 6: Quản trị, B2C và thông báo

Mốc M6: Admin quản lý người dùng, danh mục, giám sát giao dịch, xem thống kê; khách lẻ xem nguồn cung và gửi yêu cầu mua; người bán phản hồi; thông báo trong hệ thống. MVP đủ chức năng. Nghiệm thu: AC16, AC17.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S6-01 | API: Admin quản lý người dùng (tìm, xem, khóa, mở khóa); thu hồi toàn bộ token khi khóa | US25, FR47, FR06, AC16 | 7A, S2-04 | M | |
| S6-02 | API: Admin quản lý danh mục (loại tôm, kích cỡ, khu vực) | FR50 | S2-01, S6-01 | M | |
| S6-03 | API: Admin theo dõi danh sách và trạng thái **Đơn hàng** (chỉ đọc; mở rộng từ `S4-A1` đã làm phần RFQ/báo giá theo `ADR-0006` §19; quyết định ghi audit khi Admin đọc đơn hàng) | FR51 | S5-02, S4-A1 | S | |
| S6-04 | API: Admin thống kê (người dùng, tin đăng, RFQ, giao dịch) | FR52 | S5-02 | S | |
| S6-05 | API: yêu cầu mua của khách lẻ (`purchase_requests`; luồng riêng, không dùng RFQ) và phản hồi của người bán | US28, US29, FR42 đến FR46, BR25 | S3-02, S2-10 | M | |
| S6-06 | API: hạ tầng thông báo trong hệ thống và gắn vào các sự kiện chính (RFQ mới, báo giá, xác nhận, đơn, xác minh, duyệt tin, yêu cầu mua) | US14, US26 | S5-02, S6-05 | L | Q10 |
| S6-07 | UI: các trang Admin (người dùng, danh mục, mở rộng tab **Đơn hàng** trên `/admin/giao-dich` sau `S4-A2` — không làm lại phần RFQ, thống kê) *(đọc `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`)* | US25, FR50 đến FR52 | S6-01 đến S6-04, S4-A2 | L | |
| S6-08 | UI: khách lẻ xem nguồn cung, gửi và theo dõi yêu cầu mua; hộ nuôi phản hồi *(đọc `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`)* | US27, US28, US29, AC17 | S6-05, S3-05 | M | |
| S6-09 | UI: chuông thông báo và danh sách thông báo *(đọc `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`)* | US26 | S6-06 | M | |

Tùy chọn (chỉ làm khi người dùng chốt Q12; PRD v1.1 không có, SDPS bản đã duyệt có giữ):

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| S6-C1 | API: bảng nội dung (`content_categories`, `articles`, `local_places`, `lobster_dishes`), quản lý của Admin, API công khai | SDPS FR59 đến FR61 | S6-01 | L | Q12 |
| S6-C2 | UI: Admin quản lý nội dung | SDPS FR59 đến FR61 | S6-C1, S6-07 | M | Q12 |
| S6-C3 | UI: trang chủ lấy nội dung động (địa điểm, món ăn, bài viết) | SDPS FR59 đến FR61 | S6-C1 | M | Q12 |

### Giai đoạn R: hoàn thiện và nghiệm thu MVP

Mốc M7: bản phát hành thử nghiệm đạt toàn bộ AC01 đến AC18.

| Mã | Nội dung | Yêu cầu | Phụ thuộc | Cỡ | Chặn bởi |
|---|---|---|---|---|---|
| R-01 | Rà soát bảo mật toàn hệ thống: danh mục OWASP, kiểm tra IDOR từng endpoint, giới hạn tốc độ, CORS/CSP, bí mật và cấu hình, `composer audit`, `npm audit`; sửa lỗi phát hiện | NFR03 đến NFR06, AC18 | S6-09 | L | |
| R-02 | Kiểm thử đầu-cuối luồng chính (đăng ký → xác minh → đăng tin → duyệt → tìm kiếm → RFQ → thương lượng → đơn → cân → đối soát → thanh toán) | AC01 đến AC17 | S6-09 | L | Q16 |
| R-03 | Hiệu năng và dữ liệu lớn toàn hệ thống; chỉ mục; kiểm tra thời gian phản hồi | NFR01, NFR02 | S6-09 | M | |
| R-04 | Môi trường triển khai (Docker, Nginx, HTTPS), cấu hình theo môi trường, sao lưu định kỳ và quy trình khôi phục đã thử | NFR06, NFR10 | R-01 | L | Q13 |
| R-05 | Tài liệu bàn giao: tài liệu API, hướng dẫn sử dụng theo vai trò, README, hoàn thiện PRD và SDPS bản cuối, dữ liệu demo | NFR13 | R-02 | M | |
| R-06 | Nghiệm thu: chạy bộ kiểm tra theo AC01 đến AC18 cùng người dùng, vá lỗi, gắn thẻ phát hành `v0.1.0` | AC01 đến AC18 | R-01 đến R-05 | M | |

Thống kê: Sprint 1 còn 7 lát, Sprint 2 có 14, Sprint 3 có 7, Sprint 4 có 9, Sprint 5 có 9, Sprint 6 có 9 (cộng 3 tùy chọn), giai đoạn R có 6; tổng 61 lát.

---

## 3. Quyết định cần người dùng chốt (AI không tự quyết)

| Q | Câu hỏi | Khuyến nghị | Chặn lát |
|---|---|---|---|
| Q1 | Ai trừ `available_quantity_kg` và khi nào? Hoàn lại khi hủy đơn? | Trừ khi tạo đơn, trong transaction có khóa hàng; cộng lại khi hủy đơn | S4-06, S5-01 |
| Q2 | "Hai bên xác nhận" thỏa thuận nghĩa là gì? Một RFQ sinh một hay nhiều đơn? | Bên nhận chấp nhận đề xuất mới nhất là đủ; một thỏa thuận sinh một đơn | S4-06 |
| Q3 | Ý nghĩa trạng thái đơn "Chờ xác nhận" khi đơn sinh từ thỏa thuận đã xác nhận? | Làm rõ: chờ hai bên xác nhận thông tin giao nhận; hoặc bỏ trạng thái này | S5-01, S5-02 |
| Q4 | Một chủ tài khoản có một hay nhiều hộ nuôi? | Một (đã có ràng buộc duy nhất; nới lỏng sau nếu cần) | S2-02 |
| Q5 | Danh mục khởi tạo: loại tôm, phân hạng kích cỡ, danh sách khu vực Sông Cầu (nội dung thật, do người dùng cung cấp hoặc xác minh) | Người dùng cung cấp danh sách; AI chỉ nạp bằng seeder | S2-01 |
| Q6 | Mọi tin đăng đều phải qua kiểm duyệt hay có chế độ bật/tắt? | Luôn kiểm duyệt trong MVP | S2-09, S2-10 |
| Q7 | Lưu trữ tệp: tài liệu xác minh (bắt buộc riêng tư) và ảnh tin đăng (Cloudinary hay disk công khai) | Tài liệu: disk riêng tư; ảnh: chọn khi làm S2-08 theo khả năng triển khai | S2-05, S2-08 |
| Q8 | Bản đồ: Leaflet + OpenStreetMap hay bản đồ tĩnh (ảnh/SVG có vùng bấm được)? | Bản đồ tĩnh trước nếu muốn đơn giản và riêng tư; Leaflet nếu cần phóng to, kèm ghi công OSM và cấu hình CSP | S3-03, S3-06 |
| Q9 | Thời hạn hiệu lực của RFQ và báo giá | **Đã chốt (16/12/2026):** RFQ 7 ngày, báo giá 3 ngày, có thể cấu hình | ~~S4-01, S4-05~~ (đã gỡ chặn) |
| Q10 | Thông báo trong MVP: chỉ trong hệ thống hay thêm email/SMS? | Chỉ trong hệ thống; email/SMS để sau MVP | S6-06 |
| Q11 | Quên mật khẩu và đổi mật khẩu (SDPS có, PRD v1.1 không có) | Làm sau Lát 6C nếu cần dùng thật; cần chốt cơ chế (email hoặc mã OTP) | (lát tùy chọn P-1, xem mục 4) |
| Q12 | Quản lý nội dung (CMS) làm khi nào? | Sau S6-09 nếu muốn trong MVP; hoặc sau MVP | S6-C1 đến S6-C3 |
| Q13 | Môi trường triển khai: máy chủ, tên miền, HTTPS | Chốt trước khi bắt đầu giai đoạn R | R-04 |
| Q14 | Cân nhiều đợt cho một đơn? Sửa kết quả đối soát sau hoàn tất? | Một lần cân; cho sửa có số phiên bản và lưu vết, hai bên xác nhận lại | S5-03, S5-04 |
| Q15 | Cách tạo tài khoản Admin | Lệnh artisan nhập email và mật khẩu, không có API đăng ký Admin | 7A |
| Q16 | Công cụ kiểm thử đầu-cuối (ví dụ Playwright) có được cài không? | Có, ở giai đoạn R, sau khi người dùng duyệt | R-02 |

---

## 4. Việc nợ cần xử lý (không thuộc một lát riêng)

| Việc | Khi nào |
|---|---|
| Sửa `PROGRESS.md`: hash Lát 2, các ô "This commit", nhãn Sprint, tách 6A thành các dòng, nêu cụ thể 4 cảnh báo tương phản | Ngay, trước 6B-1 |
| Cảnh báo tương phản trang chủ: cảnh báo nào không đạt WCAG AA cho chữ thường thì phải sửa màu | Trước khi xác nhận 6A |
| Khu vực bản đồ trang chủ (Section 9) | Làm ở S3-06 |
| Ảnh AVIF chưa tối ưu; ảnh thật theo `docs/frontend/IMAGES.md` | Người dùng cung cấp; tối ưu trong 7B hoặc R-03 |
| 6 cảnh báo dependency dev, Pint 4 file mặc định, PHPStan, xác nhận việc dùng Tailwind CSS | Lát 7B |
| Thu hồi token khi khóa tài khoản | S6-01 |
| P-1 (tùy chọn): quên mật khẩu và đổi mật khẩu | Sau Q11 |
| Khoảng trống mã yêu cầu giữa PRD v1.1 và SDPS (chọn một hệ mã) | Trước R-05 |

---

## 5. Lát cắt kế tiếp ngay (theo thứ tự)

1. **`S4-01`** (API tạo RFQ — đã gỡ chặn `Q9`) → `S4-02` → `S4-03` → `S4-04` → `S4-05`.
2. Trước **`S4-06`** (xác nhận thỏa thuận): chủ dự án chốt `Q1` và `Q2`.
3. Sau `S4-06`: triển khai các lát UI Sprint 4 **`S4-07` → `S4-08` → `S4-09`** (bắt buộc đọc `docs/ui_spec_sprint4_rfq_and_negotiation.md`).
4. `S2-14` (UI Admin duyệt xác minh & kiểm duyệt tin) tiếp tục dời làm cùng Sprint 6 theo `docs/ui_spec_sprint6_b2c_notifications_and_admin.md`; `S3-07` tạm hoãn sang `R-03`.

Câu giao việc mẫu: `Làm lát <mã> trong docs/ROADMAP.md. Thực hiện theo AI_WORKFLOW.md (nếu là lát UI, kiểm tra và đọc trước file đặc tả UI tương ứng trong bảng ánh xạ tại Mục 0).`
