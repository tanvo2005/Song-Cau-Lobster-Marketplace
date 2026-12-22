# SC-Lobster – Quy ước dự án (v2, nghiêm ngặt)
 
> Đưa file này cho AI ở đầu MỖI phiên làm việc. Quy ước này có tính bắt buộc: code không đáp ứng thì không được merge.
> Mức độ: **PHẢI** = bắt buộc, **KHÔNG ĐƯỢC** = cấm, **NÊN** = mặc định, cần lý do nếu bỏ qua.
 
---
 
## 0. Nguồn sự thật (đọc trước khi code)
 
| Nội dung           | Nguồn                                                          |
| ------------------ | -------------------------------------------------------------- |
| Yêu cầu nghiệp vụ  | `PRD_SC-Lobster_v1_1.docx` và `SDPS_SC-Lobster_v1.1.docx`      |
| Schema CSDL        | `sc_lobster_schema.sql` + migration đã commit                  |
| Thiết kế giao diện | `PRODUCT.md`, `DESIGN.md` (Impeccable) và, với màn hình đã có thiết kế, ảnh trong `docs/design/` cùng file nội dung đi kèm; thứ tự ưu tiên ở mục 6.1 |
| Quy ước code       | file này                                                       |
 
Khi các nguồn mâu thuẫn nhau hoặc yêu cầu mơ hồ: **DỪNG và hỏi**, không tự quyết nghiệp vụ.
 
Quyết định đã chốt (không đổi nếu chưa có ADR mới, xem mục 12):
 
- Đăng nhập bằng **email**; `phone` bắt buộc nhưng chỉ để liên hệ giao dịch.
- Tài khoản mới ở trạng thái **active** ngay sau đăng ký.
- 1 tài khoản = 1 vai trò; chỉ FARMER, TRADER, CUSTOMER được tự đăng ký; ADMIN không bao giờ tự đăng ký.
- Frontend chỉ dùng **React JavaScript (JSX)**, KHÔNG dùng TypeScript (chủ dự án chọn). Chi tiết ở mục 4.4.
 
---
 
## 1. Nguyên tắc chung về code sạch
 
1. **Dễ đọc hơn thông minh.** Code được đọc nhiều hơn viết. Chọn cách rõ ràng nhất, không chọn cách ngắn nhất.
2. **Tên phải nói lên ý định.** Hàm là động từ (`registerUser`), biến/class là danh từ (`orderTotal`). KHÔNG ĐƯỢC dùng tên mơ hồ: `data`, `info`, `temp`, `handle`, `process`, `manager`, `utils` (ngoại lệ có lý do).
3. **Một hàm làm một việc.** Hàm NÊN ≤ 30 dòng, tối đa 3 tham số (nhiều hơn thì gom thành object/DTO), độ lồng ≤ 3 cấp. Dùng _early return_ thay cho `if/else` lồng nhau.
4. **Một file/class một trách nhiệm** (SRP). Class NÊN ≤ 250 dòng; file React component NÊN ≤ 200 dòng.
5. **DRY có chừng mực.** Lặp lần thứ 3 mới trừu tượng hoá (rule of three). KHÔNG ĐƯỢC trừu tượng hoá sớm.
6. **YAGNI.** KHÔNG ĐƯỢC viết code, cột, bảng, tham số cho "sau này có thể cần". Phase 2 để Phase 2.
7. **Không magic number/string.** Dùng hằng, enum, config. Trạng thái và vai trò PHẢI dùng enum (`app/Enums`, `src/constants`).
8. **Comment giải thích "tại sao", không giải thích "cái gì".** Code tự mô tả; comment dùng cho lý do nghiệp vụ, ví dụ ghi mã BR (`// BR07: số lượng còn lại không âm`).
9. **KHÔNG ĐƯỢC để lại:** code chết, code bị comment, `dd()`, `dump()`, `console.log`, TODO không có người/issue đi kèm.
10. **Fail fast, fail loud.** Kiểm tra đầu vào ở biên hệ thống; lỗi không được nuốt im (`catch {}` rỗng bị cấm).
11. **Đổi hành vi và đổi cấu trúc không chung một commit** (refactor tách riêng khỏi feature).
12. **Boy Scout Rule:** để code sạch hơn lúc bạn tìm thấy, nhưng trong phạm vi lát cắt đang làm.
 
---
 
## 2. Backend – Laravel 12
 
### 2.1 Kiến trúc phân lớp
 
```
Route -> Middleware -> FormRequest -> Controller -> Service -> (Repository/Model) -> DB
                                          |
                                      Resource (định dạng response)
```
 
| Lớp         | Được làm                                  | KHÔNG ĐƯỢC                                     |
| ----------- | ----------------------------------------- | ---------------------------------------------- |
| Controller  | Nhận request, gọi 1 Service, trả Resource | Chứa nghiệp vụ, truy vấn DB, validate thủ công |
| FormRequest | Validate + authorize đầu vào              | Chứa nghiệp vụ                                 |
| Service     | Nghiệp vụ, transaction, phát event        | Đọc `request()`, trả response HTTP             |
| Model       | Quan hệ, scope, cast                      | Nghiệp vụ nhiều bước, gọi HTTP/mail            |
| Resource    | Quyết định field nào được trả ra          | Truy vấn thêm (tránh N+1)                      |
 
- Tổ chức theo **module** (Auth, User, Farm, Supply, Rfq, Order, ...), mỗi module có Controller/Request/Service/Resource riêng.
- Service PHẢI nhận **DTO hoặc tham số có kiểu**, không nhận `Request`.
- Dùng **Policy** cho phân quyền theo đối tượng (ví dụ "chỉ chủ hộ mới sửa tin của mình"), **middleware** cho phân quyền theo vai trò.
- Dùng **Event/Listener hoặc Job** cho tác vụ phụ (gửi thông báo, ghi audit), không nhét vào Service chính.
 
### 2.2 Chuẩn PHP
 
- Mọi file PHP PHẢI có `declare(strict_types=1);` cho code mới.
- PHẢI khai báo kiểu tham số, kiểu trả về, kiểu thuộc tính. KHÔNG ĐƯỢC dùng `mixed` khi biết kiểu.
- Tuân thủ PSR-12; format bằng **Laravel Pint** (`./vendor/bin/pint`). Phân tích tĩnh bằng **Larastan** (PHPStan level ≥ 6, nâng dần).
- Class `final` mặc định cho Service/DTO/Enum trừ khi cần kế thừa.
- Ưu tiên composition hơn inheritance; ưu tiên constructor injection, KHÔNG ĐƯỢC dùng `app()`/facade tuỳ tiện trong logic nghiệp vụ nếu có thể inject.
 
### 2.3 Cơ sở dữ liệu & Eloquent
 
- Mọi thay đổi DB qua **migration**. KHÔNG ĐƯỢC sửa migration đã commit/đã chạy trên môi trường chung; tạo migration mới.
- Tên bảng/cột `snake_case`, bám đúng `sc_lobster_schema.sql`. KHÔNG ĐƯỢC tự thêm/đổi/xoá cột khi chưa hỏi.
- **Tiền VNĐ: `DECIMAL(15,0)`; khối lượng: `DECIMAL(12,3)`**. KHÔNG ĐƯỢC dùng float. Phép tính tiền dùng `bcmath` hoặc để DB tính (generated column), KHÔNG tính bằng float PHP.
- Mass assignment: `$fillable` chỉ chứa field người dùng được phép tự sửa. `role_id`, `status`, `*_by`, `verification_status` KHÔNG BAO GIỜ nằm trong `$fillable`.
- **Chống N+1:** PHẢI dùng `with()` khi trả danh sách có quan hệ. Bật `Model::preventLazyLoading()` ở môi trường non-production.
- Mọi danh sách PHẢI **phân trang** (mặc định 20, tối đa 100). KHÔNG ĐƯỢC `->get()` toàn bảng cho endpoint công khai.
- Thao tác ghi nhiều bước PHẢI bọc `DB::transaction`. Chỗ cạnh tranh (trừ số lượng nguồn cung, tạo đơn) PHẢI khoá: `lockForUpdate()` hoặc `row_version`.
- **Chống deadlock InnoDB (bắt buộc):** CẤM khóa đọc theo khoảng (`lockForUpdate()` / `sharedLock()` chỉ dùng với điều kiện bằng trên khóa chính hoặc khóa duy nhất; không kết hợp `ORDER BY`, `LIMIT` hay cột thường để tránh `supremum`/gap lock); mọi giao dịch chạm nhiều bảng PHẢI tuân thứ tự khóa toàn cục đã ghi trong ADR (ví dụ luồng RFQ: `rfqs` → `supply_listings` → `quotations` theo PK).
- Truy vấn nặng/lọc nhiều tiêu chí PHẢI có index phù hợp và kiểm tra bằng `EXPLAIN`.
- Dữ liệu giao dịch (rfq, quotation, order, settlement, payment) KHÔNG ĐƯỢC xoá cứng; dữ liệu đối soát đã hoàn tất KHÔNG ĐƯỢC sửa mà không ghi vết (BR26).
 
### 2.4 Quy ước API
 
- Prefix `/api/v1`. JSON. Xác thực Bearer token (Sanctum). Tên route danh từ số nhiều: `POST /api/v1/rfqs`, `GET /api/v1/orders/{order}`.
- Thành công: `{ "data": ..., "message": "..." }`; danh sách kèm `meta` (phân trang).
- Lỗi thống nhất: `{ "message": "...", "errors": { "field": ["..."] } }` (422) hoặc `{ "message": "..." }` (các mã khác). Xử lý tập trung ở exception handler, KHÔNG rải `try/catch` trả JSON trong controller.
- Mã HTTP: 200, 201, 204, 401 (chưa đăng nhập), 403 (sai quyền), 404, 409 (xung đột trạng thái), 422 (dữ liệu sai), 429 (rate limit). KHÔNG ĐƯỢC trả 200 kèm cờ lỗi.
- Thông báo cho người dùng bằng **tiếng Việt**, ngắn gọn, không lộ chi tiết kỹ thuật (NFR07). Chuỗi nằm trong `lang/vi`, không hard-code trong code.
- Response PHẢI qua **API Resource**; KHÔNG ĐƯỢC trả thẳng model (dễ lộ cột).
- Endpoint đổi trạng thái là hành động rõ nghĩa: `POST /orders/{order}/confirm`, không dùng `PATCH status` tuỳ ý. Mọi chuyển trạng thái PHẢI kiểm tra "từ trạng thái nào được sang trạng thái nào" trong Service.
- Thay đổi phá vỡ tương thích → tăng version (`/v2`), không sửa im lặng `/v1`.
 
### 2.5 Xử lý lỗi & log
 
- Dùng **exception nghiệp vụ** riêng (`InsufficientSupplyException`, `InvalidStatusTransitionException`), map sang mã HTTP ở handler.
- Log có cấu trúc kèm ngữ cảnh (`user_id`, `order_id`, request id). KHÔNG ĐƯỢC log mật khẩu, token, tài liệu xác minh, số điện thoại đầy đủ.
- Hành động quan trọng (xác minh, duyệt/ẩn tin, đổi báo giá, đổi trạng thái đơn, khoá user) PHẢI ghi `audit_logs` hoặc `order_events` (NFR14).
 
---
 
## 3. Bảo mật (áp dụng cả backend và frontend)
 
Kiểm tra theo OWASP Top 10. Tối thiểu:
 
- **Phân quyền ở server** cho MỌI endpoint (NFR04). Frontend ẩn nút chỉ là tiện lợi, không phải bảo mật.
- **Chống IDOR:** mọi truy cập theo `{id}` PHẢI kiểm tra quyền sở hữu/liên quan (người mua/người bán của đơn, chủ tin đăng, ...). Có test riêng cho từng endpoint: user A KHÔNG xem/sửa được dữ liệu của user B.
- Mật khẩu: băm bằng `Hash` của Laravel (NFR03), tối thiểu 8 ký tự, kiểm tra độ mạnh; KHÔNG ĐƯỢC trả/log mật khẩu.
- **Rate limit** cho đăng nhập, đăng ký, quên mật khẩu (`throttle`). Thông báo đăng nhập sai KHÔNG tiết lộ email có tồn tại hay không.
- Token Sanctum: có hạn dùng, thu hồi khi đăng xuất/khoá tài khoản. Tài khoản `locked` bị chặn ở mọi request, không chỉ lúc đăng nhập.
- Dùng Eloquent/query builder tham số hoá; KHÔNG ĐƯỢC nối chuỗi SQL từ input. Raw SQL cần ghi chú lý do.
- Upload: kiểm tra MIME thật, giới hạn kích thước, đổi tên file. **Tài liệu xác minh lưu ở disk private**, truy cập qua endpoint có kiểm quyền hoặc signed URL ngắn hạn (NFR05). KHÔNG ĐƯỢC đưa lên bucket công khai.
- **Riêng tư vị trí (NFR15, BR24):** `rafts.latitude/longitude` KHÔNG BAO GIỜ nằm trong Resource công khai; công khai chỉ dùng toạ độ tâm khu vực.
- Không lưu số thẻ/số tài khoản ngân hàng (BR27).
- CORS chỉ cho origin của frontend; HTTPS bắt buộc ở môi trường thật (NFR06); bật `APP_DEBUG=false` ngoài local.
- Bí mật (`.env`, key) KHÔNG ĐƯỢC commit. Có `.env.example` đủ biến, không chứa giá trị thật.
- Cập nhật phụ thuộc định kỳ; chạy `composer audit` và `npm audit`; không thêm thư viện mới khi chưa hỏi (xem mục 11).
 
---
 
## 4. Frontend – React + Vite
 
### 4.1 Cấu trúc
 
```
frontend/src/
├── app/            # khởi tạo, router, providers
├── features/       # mỗi tính năng một thư mục (auth, farm, supply, rfq, order, ...)
│   └── auth/
│       ├── api/        # gọi API của feature
│       ├── components/ # component riêng của feature
│       ├── hooks/
│       └── pages/
├── components/     # UI dùng chung (Button, Input, Modal...) – theo DESIGN.md
├── lib/            # http client, format tiền/ngày, helpers thuần
└── constants/      # enum, hằng số
```
 
- Feature KHÔNG ĐƯỢC import trực tiếp từ nội bộ feature khác; chỉ qua `index.js` công khai hoặc `components/`/`lib/`.
- Đuôi file: file có JSX dùng `.jsx` (component, trang); file không có JSX dùng `.js` (api, hook, lib, constants); file test dùng `.test.jsx` hoặc `.test.js`. Component đặt tên `PascalCase.jsx`, hook `useXxx.js`.
 
### 4.2 Code sạch ở React
 
- Component là **hàm nhỏ, một trách nhiệm**. Tách logic dùng lại ra **custom hook**, tách gọi API ra lớp `api/`, KHÔNG ĐƯỢC gọi `fetch/axios` trực tiếp trong component.
- Đường dẫn trong module `api/` luôn tương đối so với base URL của `httpClient` (bắt đầu bằng `/...`, KHÔNG chứa tiền tố `/api/v1`); mọi module API PHẢI có test kiểm URL cuối cùng sau khi ghép base URL.
- Frontend dùng **JavaScript và JSX** (xem mục 4.4: cấm TypeScript). Dùng JSDoc cho hàm dùng chung, dữ liệu có cấu trúc và các ranh giới API (`@param`, `@returns`, `@typedef`); giữ module rõ ràng, không dựa vào kiểu ngầm khó hiểu.
- Vì không có kiểm tra kiểu lúc build, PHẢI bù bằng: ESLint nghiêm (bật `react-hooks/rules-of-hooks`, `react-hooks/exhaustive-deps`, `no-unused-vars`, `no-undef`), giá trị mặc định rõ ràng cho props, kiểm tra dữ liệu từ API ở lớp `api/` trước khi đưa vào component, và test cho component nhận dữ liệu từ server.
- State: ưu tiên state cục bộ; không lưu dữ liệu dẫn xuất vào state. Dữ liệu từ server đi qua lớp API; chỉ thêm thư viện cache sau khi được duyệt, không mặc định dùng TanStack Query.
- `useEffect` chỉ cho đồng bộ với hệ thống ngoài; KHÔNG ĐƯỢC dùng để tính toán dữ liệu hiển thị.
- Mọi danh sách có `key` ổn định (id), không dùng index khi danh sách đổi thứ tự.
- Mọi form: validate phía client (trải nghiệm) **và** hiển thị lỗi từ server (nguồn sự thật). Disable nút gửi khi đang submit (chống gửi đôi).
- Mọi màn hình dữ liệu PHẢI có đủ 4 trạng thái: **đang tải, rỗng, lỗi, có dữ liệu**.
- Token: theo ADR-0002, Lát 6B lưu token trong `localStorage`; KHÔNG ĐƯỢC log token; xử lý 401 tập trung (chuyển về đăng nhập), 403 hiển thị "không có quyền". Không lưu token hoặc giả lập xác thực trong Lát 6A.
- Route bảo vệ theo vai trò ở client chỉ để điều hướng, quyền thật do server quyết định.
- **Quy ước hiển thị và nhập số (tiền tệ & khối lượng):**
  - Tiền VNĐ: hiển thị bằng `Intl.NumberFormat('vi-VN')` với đơn vị rõ (`đ`, `VNĐ/kg`); KHÔNG ĐƯỢC tính tiền bằng `float` ở client để ghi nhận kết quả; số liệu cuối do server trả.
  - Khối lượng (`*_kg`): hợp đồng API luôn là chuỗi `DECIMAL(12,3)` chuẩn dấu chấm (VD `"52.000"`), nhưng mọi nơi hiển thị trên giao diện PHẢI dùng hàm dùng chung `formatQuantityKg` / `formatQuantityNumber` tại `frontend/src/lib/quantityFormat.js` (dấu phẩy `,` cho thập phân, dấu chấm `.` chỉ ngăn cách hàng nghìn khi phần nguyên ≥ 4 chữ số, bỏ số `0` thừa, không dùng `float`, giá trị rỗng/lỗi hiển thị `—`).
  - Nhập khối lượng: điền sẵn khi sửa bằng `formatQuantityForInput` (rút gọn, không dấu chấm ngăn cách hàng nghìn); phân tích & chuẩn hóa bằng `parseQuantityInput` (nhận `,` hoặc `.` làm dấu thập phân tối đa 3 chữ số, báo lỗi tiếng Việt nếu khớp mẫu ngăn cách hàng nghìn như `1.250`, gửi API dạng chuỗi chuẩn dấu chấm).
  - Thông báo tiếng Việt ở backend: mọi nơi nội suy khối lượng vào văn bản hiển thị cho người dùng PHẢI gọi `DecimalQuantity::formatVietnamese()`.
- Ngôn ngữ giao diện: tiếng Việt, thuật ngữ đơn giản cho người dùng địa phương (NFR07); chuỗi tập trung, không rải khắp component.
 
### 4.3 Khả năng truy cập, responsive, hiệu năng
 
- Responsive mobile-first (NFR09); thử tối thiểu ở 360px và 1280px.
- HTML ngữ nghĩa (`button`, `label`, `nav`, `main`), mọi input có `label`, ảnh có `alt`, thứ tự heading hợp lý, điều khiển được bằng bàn phím và có focus rõ ràng, tỉ lệ tương phản đạt WCAG AA, vùng chạm ≥ 44px.
- Trang thông thường phản hồi ≤ 3 giây (NFR01/02): lazy-load route, tối ưu ảnh (kích thước phù hợp, `loading="lazy"`), phân trang/ảo hoá danh sách dài.
- Quy tắc UX chi tiết (biểu mẫu, phản hồi, trạng thái, tiếng Việt, mạng yếu) ở mục 6.5; công cụ kiểm soát ở mục 6.
 
### 4.4 Chỉ dùng JavaScript, cấm TypeScript
 
Quyết định của chủ dự án: frontend dùng **React JavaScript (JSX)**. Muốn đổi phải có ADR mới (mục 12).
 
- KHÔNG ĐƯỢC tạo file `.ts`, `.tsx`, `.d.ts`; KHÔNG ĐƯỢC thêm `tsconfig.json`, `typescript`, `typescript-eslint`, hay bất kỳ gói `@types/*` nào.
- KHÔNG ĐƯỢC dùng chú thích `// @ts-check` hoặc `// @ts-ignore` làm cơ chế kiểm tra kiểu. Kiểu dữ liệu chỉ mô tả bằng JSDoc để đọc hiểu.
- KHÔNG ĐƯỢC thêm thư viện kiểm tra kiểu runtime (ví dụ `prop-types`, `zod`) khi chưa được duyệt theo mục 11.
- Cú pháp: ES modules (`import`/`export`), KHÔNG dùng `require`; ưu tiên `const`, không dùng `var`; so sánh bằng `===`.
- Scaffold hoặc công cụ sinh code (Vite, generator...) PHẢI chọn mẫu **React (JavaScript)**, không chọn mẫu TypeScript.
- Kiểm tra trước commit: không có file `.ts`/`.tsx` trong `frontend/` (loại trừ `node_modules`).
 
---
 
## 5. Kiểm thử
 
- **Mỗi endpoint có Feature test** bám Acceptance Criteria; mã AC/BR ghi trong tên test hoặc docblock.
- Test PHẢI phủ: đường thành công, dữ liệu sai (422), chưa đăng nhập (401), sai vai trò (403), truy cập dữ liệu người khác (IDOR), tài khoản bị khoá, trùng lặp/xung đột (409).
- Logic nghiệp vụ phức tạp (tính giá trị cuối, chuyển trạng thái, trừ số lượng) có **unit test** riêng, gồm ca biên (0, âm, làm tròn, đua nhau).
- Test PHẢI độc lập, chạy lại được, dùng `RefreshDatabase` + factory; KHÔNG ĐƯỢC phụ thuộc thứ tự chạy hay dữ liệu có sẵn.
- Frontend: test component quan trọng (form, route bảo vệ) bằng Vitest + Testing Library (file `.test.jsx`/`.test.js`); kiểm thử theo hành vi người dùng, không theo chi tiết cài đặt.
- Test của module `api/` PHẢI dùng `httpClient` thật và mock ở `fetch`, kiểm tra URL cuối cùng khớp chính xác (`===` / `toHaveBeenCalledWith`, cấm `url.includes` cho đường dẫn API); test của trang có thể mock module `api/` nhưng KHÔNG ĐƯỢC viết tiền tố `/api/v1` trong assertion.
- Bug được sửa PHẢI kèm test tái hiện bug trước khi sửa.
- Mục tiêu: logic nghiệp vụ lõi (Service) phủ ≥ 80%; không hạ độ phủ khi merge.
 
---
 
## 6. Giao diện: Impeccable và UI/UX Pro Max
 
Giao diện được kiểm soát bởi `DESIGN.md` cùng hai công cụ: **Impeccable** (thực thi và kiểm tra) và **UI/UX Pro Max** (tra cứu và rà soát UX). Mọi thay đổi giao diện PHẢI đi qua cả hai cổng này; thiếu bằng chứng ở mục 6.6 thì giao diện chưa được coi là xong.
 
### 6.1 Vai trò và thứ tự ưu tiên
 
| Công cụ | Vai trò | Tính chất |
| --- | --- | --- |
| [Impeccable](https://impeccable.style) | Lập kế hoạch (`shape`), kiểm (`audit`, `critique`), làm cứng (`harden`), hoàn thiện (`polish`), quét tự động (`detect`) | BẮT BUỘC |
| UI/UX Pro Max (`nextlevelbuilder/ui-ux-pro-max-skill`) | Kho quy tắc UX và checklist trước khi giao: tương tác, biểu mẫu, điều hướng, biểu đồ, truy cập | BẮT BUỘC dùng để rà soát; KHÔNG dùng để dựng lại nhận diện |
 
Khi các nguồn chỉ dẫn mâu thuẫn, áp dụng theo thứ tự (số nhỏ thắng):
 
1. Thiết kế và quyết định đã được chủ dự án duyệt: ảnh trong `docs/design/`, file nội dung đi kèm (ví dụ `HOMEPAGE_CONTENT.md`), ADR.
2. `PRODUCT.md` và `DESIGN.md`.
3. Impeccable.
4. UI/UX Pro Max.
 
Hai ràng buộc đứng ngoài thứ tự trên:
 
- **Sàn bắt buộc:** mục 3 (bảo mật), mục 4.3 (a11y, responsive, hiệu năng) và quy tắc 6.5 KHÔNG ĐƯỢC bị hạ thấp bởi thiết kế hay công cụ nào. Khi thiết kế đã duyệt vi phạm sàn này (ví dụ tương phản dưới AA), AI PHẢI báo và đề xuất phương án gần thiết kế nhất mà đạt chuẩn, rồi chờ chủ dự án duyệt. KHÔNG ĐƯỢC giữ nguyên chỗ vi phạm, cũng KHÔNG ĐƯỢC tự đổi màu/font/bố cục.
- Công cụ cấp dưới không được ghi đè cấp trên. Impeccable và UI/UX Pro Max mâu thuẫn nhau thì theo Impeccable (đã gắn với `DESIGN.md`) và ghi mâu thuẫn vào báo cáo.
 
### 6.2 Impeccable (bắt buộc)
 
- Cài MỘT lần theo cách chính thức phù hợp công cụ AI đang dùng; KHÔNG cài trùng hai cách trong cùng workspace. Sau khi cài PHẢI mở lại phiên/cửa sổ để lệnh `/impeccable` xuất hiện.
- `PRODUCT.md` và `DESIGN.md` đã được commit và là nguồn sự thật. KHÔNG ĐƯỢC chạy lại `/impeccable init` khi hai file đã tồn tại (tránh ghi đè). Muốn đổi thì sửa có chủ đích và ghi vào PR/ADR.
- SC-Lobster là ứng dụng thao tác: register **product**. Chỉ trang giới thiệu/landing công khai dùng register **brand**; việc này PHẢI ghi trong `DESIGN.md`.
- Quy trình cho MỘT màn hình mới hoặc sửa lớn: `/impeccable shape` → code theo `DESIGN.md` → `/impeccable audit` → sửa → `/impeccable critique` (màn hình chính) → `/impeccable harden` (bắt buộc với form, luồng lỗi, danh sách, dữ liệu động, menu mobile) → `/impeccable polish` → `detect`.
- `detect` PHẢI chạy HAI lần: trên source (`npx impeccable detect src/`) và trên trang đang chạy (`npx impeccable detect http://localhost:5173`). Chỉ quét source là chưa đủ vì các luật cần trang render (chữ nhỏ, tương phản...) không chạy; kết quả đó là "đếm thiếu", không phải "sạch".
- Mỗi cảnh báo PHẢI thuộc một trong ba loại: đã sửa; giữ có chủ đích (ghi lý do ngay tại chỗ và vào mục "Ngoại lệ có chủ đích" của `DESIGN.md`); hoặc Mức 2 chờ duyệt (6.4).
- KHÔNG ĐƯỢC giả lập Impeccable. Lệnh không chạy được thì DỪNG, báo lỗi nguyên văn và cách khắc phục. Chỉ ghi "đã chạy" khi có đầu ra thật. Tự đánh giá bằng mắt KHÔNG thay thế được lệnh.
- KHÔNG ĐƯỢC hard-code màu, cỡ chữ, khoảng cách; dùng token trong `DESIGN.md`. Thành phần dùng lại được thì rút vào `components/` (`/impeccable extract`) thay vì sao chép.
- Khi `DESIGN.md` thay đổi, ghi vào PR và cập nhật các màn hình bị ảnh hưởng trong cùng PR hoặc issue theo dõi.
 
### 6.3 UI/UX Pro Max (bắt buộc rà soát)
 
- Là công cụ mã nguồn mở của cộng đồng, chạy bằng script Python (cần Python 3). Cài mới là thêm công cụ nên PHẢI được chủ dự án đồng ý (mục 11). Trước khi bật PHẢI đọc `SKILL.md` và script của nó (skill là chỉ dẫn mà AI sẽ tuân theo), ghim phiên bản, chỉ lấy từ nguồn chính thức. Chưa cài thì ghi "chưa cài", KHÔNG tự cài.
- Cách dùng bắt buộc:
  - Với màn hình ứng dụng mới: tra cứu các quy tắc UX liên quan (tương tác, biểu mẫu, điều hướng, truy cập, biểu đồ) TRƯỚC khi code, và nêu những quy tắc nào được áp dụng trong đặc tả.
  - Trước khi giao: chạy checklist trước giao hàng (pre-delivery) của skill cho màn hình, ghi kết quả vào báo cáo.
- Giới hạn:
  - KHÔNG ĐƯỢC dùng chế độ sinh hệ thiết kế để thay đổi màu, font, phong cách đã chốt trong `DESIGN.md` hoặc ảnh thiết kế.
  - KHÔNG ĐƯỢC lưu file hệ thiết kế mới vào repo (ví dụ tùy chọn `--persist`) khi chưa được chủ dự án yêu cầu. Nếu có, kết quả PHẢI được hợp nhất vào `DESIGN.md`; KHÔNG giữ hai bộ token song song.
  - Gợi ý nào khác thiết kế đã duyệt chỉ là đề xuất (Mức 2), trừ khi thuộc nhóm bắt buộc ở 6.4.
 
### 6.4 Phân loại phát hiện: Mức 1 và Mức 2
 
| Mức | Gồm | Xử lý |
| --- | --- | --- |
| **Mức 1** (bắt buộc) | Truy cập (a11y), tương phản AA (chỉ đổi cách dùng màu; đổi giá trị token là Mức 2), bàn phím và focus, vùng chạm, responsive và tràn ngang, hiệu năng (ảnh nặng, CLS, lazy-load), trạng thái tải/rỗng/lỗi, lỗi form và phản hồi, lệch token, hard-code | PHẢI sửa trước khi xong, không cần hỏi |
| **Mức 2** (đề xuất) | Mọi thay đổi làm giao diện KHÁC thiết kế đã duyệt: bố cục, màu, font, nhãn, icon, thêm/bớt phần tử, đổi giá trị token | CHỈ đề xuất, chờ chủ dự án duyệt từng mục |
 
Mỗi mục Mức 2 PHẢI nêu: phát hiện, lý do công cụ đưa ra, đề xuất sửa cụ thể, tác động lên thiết kế. Mục Mức 2 chưa được duyệt KHÔNG chặn việc hoàn thành, nhưng PHẢI được liệt kê trong báo cáo.
 
### 6.5 Quy tắc UX bắt buộc
 
1. **Phản hồi tức thì:** thao tác của người dùng có phản hồi nhìn thấy trong ≤ 100 ms; việc > 1 giây có chỉ báo tải (spinner hoặc skeleton); nút gửi bị vô hiệu khi đang xử lý.
2. **Biểu mẫu:** nhãn (`label`) luôn hiển thị, KHÔNG dùng placeholder thay nhãn. Lỗi hiện ngay cạnh trường, nói rõ cách sửa bằng tiếng Việt, gắn `aria-describedby` hoặc `role="alert"`. Không xóa dữ liệu đã nhập khi có lỗi; sau khi gửi lỗi thì đưa focus vào trường lỗi đầu tiên. Dùng đúng `type`, `inputmode`, `autocomplete` (email, số điện thoại...).
3. **Không chỉ dùng màu để báo trạng thái:** kèm chữ hoặc icon (trạng thái đơn, lỗi, thành công).
4. **Trạng thái rỗng và lỗi có lối đi tiếp:** rỗng thì giải thích và gợi ý hành động; lỗi thì có nút thử lại. KHÔNG để màn hình trắng.
5. **Hành động khó hoàn tác** (hủy đơn, xác nhận cân, đối soát, khai báo thanh toán): có bước xác nhận mô tả cụ thể hậu quả; nút xác nhận ghi động từ rõ nghĩa, không dùng "OK".
6. **Tiếng Việt:** font PHẢI hỗ trợ đủ dấu (kiểm tra cả dấu chồng như ắ, ệ, ữ, ộ); `line-height` đoạn văn ≥ 1.5; không cố định chiều cao khiến cắt chữ; kiểm thử với chuỗi dài hơn 30–40% so với bản mẫu.
7. **Chữ:** nội dung ≥ 14 px; cỡ 12 px chỉ cho nhãn phụ không mang thông tin cần thiết; độ rộng dòng văn bản khoảng 45–75 ký tự.
8. **Điều hướng:** người dùng luôn biết mình đang ở đâu (`aria-current`) và có đường quay lại. Link là `<a>` thật, hành động là `<button>`. KHÔNG ĐƯỢC dùng link giả (`href="#"`); mục chưa có chức năng PHẢI trông không bấm được (chữ thường), không giả làm link.
9. **Mạng yếu và di động:** không phụ thuộc hover; thử với giới hạn mạng "Slow 4G". Ngân sách tham khảo: ảnh thẻ ≤ ~150 KB, ảnh rộng ≤ ~300 KB; ảnh phần đầu trang ưu tiên tải, phần còn lại `lazy`; mọi ảnh có `width`/`height` để không nhảy bố cục.
10. **Chuyển động:** vi tương tác ≤ 300 ms; hiệu ứng xuất hiện (reveal/stagger) ≤ 650 ms, bộ đếm số ≤ 1,2 giây, chỉ dùng thuộc tính GPU (`transform`, `opacity`, `clip-path`), không tự chạy lặp vô hạn trừ chỉ báo tải, không làm ảnh hưởng LCP (không đặt `opacity: 0` lên ảnh Hero/LCP), tắt/rút gọn hoàn toàn khi `prefers-reduced-motion: reduce`, giới hạn hiệu ứng hover trong `@media (hover: hover) and (pointer: fine)` và chạy hiệu ứng cuộn tối đa 1 lần qua `IntersectionObserver` dùng chung. Ngoài ra: (a) **nâng cấp tiệm tiến** — trạng thái ẩn ban đầu chỉ được áp dụng sau khi JS xác nhận có `IntersectionObserver`, không bật `prefers-reduced-motion: reduce` và phần tử nằm ngoài khung nhìn lúc tải (phần tử đã trong khung nhìn không được nháy ẩn rồi hiện lại, lỗi JS không được làm biến mất nội dung); (b) **đo hiệu năng trước/sau cùng điều kiện** trên bản build production (`vite preview`) ở cả Desktop lẫn Mobile Slow 4G/CPU 4x (trung vị 3 lượt, LCP không xấu hơn > 200 ms, CLS ≤ 0,05 hoặc không tăng so với baseline).
11. **Bảng dữ liệu trên mobile:** cuộn ngang có chủ đích trong khung riêng hoặc chuyển thành dạng thẻ; không để tràn trang.
12. **Trạng thái của thành phần tương tác:** đủ mặc định, hover, `focus-visible`, active, disabled, loading.
13. **Số liệu nghiệp vụ:** tiền VNĐ định dạng `Intl.NumberFormat('vi-VN')` kèm đơn vị, số căn phải trong bảng; mọi nơi hiển thị giá trong tin đăng PHẢI ghi rõ là **giá tham khảo**; bản đồ công khai chỉ hiện khu vực và có chú thích vị trí minh họa (NFR15).
 
### 6.6 Bằng chứng khi giao màn hình
 
Báo cáo hoặc PR của lát cắt có giao diện PHẢI kèm đủ:
 
- Đầu ra thật của các lệnh Impeccable đã chạy (`audit`, `critique`, `harden`, `polish`, `detect` source và trang chạy), bảng cảnh báo trước/sau; lệnh nào không chạy được thì ghi kèm lỗi nguyên văn.
- Kết quả rà checklist UI/UX Pro Max (hoặc ghi rõ "chưa cài").
- Đối chiếu với thiết kế gốc ở 360 / 768 / 1280 px và danh sách khác biệt còn lại.
- Danh sách Mức 2 đang chờ duyệt.
 
Thiếu một mục thì giao diện chưa "xong". Chủ dự án có thể cho phép dồn các bước kiểm sang giai đoạn sau (ví dụ giai đoạn dựng nhanh), nhưng PHẢI ghi ngoại lệ đó vào `docs/PROGRESS.md` và các bước bị dồn vẫn PHẢI làm trước khi chuyển sang "Chờ xác nhận".
 
---
 
## 7. Hiệu năng & vận hành
 
- Cấu hình qua `.env`/config, KHÔNG ĐƯỢC hard-code URL, khoá, tham số môi trường.
- Tác vụ chậm (gửi thông báo, xử lý ảnh) chạy bằng **queue**, không chặn request.
- Cache có chủ đích (danh mục loại tôm, kích cỡ, khu vực); phải có chiến lược xoá cache khi dữ liệu đổi.
- Có endpoint `/api/health` để kiểm tra sống; log lỗi tập trung; sao lưu CSDL định kỳ và có quy trình khôi phục đã thử (NFR10).
- Dockerfile/compose tái lập được môi trường dev; môi trường dev/staging/prod tách biệt.
 
---
 
## 8. Git, nhánh và Pull Request
 
- Nhánh: `main` luôn triển khai được; làm việc trên `feature/<ngan-gon>`, `fix/<ngan-gon>`, `chore/<...>`. KHÔNG ĐƯỢC push thẳng `main`.
- **Conventional Commits:** `feat(auth): ...`, `fix(order): ...`, `refactor(...)`, `test(...)`, `docs(...)`, `chore(...)`. Mỗi commit là một thay đổi có ý nghĩa, chạy được.
- Mỗi PR một lát cắt/một mục đích, ≤ ~400 dòng thay đổi có ý nghĩa; lớn hơn thì tách.
- Mô tả PR: mục tiêu, mã US/FR/BR/AC liên quan, cách kiểm thử, ảnh chụp (nếu có UI), rủi ro, việc chưa làm.
- Tự review diff của mình trước khi nhờ người khác; AI sinh code cũng PHẢI được review như code người viết.
 
### Trước khi commit (PHẢI xanh hết)
 
```bash
# backend
./vendor/bin/pint --test
./vendor/bin/phpstan analyse
php artisan test
# frontend
npm run lint
npm run test
npm run build
npx impeccable detect src/
npx impeccable detect http://localhost:5173   # quét trang đang chạy (luật cần trang render)
```
 
Lát cắt có giao diện còn PHẢI có bằng chứng ở mục 6.6 (Impeccable `audit`/`harden`/`polish`, rà UI/UX Pro Max).
 
---
 
## 9. Checklist review code (người review và AI tự rà)
 
**Đúng đắn**
 
- [ ] Đúng yêu cầu/AC; mọi BR liên quan được thực thi ở server
- [ ] Ca biên và đường lỗi được xử lý (rỗng, null, 0, trùng, đồng thời)
- [ ] Chuyển trạng thái chỉ theo đường hợp lệ
 
**Bảo mật**
 
- [ ] Có kiểm quyền (vai trò + sở hữu); không lộ trường nhạy cảm; không IDOR
- [ ] Input được validate; không SQL thô từ input; upload an toàn
 
**Chất lượng**
 
- [ ] Tên rõ nghĩa; hàm/class nhỏ; không lặp thừa; không code chết
- [ ] Không N+1; có phân trang; transaction ở thao tác nhiều bước
- [ ] Không thêm phụ thuộc/cột/phạm vi ngoài lát cắt
- [ ] Frontend không có file `.ts`/`.tsx`, `tsconfig` hay gói `@types/*`; hàm dùng chung có JSDoc
 
**Kiểm thử & vận hành**
 
- [ ] Có test cho đường thành công, lỗi, quyền; test chạy xanh
- [ ] Có log/audit cho hành động quan trọng; không log dữ liệu nhạy cảm
 
**Giao diện**
 
- [ ] Đủ 4 trạng thái (tải/rỗng/lỗi/dữ liệu); responsive; a11y cơ bản
- [ ] Theo `DESIGN.md` và thiết kế đã duyệt; không hard-code màu/cỡ chữ/khoảng cách
- [ ] `impeccable detect` đã chạy trên source VÀ trang đang chạy; mỗi cảnh báo được xếp: đã sửa / giữ có chủ đích (ghi lý do) / Mức 2 chờ duyệt
- [ ] Đã chạy `audit` (và `harden` nếu có form/luồng lỗi/dữ liệu động) và `polish`; đã rà checklist UI/UX Pro Max (hoặc ghi "chưa cài")
- [ ] Đạt quy tắc UX mục 6.5; tương phản AA; kiểm ở 360/768/1280 px; không tràn ngang
- [ ] Danh sách Mức 2 đã được báo cáo cho chủ dự án
 
---
 
## 10. Definition of Done (một lát cắt chỉ "xong" khi đủ tất cả)
 
1. Đáp ứng Acceptance Criteria của lát cắt.
2. Test mới và test cũ đều xanh; linter/phân tích tĩnh sạch.
3. Đã tự review theo checklist mục 9.
4. Không để lại code tạm, log debug, TODO mồ côi.
5. Tài liệu API/README được cập nhật nếu có thay đổi hợp đồng.
6. Migration chạy được từ DB trống và rollback được.
7. Commit/PR theo quy ước mục 8.
8. Lát cắt có giao diện: đủ bằng chứng ở mục 6.6 (Impeccable và UI/UX Pro Max), Mức 1 đã sửa hết, Mức 2 đã được liệt kê.
 
---
 
## 11. Quy tắc làm việc với AI
 
0. Mọi chức năng PHẢI làm theo AI_WORKFLOW.md (một chức năng một lúc, đủ cổng hoàn thành mới được làm tiếp)
1. Làm **MỘT lát cắt mỗi lần**. KHÔNG ĐƯỢC sửa ngoài phạm vi yêu cầu.
2. Trước khi code, AI PHẢI nêu **giả định** và **hỏi** khi yêu cầu mơ hồ; KHÔNG ĐƯỢC tự quyết nghiệp vụ hay đổi schema.
3. KHÔNG ĐƯỢC thêm thư viện, framework, hay công cụ mới khi chưa được đồng ý (nêu lý do, phương án thay thế, chi phí bảo trì). Đặc biệt KHÔNG ĐƯỢC đưa TypeScript vào frontend dưới bất kỳ hình thức nào (mục 4.4).
4. Mỗi lần trả kết quả PHẢI kèm: danh sách file thay đổi, cách chạy, cách kiểm thử, và **điểm rủi ro/đánh đổi** (nếu có).
5. Khi phát hiện lỗi hoặc mâu thuẫn trong PRD/schema/quy ước, AI PHẢI báo thay vì lặng lẽ "làm cho chạy".
6. AI KHÔNG ĐƯỢC giả định test đã chạy; chỉ khẳng định "đã chạy" khi thực sự chạy và có kết quả.
7. Giữ nhất quán với code hiện có (tên, cấu trúc, kiểu viết) hơn là áp phong cách riêng.
8. Với giao diện, AI PHẢI tuân theo mục 6: dùng Impeccable và UI/UX Pro Max, KHÔNG giả lập kết quả, KHÔNG tự đổi thiết kế đã duyệt (Mức 2 chỉ đề xuất), KHÔNG chạy lại `/impeccable init`, KHÔNG tự cài công cụ.
9. Skill/plugin của bên thứ ba chỉ được bật khi chủ dự án đồng ý, đã đọc `SKILL.md` và script, đã ghim phiên bản, chỉ lấy từ nguồn chính thức.
 
---
 
## 12. Quyết định kiến trúc (ADR)
 
Mỗi quyết định ảnh hưởng lâu dài (chiến lược lưu token, cách trừ số lượng nguồn cung, cách chốt thỏa thuận RFQ, đổi thư viện) ghi vào `docs/adr/NNNN-ten-quyet-dinh.md` gồm: **bối cảnh, quyết định, phương án đã loại, hệ quả**. Quyết định nghiệp vụ còn mở cần chốt trước Sprint 4–5:
 
- Ai trừ `available_quantity_kg`, và lúc nào (đề xuất: khi tạo đơn, trong transaction có khoá).
- "Hai bên xác nhận" thỏa thuận nghĩa là gì (đề xuất: bên nhận chấp nhận đề xuất mới nhất).
- Ý nghĩa trạng thái đơn "Chờ xác nhận".
 