# Đặc tả Thiết kế Giao diện & Triển khai — Sprint 6 (Yêu cầu mua B2C, Thông báo & Cổng Admin)

**Dự án:** SC-Lobster — Marketplace Tôm hùm Sông Cầu (Hybrid B2B + B2C)  
**Mã lát cắt:** `S6-08` (Yêu cầu mua B2C cho Khách hàng & Hộ nuôi), `S6-09` (Chuông & danh sách thông báo), `S2-14` (Admin duyệt xác minh & kiểm duyệt tin — dời từ Sprint 2), `S6-07` (Cổng Admin: Dashboard KPI, Người dùng, Danh mục, Giám sát giao dịch)  
**Yêu cầu PRD v1.1:** `US23`, `US24`, `US25`, `US26`, `US27`, `US28`, `US29`, `FR06`, `FR11`, `FR18`, `FR42`–`FR52`, `BR04`, `BR05`, `BR23`, `BR25`, `NFR05`, `NFR07`, `NFR09`, `NFR14`, `AC05`, `AC16`, `AC17`, `AC18`  
**Phụ thuộc:** API `S6-01`–`S6-06`, `S2-06`, `S2-10`, UI `S3-05` (`SupplyRoleActionBox`), `SiteHeader`, `FarmerWorkspaceLayout`, `StatusBadge`  
**Tech Stack:** React + Vite, JavaScript/JSX thuần (`ADR-0001`), Tailwind CSS v4, `lucide-react`, Vitest + Testing Library  
**Chuẩn chất lượng bắt buộc tuyệt đối:** **Impeccable** (`DESIGN.md`, `PRODUCT.md`, `npx impeccable detect` 0 cảnh báo, `impeccable shot` 3 viewport) **+** **UI/UX Pro Max** (`.agents/skills/ui-ux-pro-max/`, WCAG 2.1 AA, responsive `360px/768px/1280px`)  
**Tài liệu đối chiếu bắt buộc trong repo:** `DESIGN.md`, `PRODUCT.md`, `frontend/src/index.css`, `.agents/skills/ui-ux-pro-max/`, `CONVENTIONS.md`, `AI_WORKFLOW.md`, `SKILL.md`, `docs/ROADMAP.md`, `docs/PRD_SC-Lobster_v1.1.docx`, `docs/SDPS_SC-Lobster_v1.1.docx` (Phụ lục B8), `docs/adr/0003-sprint2-file-storage-and-upload-policy.md`, `docs/adr/0004-farm-listing-moderation-and-location-privacy.md`

---

## 1. Hướng dẫn bắt buộc dành cho AI thực thi (Làm tuần tự từng lát: `S6-08` → `S6-09` → `S2-14` → `S6-07`)

AI đọc tệp này phải tuân thủ quy trình **1 lát cắt tại 1 thời điểm** theo `AI_WORKFLOW.md`, `SKILL.md`, **Impeccable** và **UI/UX Pro Max**:

1. **Không gộp các lát vào 1 PR:** Triển khai tuần tự `S6-08` → dừng duyệt → `S6-09` → dừng duyệt → `S2-14` → dừng duyệt → `S6-07`. Riêng `S6-07` cỡ `L`, nếu vượt ~400 dòng/PR theo `CONVENTIONS.md`, đề xuất tách thành `S6-07A` (Dashboard KPI + Quản lý người dùng) và `S6-07B` (Quản lý danh mục + Giám sát giao dịch) trước khi code.
2. **Tách biệt tuyệt đối luồng B2C (`BR25`, `AC17`):** Khách hàng cá nhân (`CUSTOMER`) chỉ gửi **Yêu cầu mua hàng** đơn giản (`purchase_requests`), tuyệt đối không đưa vào quy trình RFQ B2B và không có giỏ hàng/thanh toán online (thuộc Phase 2).
3. **Không tự làm CMS (`S6-C2`/`S6-C3`):** Quản lý nội dung/bài viết/món ăn là phần tùy chọn bị chặn bởi `Q12` — không đưa vào Cổng Admin khi chưa có quyết định chốt `Q12`.
4. **Bảo mật tuyệt đối ở Cổng Admin (`BR04`, `BR23`, `NFR05`, `NFR14`, `AC18`):**
   - Toàn bộ `/admin/*` chỉ cho phép `ROLE_CODES.ADMIN` (`ProtectedRoute`).
   - Admin xem/tải tài liệu xác minh hộ nuôi **bắt buộc** đi qua `httpClient` (`GET /api/v1/verification-documents/{id}/download` dạng `Blob` → `URL.createObjectURL` → `URL.revokeObjectURL`) để server kiểm quyền và ghi `audit_logs` (`farm.verification.document.view`); không link trực tiếp, không lộ `storage_path`.
   - Trang Giám sát giao dịch (`/admin/giao-dich`) là **chỉ đọc** (`FR51`) — không có nút sửa/xóa giao dịch.
5. **TDD & Bảo vệ Header đã đăng nhập:** Viết test Vitest trước (xác nhận ĐỎ); khi thêm chuông thông báo (`S6-09`) vào `SiteHeader` (`.site-header--authenticated`), phải đo và chụp kiểm tra lại ở `360px / 768px / 1280px` (kể cả ngưỡng collapse `1360px`) để đảm bảo **0 đè / 0 cắt / 0 tràn ngang**.

---

## 2. Quy chuẩn Tuyệt đối: Impeccable & UI/UX Pro Max

### 2.1. Quy chuẩn Impeccable (`DESIGN.md` & `src/index.css`)

- **Register:** `product register` — chỉ dùng **Be Vietnam Pro** (weights `400`, `600`, `700`) qua token `font-*`, `text-body` (`16px`), `text-small` (`14px`), `text-eyebrow` (`12px`), `text-card-heading`. Không dùng serif biểu cảm.
- **Màu sắc & Tương phản WCAG AA (100% token `src/index.css`, cấm hardcode):**
  - Bề mặt: `white` (`#FFFFFF`) cho trang, thẻ KPI, bảng, modal; `mint` (`#EFF6F6`) cho thanh lọc, đầu bảng (`thead`), mục thông báo chưa đọc; `mint-badge` (`#E2F1EF`) cho hộp lưu ý Audit Log & mục Sidebar đang chọn. **Không dùng `#FAF7F2`.**
  - Nút CTA chính: nền `brand-coral` (`#F07452`) + chữ **`coral-label` (`#0E3247`)** — **cấm chữ trắng trên nền `#F07452`**.
  - Cảnh báo từ chối/khóa/lỗi validation: dùng **`text-coral` (`#B0543A`)** và cặp `status-danger-*` đạt AA.
  - Chữ chính `brand-navy` (`#0E3247`), nội dung `body` (`#52606D`), chữ phụ `muted` (`#666F7B`, cấm `#7B8794`).
- **Hình khối & Chuyển động:** Nút `rounded-lg` (`min-h-[44px]`), thẻ/modal `rounded-2xl` + bóng `card` (modal/dropdown/drawer dùng `raised`), badge `rounded-full`, `opacity-disabled`, `duration-fast`, `ease-standard`, tôn trọng `prefers-reduced-motion`.

### 2.2. Bảng 5 Trạng thái Yêu cầu mua B2C (Phụ lục B8 `SDPS`) — Bắt buộc Chữ + Icon

| Giá trị API | Nhãn hiển thị | Icon (`lucide-react`) | Cặp token trạng thái (AA `>= 4.5:1`) |
| :--- | :--- | :--- | :--- |
| `new` | Mới gửi | `Clock` | `status-warning-bg` / `status-warning-text` |
| `viewed` | Đã xem | `Eye` | `status-neutral-bg` / `status-neutral-text` |
| `responded` | Đã phản hồi | `MessageSquare` | `status-success-bg` / `status-success-text` |
| `closed` | Đã đóng | `Archive` | `status-neutral-bg` / `status-neutral-text` |
| `cancelled` | Đã hủy | `Ban` | `status-neutral-bg` / `status-neutral-text` |

### 2.3. Quy chuẩn UI/UX Pro Max (B2C Gọn nhẹ, Thông báo Không làm phiền, Admin Chính xác)

- **1 CTA chính duy nhất mỗi màn hình/modal:** Tránh cạnh tranh thị giác giữa các nút hành động duyệt/từ chối/khóa (VD: trong hàng đợi kiểm duyệt Admin, nút `Duyệt` dùng `brand-coral` + `coral-label` hoặc `brand-navy`, nút `Từ chối` / `Ẩn` / `Khóa` dùng viền `text-coral` mở Modal bắt buộc nhập lý do).
- **Thông báo dễ quét & thao tác bàn phím:** Dropdown chuông thông báo trên `SiteHeader` mở bằng click/bàn phím (`aria-expanded`), đóng bằng `Escape` hoặc bấm ngoài, phân biệt mục chưa đọc bằng nền `mint` + chữ `font-semibold` + nhãn *Chưa đọc* (không chỉ chấm tròn màu), có nút `Đánh dấu tất cả đã đọc` và liên kết `Xem tất cả thông báo`.
- **Dashboard KPI Admin trung thực (`PRODUCT.md`, `FR52`):** Chỉ hiển thị số liệu thật từ API `S6-04` (`tabular-nums`, căn rõ), không vẽ biểu đồ/KPI giả khi API chưa trả dữ liệu; kèm liên kết nhanh từ từng thẻ KPI sang danh sách quản trị tương ứng.
- **Responsive `360px / 768px / 1280px`:** Tất cả Workspace (`CustomerWorkspaceLayout`, `AdminWorkspaceLayout`) dùng Sidebar cố định Desktop (`240px`) + Drawer Mobile bàn phím; mọi bảng Admin & B2C tự chuyển Card List ở `< 768px`; nút chạm `>= 44×44px`; 0 tràn ngang.

---

## 3. Kiến trúc Route & Bản đồ File

### 3.1. Route bảo vệ theo vai trò

| Đường dẫn | Trang | Quyền | Lát cắt |
| :--- | :--- | :--- | :--- |
| `/khach-hang/yeu-cau-mua` | `CustomerPurchaseRequestsPage` (kèm `CustomerWorkspaceLayout`) | `CUSTOMER` | `S6-08` |
| `/ho-nuoi/yeu-cau-mua` | `FarmerPurchaseRequestsPage` (dùng `FarmerWorkspaceLayout`) | `FARMER` | `S6-08` |
| `/thong-bao` | `NotificationsPage` (+ chuông thông báo trên `SiteHeader`) | Mọi vai trò đã đăng nhập | `S6-09` |
| `/admin/xac-minh` | `AdminVerificationQueuePage` (kèm `AdminWorkspaceLayout`) | `ADMIN` | `S2-14` |
| `/admin/kiem-duyet-tin` | `AdminListingModerationPage` | `ADMIN` | `S2-14` |
| `/admin` | `AdminDashboardPage` (thay thế placeholder `/admin`) | `ADMIN` | `S6-07` |
| `/admin/nguoi-dung` | `AdminUsersPage` | `ADMIN` | `S6-07` |
| `/admin/danh-muc` | `AdminCatalogPage` | `ADMIN` | `S6-07` |
| `/admin/giao-dich` | `AdminTransactionsPage` (chỉ đọc) | `ADMIN` | `S6-07` |

### 3.2. Danh sách file dự kiến

| Lát | Hành động | Đường dẫn file | Trách nhiệm chính |
| :--- | :--- | :--- | :--- |
| `S6-08` | Tạo mới | `frontend/src/features/b2c/api/purchaseRequestApi.js` | Gọi `POST /purchase-requests`, `GET /purchase-requests`, `GET /purchase-requests/{id}`, cập nhật trạng thái/phản hồi qua `httpClient.js` |
| `S6-08` | Tạo mới | `frontend/src/features/b2c/components/CustomerWorkspaceLayout.jsx` | Khung Workspace Khách hàng cá nhân (Sidebar Desktop + Drawer Mobile) |
| `S6-08` | Tạo mới | `frontend/src/features/b2c/components/CreatePurchaseRequestModal.jsx` | Modal gửi yêu cầu mua B2C từ `/nguon-cung/:id` |
| `S6-08` | Tạo mới | `frontend/src/features/b2c/pages/CustomerPurchaseRequestsPage.jsx` | Danh sách & theo dõi phản hồi yêu cầu mua của Khách hàng |
| `S6-08` | Tạo mới | `frontend/src/features/b2c/pages/FarmerPurchaseRequestsPage.jsx` | Danh sách yêu cầu mua B2C đến & modal phản hồi của Hộ nuôi |
| `S6-08` | Cập nhật | `SupplyRoleActionBox.jsx`, `FarmerWorkspaceLayout.jsx`, `RoleDashboardPage.jsx`, `App.jsx` | Nối nút CTA B2C trên trang chi tiết tin, thêm menu & route |
| `S6-09` | Tạo mới | `frontend/src/features/notifications/api/notificationApi.js` | Lấy danh sách thông báo, số chưa đọc, đánh dấu đã đọc 1 / tất cả qua `httpClient.js` |
| `S6-09` | Tạo mới | `frontend/src/features/notifications/components/NotificationBell.jsx` | Chuông thông báo + Dropdown tích hợp gọn vào `SiteHeader` |
| `S6-09` | Tạo mới | `frontend/src/features/notifications/pages/NotificationsPage.jsx` | Trang `/thong-bao` (lọc `Tất cả` / `Chưa đọc`, đánh dấu đã đọc, phân trang) |
| `S2-14` | Tạo mới | `frontend/src/features/admin/components/AdminWorkspaceLayout.jsx` | Khung Workspace Admin (Sidebar 6 mục: Tổng quan, Duyệt xác minh, Kiểm duyệt tin, Người dùng, Danh mục, Giao dịch) |
| `S2-14` | Tạo mới | `frontend/src/features/admin/api/adminApi.js` | Toàn bộ API Admin (`S2-06`, `S2-10`, `S6-01..04`) qua `httpClient.js` |
| `S2-14` | Tạo mới | `frontend/src/features/admin/pages/AdminVerificationQueuePage.jsx` | Hàng đợi duyệt xác minh hộ nuôi + xem/tải tài liệu Blob URL + Duyệt / Từ chối (bắt buộc lý do) |
| `S2-14` | Tạo mới | `frontend/src/features/admin/pages/AdminListingModerationPage.jsx` | Hàng đợi kiểm duyệt tin đăng + lịch sử `listing_reviews` + Duyệt / Từ chối / Ẩn / Gỡ ẩn |
| `S6-07` | Tạo mới | `frontend/src/features/admin/pages/AdminDashboardPage.jsx` | Dashboard KPI thật từ `S6-04` + liên kết nhanh sang các hàng đợi |
| `S6-07` | Tạo mới | `frontend/src/features/admin/pages/AdminUsersPage.jsx` | Tìm, lọc vai trò/trạng thái, xem chi tiết, Khóa (bắt buộc lý do, thu hồi token) / Mở khóa |
| `S6-07` | Tạo mới | `frontend/src/features/admin/pages/AdminCatalogPage.jsx` | 3 tab quản lý danh mục: Khu vực, Loại tôm hùm, Phân hạng kích cỡ (Thêm/Sửa/Bật-Tắt `is_active`) |
| `S6-07` | Tạo mới | `frontend/src/features/admin/pages/AdminTransactionsPage.jsx` | Giám sát danh sách & trạng thái RFQ / Đơn hàng (chỉ đọc, có bộ lọc & phân trang) |
| Tests | Tạo mới | `frontend/src/features/{b2c,notifications,admin}/pages/__tests__/*.test.jsx` | Bộ test Vitest riêng cho từng lát (`S6-08`, `S6-09`, `S2-14`, `S6-07`) |

---

## 4. Đặc tả Thiết kế Chi tiết từng Lát

### 4.1. Lát `S6-08` — Yêu cầu mua B2C (`purchase_requests`)

- **Modal Gửi yêu cầu mua (`CreatePurchaseRequestModal` từ `/nguon-cung/:id` cho `CUSTOMER`):**
  - Tóm tắt nguồn cung (`bg-mint rounded-2xl p-4`): Tên tin, loại tôm, kích cỡ, khu vực, giá tham khảo (`text-coral`).
  - Biểu mẫu ngắn gọn, dễ điền trên điện thoại: **Số lượng dự kiến mua (kg)** (`> 0`), **Họ tên & SĐT liên hệ** (tự điền sẵn từ hồ sơ cá nhân `/me`, cho phép sửa nếu cần), **Ghi chú / Thời gian mong muốn** (tùy chọn).
  - Nút chính (`brand-coral` + `coral-label`): **Gửi yêu cầu mua hàng** (chống gửi đôi, hiện thông báo kèm link sang `/khach-hang/yeu-cau-mua`).
- **Trang Khách hàng `/khach-hang/yeu-cau-mua`:** Bảng Desktop → Card List Mobile hiển thị: Tin nguồn cung, Hộ nuôi, Số lượng, Ngày gửi, `StatusBadge` 5 trạng thái B2C, Nội dung phản hồi từ hộ nuôi (nếu `responded`), nút **Hủy yêu cầu** (có Modal xác nhận khi trạng thái cho phép).
- **Trang Hộ nuôi `/ho-nuoi/yeu-cau-mua`:** Lọc theo 5 trạng thái B2C, hiển thị thông tin liên hệ khách lẻ và nhu cầu mua; nút **Phản hồi** mở Modal nhập nội dung phản hồi & cập nhật trạng thái (`responded` / `closed`).

### 4.2. Lát `S6-09` — Chuông Thông báo & Trang `/thong-bao`

- **Chuông Thông báo (`NotificationBell`) trên `SiteHeader`:**
  - Nút chuông (`min-h-[44px] min-w-[44px]`, `rounded-lg`, `aria-expanded`, `aria-label="Thông báo, X chưa đọc"`) gắn badge số chưa đọc đạt tương phản AA (`brand-coral` + `coral-label` hoặc `brand-navy` + `white`, hiển thị `99+` nếu lớn hơn 99).
  - Dropdown (`bg-white rounded-2xl shadow-raised`, chiều rộng tối đa phù hợp `360px`) hiện 5–8 thông báo mới nhất (RFQ mới, báo giá, xác nhận thỏa thuận, đơn hàng, duyệt xác minh, duyệt tin, yêu cầu mua B2C), bấm vào từng mục đánh dấu đã đọc và điều hướng đúng trang đích.
- **Trang `/thong-bao`:** Bọc trong layout phù hợp vai trò (hoặc container chung `76rem`), 1 thẻ `<h1>`: **Thông báo**, Tabs `Tất cả` / `Chưa đọc`, nút phụ **Đánh dấu tất cả đã đọc**, danh sách thông báo có phân trang và đủ 4 trạng thái UI.

### 4.3. Lát `S2-14` — Cổng Admin: Duyệt Xác minh & Kiểm duyệt Tin đăng

- **Trang Duyệt Xác minh (`/admin/xac-minh`):**
  - Tabs lọc `Chờ duyệt` (mặc định, sắp cũ nhất lên đầu theo `idx_verif_queue`), `Đã duyệt`, `Bị từ chối`.
  - Bấm vào 1 hồ sơ mở chi tiết (panel hoặc trang/modal rộng): Thông tin hộ nuôi, danh sách tài liệu kèm nút **Tải / Xem tài liệu** (tải qua `httpClient` dạng `Blob`, hiện nhắc nhỏ nền `mint-badge`: *Mọi lượt tải tài liệu xác minh được ghi nhận vào nhật ký kiểm toán hệ thống*).
  - Khi hồ sơ đang `pending`: 2 nút hành động rõ ràng: **Phê duyệt hộ nuôi** (`brand-coral` + `coral-label`, `review_note` tùy chọn) và **Từ chối** (viền `text-coral`, mở Modal **bắt buộc** nhập `review_note` `5–500` ký tự).
- **Trang Kiểm duyệt Tin đăng (`/admin/kiem-duyet-tin`):**
  - Tabs trạng thái (`Chờ duyệt` mặc định, `Đang mở`, `Tạm hết`, `Bị từ chối`, `Bị ẩn`, `Đã kết thúc`) + lọc khu vực/loại tôm.
  - Chi tiết tin hiển thị đầy đủ ảnh, mô tả, thông số, hộ nuôi, giá tham khảo và **Lịch sử kiểm duyệt (`listing_reviews`)**.
  - Hành động đúng máy trạng thái (`S2-10`): `pending_review` → **Duyệt tin** (`open`) / **Từ chối** (bắt buộc lý do 5–500 ký tự); `open`/`sold_out` → **Ẩn tin** (bắt buộc lý do); `hidden` → **Gỡ ẩn**.

### 4.4. Lát `S6-07` — Cổng Admin: Dashboard KPI, Người dùng, Danh mục & Giám sát Giao dịch

- **Dashboard (`/admin`):** 4 thẻ KPI số thật từ `S6-04` (`Tổng người dùng`, `Tin đăng đang mở / chờ duyệt`, `Yêu cầu báo giá (RFQ)`, `Đơn hàng`) + khối lối tắt xử lý nhanh tới `/admin/xac-minh` và `/admin/kiem-duyet-tin`.
- **Quản lý Người dùng (`/admin/nguoi-dung`):** Tìm theo tên/email/SĐT, lọc theo vai trò (`FARMER`, `TRADER`, `CUSTOMER`, `ADMIN`) và trạng thái (`active`, `pending`, `locked`). Nút **Khóa tài khoản** mở Modal bắt buộc nhập `locked_reason` kèm cảnh báo *Toàn bộ phiên đăng nhập của tài khoản này sẽ bị thu hồi ngay lập tức*; nút **Mở khóa** cho tài khoản `locked` (không cho Admin tự khóa chính mình).
- **Quản lý Danh mục (`/admin/danh-muc`):** 3 tab (`Khu vực Sông Cầu`, `Loại tôm hùm`, `Phân hạng kích cỡ`), hỗ trợ Thêm / Sửa (Modal validate đầy đủ, gồm kiểm tra `max_weight_g >= min_weight_g` ở hạng kích cỡ) và Bật / Tắt `is_active` có xác nhận.
- **Giám sát Giao dịch (`/admin/giao-dich` — Chỉ đọc):** 2 tab (`Yêu cầu báo giá (RFQ)` và `Đơn hàng`), lọc theo trạng thái, xem chi tiết chỉ đọc (hiển thị đủ 3 trạng thái độc lập của đơn hàng), **không có bất kỳ nút sửa/xóa nào**.

---

## 5. Kịch bản Kiểm thử TDD (Vitest + Testing Library — Viết trước & Xác nhận RED)

1. **`PurchaseRequests.test.jsx` (`S6-08`):** `CUSTOMER` gửi yêu cầu mua từ `/nguon-cung/:id`, theo dõi & hủy trên `/khach-hang/yeu-cau-mua`; `FARMER` nhận & phản hồi trên `/ho-nuoi/yeu-cau-mua`; xác nhận `CUSTOMER` không thấy nút RFQ B2B và bị chặn vào `/ho-nuoi/yeu-cau-mua`.
2. **`Notifications.test.jsx` (`S6-09`):** `NotificationBell` hiển thị đúng số chưa đọc, mở/đóng dropdown bằng bàn phím (`Escape`), bấm mục thông báo đánh dấu đã đọc và điều hướng; trang `/thong-bao` lọc `Chưa đọc` và bấm `Đánh dấu tất cả đã đọc`.
3. **`AdminModeration.test.jsx` (`S2-14`):** Admin duyệt/từ chối xác minh (chặn từ chối khi thiếu `review_note` < 5 ký tự, focus ô lỗi), tải tài liệu qua `httpClient` + Blob URL (`revokeObjectURL`, không lộ `storage_path`); Admin duyệt/từ chối/ẩn/gỡ ẩn tin đăng; non-Admin bị chặn sang `/khong-co-quyen`.
4. **`AdminPortal.test.jsx` (`S6-07`):** Dashboard hiển thị KPI thật từ `S6-04`; Quản lý người dùng khóa (bắt buộc lý do) & mở khóa (ẩn nút tự khóa chính mình); Quản lý danh mục thêm/sửa 3 tab và chặn `max_weight_g < min_weight_g`; Giám sát giao dịch chỉ đọc (không có nút sửa/xóa).

---

## 6. Cổng Kiểm định Tuyệt đối Impeccable & UI/UX Pro Max (Definition of Done)

Áp dụng cho từng lát (`S6-08`, `S6-09`, `S2-14`, `S6-07`) trước khi commit:

- [ ] **TDD & Hồi quy:** Test mới đã từng **ĐỎ** đúng lý do, sau khi code đạt **XANH** 100%; toàn bộ hồi quy frontend xanh 100%.
- [ ] **Lint & Build:** `npm run lint` 0 lỗi; `npm run build` sạch.
- [ ] **Chuẩn Impeccable:** `npx impeccable detect src/` đạt **0 cảnh báo, 0 advisory**; 100% token `src/index.css` (không chữ trắng trên `brand-coral`, không `#F07452` chữ thường, không `#7B8794`/`#FAF7F2`); `impeccable shot` ở `360px / 768px / 1280px` đạt 0 đè/0 cắt/0 tràn ngang (đặc biệt kiểm tra kỹ `SiteHeader` sau khi gắn `NotificationBell` ở `S6-09`).
- [ ] **Chuẩn UI/UX Pro Max:** 1 CTA chính duy nhất mỗi màn hình/modal; bảng Desktop → Card List Mobile; chạm `>= 44×44px`; focus ô lỗi đầu tiên; chống gửi đôi; đủ 4 trạng thái UI.
- [ ] **Bảo mật & Nghiệp vụ:** Tách luồng B2C khỏi RFQ, tải tài liệu Admin qua Blob URL (không lộ `storage_path`), Giám sát giao dịch chỉ đọc, không nút thanh toán online, mọi API qua `httpClient.js`, không `dangerouslySetInnerHTML`.
- [ ] **Tài liệu & Dừng:** Cập nhật `docs/PROGRESS.md` sau mỗi lát và dừng chờ chủ dự án xác nhận.
