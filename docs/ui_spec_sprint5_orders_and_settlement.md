# Đặc tả Thiết kế Giao diện & Triển khai — Sprint 5 (Đơn hàng, Cân thực tế, Thanh toán Ngoại tuyến & Đối soát)

**Dự án:** SC-Lobster — Marketplace Tôm hùm Sông Cầu (Hybrid B2B + B2C)  
**Mã lát cắt:** `S5-07` (Danh sách & chi tiết đơn hàng theo vai trò), `S5-08` (Nhập cân thực tế, đơn giá cuối & đối soát hai bên), `S5-09` (Khai báo/xác nhận thanh toán ngoại tuyến & dòng thời gian lịch sử)  
**Yêu cầu PRD v1.1:** `US19`, `US20`, `US21`, `US22`, `FR33`–`FR41`, `BR14`–`BR22`, `BR26`, `BR27`, `NFR07`, `NFR09`, `NFR12`, `NFR14`, `AC11`–`AC15`  
**Phụ thuộc:** API `S5-01`–`S5-06`, UI `S4-09` (liên kết từ thỏa thuận đã xác nhận), `FarmerWorkspaceLayout`, `TraderWorkspaceLayout`, `StatusBadge`  
**Tech Stack:** React + Vite, JavaScript/JSX thuần (`ADR-0001`), Tailwind CSS v4, `lucide-react`, Vitest + Testing Library  
**Chuẩn chất lượng bắt buộc tuyệt đối:** **Impeccable** (`DESIGN.md`, `PRODUCT.md`, `npx impeccable detect` 0 cảnh báo, `impeccable shot` 3 viewport) **+** **UI/UX Pro Max** (`.agents/skills/ui-ux-pro-max/`, WCAG 2.1 AA, responsive `360px/768px/1280px`)  
**Tài liệu đối chiếu bắt buộc trong repo:** `DESIGN.md`, `PRODUCT.md`, `frontend/src/index.css`, `.agents/skills/ui-ux-pro-max/`, `CONVENTIONS.md`, `AI_WORKFLOW.md`, `SKILL.md`, `docs/ROADMAP.md`, `docs/PRD_SC-Lobster_v1.1.docx`, `docs/SDPS_SC-Lobster_v1.1.docx` (Phụ lục B5, B6, B7)

---

## 1. Hướng dẫn bắt buộc dành cho AI thực thi (Làm tuần tự từng lát: `S5-07` → `S5-08` → `S5-09`)

AI đọc tệp này phải tuân thủ quy trình **1 lát cắt tại 1 thời điểm** theo `AI_WORKFLOW.md`, `SKILL.md`, **Impeccable** và **UI/UX Pro Max**:

1. **Không gộp 3 lát vào 1 PR:** Triển khai tuần tự `S5-07` → dừng duyệt → `S5-08` → dừng duyệt → `S5-09`. Chỉ bắt đầu từng lát khi API phụ thuộc (`S5-01..06`) đã ở trạng thái `Xong` trong `docs/PROGRESS.md`.
2. **Tách biệt tuyệt đối 3 nhóm trạng thái (`BR20`, `AC15`):**
   - **Trạng thái Đơn hàng** (`orders.status`), **Trạng thái Thanh toán ngoại tuyến** (`orders.payment_status`) và **Trạng thái Đối soát** (`orders.settlement_status`) phải luôn hiển thị tách biệt rõ nhãn — tuyệt đối không gộp thành một badge chung.
3. **Thanh toán ngoại tuyến 100% (`BR18`, `BR19`, `BR27`, `AC14`):**
   - Tuyệt đối **không** có cổng thanh toán trực tuyến, nút thanh toán ngân hàng, hay ô nhập số thẻ / CVV / tài khoản ngân hàng.
   - Luôn hiển thị rõ thông báo: hệ thống chỉ ghi nhận khai báo và xác nhận thanh toán thực hiện bên ngoài nền tảng.
4. **Công thức đối soát minh bạch & không sai số (`BR16`, `BR17`, `BR26`, `AC12`, `AC13`):**
   - Hiển thị rõ công thức `Giá trị cuối cùng = Khối lượng thực tế × Đơn giá cuối cùng`; nhấn mạnh giá trị chính thức do hệ thống (CSDL) tính và lưu; mọi chỉnh sửa đối soát sau khi hoàn tất (nếu được phép theo `Q14`) phải tạo phiên bản mới có lưu vết và yêu cầu hai bên xác nhận lại.
5. **TDD & Bảo mật:** Viết test Vitest trước (xác nhận ĐỎ), mọi gọi API qua `httpClient.js`, không đọc `localStorage` trực tiếp, cấm `dangerouslySetInnerHTML`, chặn truy cập chéo vai trò (`CUSTOMER` không vào đơn B2B) và xử lý lỗi `403`/`404`/`409` rõ ràng.

---

## 2. Quy chuẩn Tuyệt đối: Impeccable & UI/UX Pro Max

### 2.1. Quy chuẩn Impeccable (`DESIGN.md` & `src/index.css`)

- **Register:** `product register` — chỉ dùng **Be Vietnam Pro** (weights `400`, `600`, `700`) qua token `font-*`, `text-body` (`16px`), `text-small` (`14px`), `text-eyebrow` (`12px`), `text-card-heading`. Không dùng serif biểu cảm.
- **Màu sắc & Tương phản WCAG AA (100% token `src/index.css`, cấm hardcode):**
  - Bề mặt: `white` (`#FFFFFF`) cho nền trang, thẻ, bảng, modal; `mint` (`#EFF6F6`) cho thanh lọc, thẻ tổng hợp công thức đối soát, đầu bảng; `mint-badge` (`#E2F1EF`) cho hộp lưu ý thanh toán ngoại tuyến & thông tin thỏa thuận gốc. **Không dùng `#FAF7F2`.**
  - Nút CTA chính: nền `brand-coral` (`#F07452`) + chữ **`coral-label` (`#0E3247`)** — **cấm chữ trắng trên nền `#F07452`**.
  - Giá trị tiền nổi bật & lỗi validation: dùng **`text-coral` (`#B0543A`)** đạt AA.
  - Chữ chính `brand-navy` (`#0E3247`), nội dung `body` (`#52606D`), chữ phụ `muted` (`#666F7B`, cấm `#7B8794`).
- **Hình khối & Chuyển động:** Nút `rounded-lg` (`min-h-[44px]`), thẻ/modal `rounded-2xl` + bóng `card` (modal dùng `raised`), badge `rounded-full`, `opacity-disabled`, `duration-fast`, `ease-standard`, tôn trọng `prefers-reduced-motion`.

### 2.2. Bảng 3 Nhóm Trạng thái Độc lập (Phụ lục B5–B7 `SDPS`) — Bắt buộc Chữ + Icon

| Nhóm | Giá trị API | Nhãn hiển thị | Icon (`lucide-react`) | Cặp token trạng thái (AA `>= 4.5:1`) |
| :--- | :--- | :--- | :--- | :--- |
| **Đơn hàng** | `pending_confirmation` | Chờ xác nhận | `Clock` | `status-warning-bg` / `status-warning-text` |
| **Đơn hàng** | `confirmed` | Đã xác nhận | `CheckCircle2` | `status-success-bg` / `status-success-text` |
| **Đơn hàng** | `in_progress` | Đang thực hiện | `Truck` | `status-warning-bg` / `status-warning-text` |
| **Đơn hàng** | `delivered` | Đã giao nhận | `PackageCheck` | `status-success-bg` / `status-success-text` |
| **Đơn hàng** | `completed` | Hoàn tất | `BadgeCheck` | `status-success-bg` / `status-success-text` |
| **Đơn hàng** | `cancelled` | Đã hủy | `Ban` | `status-neutral-bg` / `status-neutral-text` |
| **Thanh toán** | `unpaid` | Chưa thanh toán | `CircleDashed` | `status-neutral-bg` / `status-neutral-text` |
| **Thanh toán** | `partial` | Thanh toán một phần | `CircleDot` | `status-warning-bg` / `status-warning-text` |
| **Thanh toán** | `paid` | Đã thanh toán | `CheckCircle2` | `status-success-bg` / `status-success-text` |
| **Thanh toán** | `disputed` | Có tranh chấp | `AlertTriangle` | `status-danger-bg` / `status-danger-text` |
| **Đối soát** | `not_started` | Chưa bắt đầu | `MinusCircle` | `status-neutral-bg` / `status-neutral-text` |
| **Đối soát** | `pending_confirmation` | Chờ xác nhận | `Clock` | `status-warning-bg` / `status-warning-text` |
| **Đối soát** | `confirmed` | Đã xác nhận | `ShieldCheck` | `status-success-bg` / `status-success-text` |
| **Đối soát** | `disputed` | Đang có bất đồng | `AlertCircle` | `status-danger-bg` / `status-danger-text` |

### 2.3. Quy chuẩn UI/UX Pro Max (Đơn hàng, Đối soát & Thanh toán Không Rối)

- **Thanh 3 Trạng thái Độc lập ở đầu trang chi tiết:** 3 ô gọn chia đều (`grid-cols-1 sm:grid-cols-3 gap-3`), mỗi ô ghi rõ nhãn `Đơn hàng` / `Thanh toán ngoại tuyến` / `Đối soát` phía trên `StatusBadge` Chữ + Icon.
- **Phân tách không gian bằng Tabs nội bộ trên trang chi tiết (`role="tablist"`):** 4 tab mạch lạc (`Tổng quan & Tiến trình` | `Cân thực tế & Đối soát` | `Thanh toán ngoại tuyến` | `Lịch sử giao dịch`) để mỗi màn hình tập trung vào đúng 1 tác vụ và duy nhất **1 CTA chính `brand-coral` + `coral-label`**, không nhồi nhét toàn bộ form lên cùng một màn hình dài.
- **Bảng đối chiếu Dự kiến vs Thực tế:** Căn phải toàn bộ cột số (`tabular-nums`), hiển thị rõ chênh lệch khối lượng (kg) và tổng giá trị cuối cùng theo công thức chuẩn.
- **Xác nhận thao tác quan trọng:** Chuyển trạng thái đơn, xác nhận đối soát, xác nhận/báo tranh chấp thanh toán và hủy đơn đều đi qua Modal xác nhận rõ tác động.
- **Responsive `360px / 768px / 1280px`:** Stepper ngang trên Desktop tự chuyển sang danh sách dọc gọn trên Mobile; bảng danh sách đơn chuyển Card List ở `< 768px`; vùng chạm `>= 44×44px`; 0 tràn ngang.

---

## 3. Kiến trúc Route & Bản đồ File

### 3.1. Route bảo vệ theo vai trò

| Đường dẫn | Trang | Quyền | Lát cắt |
| :--- | :--- | :--- | :--- |
| `/ho-nuoi/don-hang` | `OrderListPage` (ngữ cảnh `FARMER`) | `FARMER` | `S5-07` |
| `/thuong-lai/don-hang` | `OrderListPage` (ngữ cảnh `TRADER`) | `TRADER` | `S5-07` |
| `/ho-nuoi/don-hang/:id` | `OrderDetailPage` (ngữ cảnh `FARMER`) | `FARMER` | `S5-07`, `S5-08`, `S5-09` |
| `/thuong-lai/don-hang/:id` | `OrderDetailPage` (ngữ cảnh `TRADER`) | `TRADER` | `S5-07`, `S5-08`, `S5-09` |

### 3.2. Danh sách file dự kiến (`frontend/src/features/order/`)

| Lát | Hành động | Đường dẫn file | Trách nhiệm chính |
| :--- | :--- | :--- | :--- |
| `S5-07` | Tạo mới | `frontend/src/features/order/api/orderApi.js` | Gọi `POST /orders`, `GET /orders`, `GET /orders/{id}`, `POST /orders/{id}/{confirm\|start\|deliver\|complete\|cancel}`, `GET/PUT /orders/{id}/settlement`, `POST /orders/{id}/settlement/{confirm\|dispute}`, `GET /orders/{id}/settlement/revisions`, `GET/POST /orders/{id}/payments`, `POST /orders/{id}/payments/{payment}/{confirm\|dispute}`, `GET /orders/{id}/events` qua `httpClient.js` |
| `S5-07` | Tạo mới | `frontend/src/features/order/constants/orderConstants.js` | Bản đồ 3 nhóm trạng thái, bước stepper, phương thức thanh toán ngoại tuyến khớp CHECK DB (`cash`, `bank_transfer`, `other`), hàm định dạng VNĐ & kg |
| `S5-07` | Tạo mới | `frontend/src/features/order/components/OrderThreeStatusBar.jsx` | Khối 3 badge trạng thái độc lập (Đơn hàng / Thanh toán / Đối soát) |
| `S5-07` | Tạo mới | `frontend/src/features/order/components/OrderStepper.jsx` | Thanh tiến trình đơn hàng (ngang Desktop / dọc Mobile, `aria-current="step"`) |
| `S5-07` | Tạo mới | `frontend/src/features/order/pages/OrderListPage.jsx` | Trang danh sách đơn hàng dùng chung cho `FARMER` & `TRADER` |
| `S5-07` | Tạo mới | `frontend/src/features/order/pages/OrderDetailPage.jsx` | Trang chi tiết đơn hàng với 4 tab nội bộ & thao tác chuyển trạng thái đơn |
| `S5-07` | Cập nhật | `FarmerWorkspaceLayout.jsx`, `TraderWorkspaceLayout.jsx`, `RoleDashboardPage.jsx`, `RfqDetailPage.jsx`, `App.jsx` | Nối menu `Đơn hàng`, liên kết từ thỏa thuận RFQ đã chốt & khai báo 4 route |
| `S5-08` | Tạo mới | `frontend/src/features/order/components/OrderSettlementTab.jsx` | Form nhập cân thực tế & đơn giá cuối, bảng đối chiếu Dự kiến vs Thực tế, công thức tổng giá trị, xác nhận đối soát 2 bên & lịch sử phiên bản đối soát |
| `S5-09` | Tạo mới | `frontend/src/features/order/components/OrderPaymentTab.jsx` | Danh sách khai báo thanh toán ngoại tuyến, form khai báo thanh toán (không số thẻ/tài khoản), nút xác nhận/báo tranh chấp của đối tác |
| `S5-09` | Tạo mới | `frontend/src/features/order/components/OrderEventTimelineTab.jsx` | Dòng thời gian lịch sử giao dịch hợp nhất (`order_events`, thanh toán, đối soát) |
| Tests | Tạo mới | `frontend/src/features/order/pages/__tests__/*.test.jsx` | 3 bộ test Vitest tương ứng cho `S5-07`, `S5-08`, `S5-09` |

---

## 4. Đặc tả Thiết kế Chi tiết từng Lát

### 4.1. Lát `S5-07` — Danh sách & Chi tiết Đơn hàng theo Vai trò

- **Trang Danh sách (`OrderListPage`):**
  - Bọc trong `FarmerWorkspaceLayout` hoặc `TraderWorkspaceLayout` tương ứng, 1 thẻ `<h1>`: **Quản lý đơn hàng**.
  - Thanh lọc nền `mint` (`rounded-2xl p-4`): lọc độc lập theo **Trạng thái đơn**, **Trạng thái thanh toán**, **Trạng thái đối soát** + nút `Xóa bộ lọc`.
  - Bảng Desktop (`>= 768px`) → Card List Mobile (`360px`): Mã đơn, Đối tác (Hộ nuôi / Thương lái), Sản phẩm (loại tôm, kích cỡ), Khối lượng (dự kiến / thực tế nếu đã cân), Giá trị (tạm tính / cuối cùng), **3 Badge trạng thái độc lập**, nút **Xem chi tiết**.
  - Đủ 4 trạng thái UI (Loading skeleton, Empty state, Error + Thử lại, Data + phân trang).
- **Trang Chi tiết (`OrderDetailPage`) — Tab 1: Tổng quan & Tiến trình:**
  - Đầu trang: Mã đơn, `OrderThreeStatusBar` (3 badge độc lập), nút chuyển trạng thái đơn hợp lệ theo vai trò & máy trạng thái API (`S5-02`, luôn có Modal xác nhận; chỉ hiện bước tiếp theo hợp lệ, không cho nhảy cóc).
  - `OrderStepper`: hiển thị rõ lộ trình đơn hàng (khớp danh sách trạng thái chốt theo `Q3`).
  - Thẻ **Điều kiện đã thỏa thuận (bản sao cố định khi tạo đơn, `BR15`):** Loại tôm, kích cỡ, khu vực, số lượng dự kiến (kg), đơn giá thỏa thuận (VNĐ/kg), thời gian/địa điểm giao nhận, ghi chú.

### 4.2. Lát `S5-08` — Nhập Cân thực tế, Đơn giá cuối & Đối soát Hai bên (`OrderSettlementTab`)

- **Bảng đối chiếu Dự kiến vs Thực tế (`bg-mint rounded-2xl p-4`, số căn phải `tabular-nums`):**
  - Dòng 1: `Khối lượng (kg)` — Dự kiến | Thực tế sau cân | Chênh lệch (`+ / - kg`).
  - Dòng 2: `Đơn giá (VNĐ/kg)` — Thỏa thuận | Đơn giá cuối cùng.
  - Dòng 3 (nổi bật `brand-navy` / `text-coral`): **`Giá trị cuối cùng`** = `ROUND(Khối lượng thực tế × Đơn giá cuối cùng, 0) + Điều chỉnh (adjustment_amount)` (kèm dòng công thức tường minh và chú thích *Giá trị chính thức do hệ thống CSDL tính và lưu*).
- **Biểu mẫu ghi nhận số liệu thực tế (`BR16`, `BR17`, `Q14`):**
  - 3 trường số liệu: **Khối lượng cân thực tế (kg)** (`actual_weight_kg`, bắt buộc `*`, `> 0`, tối đa 3 chữ số thập phân), **Đơn giá cuối cùng (VNĐ/kg)** (`final_unit_price`, bắt buộc `*`, số nguyên `> 0`, mặc định gợi ý đơn giá thỏa thuận), **Điều chỉnh (VNĐ, tùy chọn — có thể âm)** (`adjustment_amount`, mặc định `0`) + **Ghi chú điều chỉnh** (`adjustment_note`, tùy chọn; bắt buộc 5–500 ký tự nếu sửa lại sau khi đã có xác nhận/bất đồng theo `BR26`).
  - Nút CTA chính (`brand-coral` + `coral-label`, `rounded-lg`, `min-h-[44px]`): **Lưu số liệu đối soát**.
- **Khối Xác nhận Đối soát Hai bên (`settlement_confirmations`, `BR22`, `Q14`):**
  - Hiển thị 2 thẻ nhỏ cạnh nhau: **Xác nhận của Hộ nuôi** & **Xác nhận của Thương lái** (mỗi thẻ ghi rõ `Đã xác nhận lúc dd/mm/yyyy HH:mm` hoặc `Chờ xác nhận`).
  - Nút hành động cho bên chưa xác nhận phiên bản đối soát hiện tại: **Xác nhận số liệu đối soát** (`brand-coral` + `coral-label`, mở Modal xác nhận) và nút phụ **Báo bất đồng** (nhập lý do).
  - Nếu có lịch sử chỉnh sửa đối soát (`version > 1`), hiển thị gọn danh sách các phiên bản đối soát trước (bất biến, lưu vết theo `BR26`).

### 4.3. Lát `S5-09` — Thanh toán Ngoại tuyến (`OrderPaymentTab`) & Lịch sử Giao dịch (`OrderEventTimelineTab`)

- **Tab Thanh toán ngoại tuyến (`OrderPaymentTab`):**
  - Hộp lưu ý bắt buộc đầu tab (`bg-mint-badge rounded-2xl p-4`, icon `Info`, chữ `brand-navy`): *Thanh toán được thực hiện trực tiếp bên ngoài hệ thống (tiền mặt hoặc chuyển khoản trực tiếp). SC-Lobster chỉ ghi nhận thông tin do hai bên khai báo/xác nhận, không xử lý giao dịch tiền và không lưu số thẻ hay tài khoản ngân hàng.*
  - Thanh tóm tắt đối chiếu thanh toán (`bg-mint rounded-2xl p-4`): `Tổng giá trị đơn` | `Đã xác nhận thanh toán` | `Còn lại` + `StatusBadge` thanh toán (`unpaid` / `partial` / `paid` / `disputed`).
  - **Form Khai báo thanh toán ngoại tuyến (`BR19`, `BR27`):**
    1. **Phương thức thanh toán** (`method`, bắt buộc `*`): `Tiền mặt`, `Chuyển khoản ngân hàng (ngoài hệ thống)`, `Khác`.
    2. **Số tiền (VNĐ)** (`amount`, bắt buộc `*`, số nguyên `> 0`).
    3. **Thời điểm thanh toán** (`paid_at`, tùy chọn/mặc định hiện tại).
    4. **Ghi chú đối chiếu** (`note`, tùy chọn — nhắc rõ *Không nhập số thẻ ngân hàng hoặc mật khẩu*).
    - Nút CTA chính (`brand-coral` + `coral-label`): **Khai báo thanh toán**.
  - **Danh sách các lần khai báo thanh toán:** Mỗi dòng hiển thị người khai báo, phương thức, số tiền (`tabular-nums`), thời điểm, `StatusBadge` (`declared` / `confirmed` / `disputed`) và nút **Xác nhận đã nhận** / **Báo tranh chấp** dành riêng cho đối tác (không cho tự xác nhận khai báo của chính mình).
- **Tab Lịch sử giao dịch (`OrderEventTimelineTab`, `FR41`, `NFR14`):**
  - Dòng thời gian theo thứ tự mới nhất hoặc trình tự thời gian rõ ràng, hợp nhất các mốc: tạo đơn, chuyển trạng thái đơn, cập nhật cân/đối soát, xác nhận đối soát, khai báo/xác nhận thanh toán — mỗi mục gồm icon theo loại sự kiện, mô tả tiếng Việt, người thực hiện và mốc thời gian `dd/mm/yyyy HH:mm`.

---

## 5. Kịch bản Kiểm thử TDD (Vitest + Testing Library — Viết trước & Xác nhận RED)

1. **`OrderListPage.test.jsx` (`S5-07`):**
   - Render danh sách đơn với đủ **3 badge trạng thái độc lập** (Đơn hàng, Thanh toán, Đối soát), lọc độc lập theo từng nhóm trạng thái, đủ 4 trạng thái UI; `CUSTOMER` vào `/ho-nuoi/don-hang` hoặc `/thuong-lai/don-hang` bị chặn sang `/khong-co-quyen`.
   - Trang chi tiết hiển thị `OrderStepper`, bản sao điều kiện thỏa thuận và cho phép chuyển trạng thái đơn hợp lệ qua Modal xác nhận.
2. **`OrderSettlementTab.test.jsx` (`S5-08`):**
   - Nhập `actual_weight_kg = 25` và `final_unit_price = 850000` → hiển thị công thức và tổng `21.250.000 VNĐ`; validate chặn số `<= 0` và focus ô lỗi đầu tiên.
   - Hiển thị trạng thái xác nhận độc lập của Hộ nuôi và Thương lái; bấm `Xác nhận số liệu đối soát` qua Modal gọi đúng API; hiển thị phiên bản đối soát khi có chỉnh sửa lưu vết.
3. **`OrderPaymentTab.test.jsx` (`S5-09`):**
   - Hiển thị rõ hộp lưu ý thanh toán ngoại tuyến; xác nhận **không tồn tại** ô nhập số thẻ/CVV hay nút thanh toán online.
   - Khai báo thanh toán ngoại tuyến hợp lệ (`method`, `amount > 0`) gửi API thành công; đối tác bấm `Xác nhận đã nhận` hoặc `Báo tranh chấp` (người khai báo không tự xác nhận).
   - Tab `OrderEventTimelineTab` hiển thị đầy đủ mốc lịch sử đơn, đối soát và thanh toán.

---

## 6. Cổng Kiểm định Tuyệt đối Impeccable & UI/UX Pro Max (Definition of Done)

Áp dụng cho từng lát (`S5-07`, `S5-08`, `S5-09`) trước khi commit:

- [ ] **TDD & Hồi quy:** Test mới đã từng **ĐỎ** đúng lý do, sau khi code đạt **XANH** 100%; toàn bộ hồi quy frontend xanh 100%.
- [ ] **Lint & Build:** `npm run lint` 0 lỗi; `npm run build` sạch.
- [ ] **Chuẩn Impeccable:** `npx impeccable detect src/` đạt **0 cảnh báo, 0 advisory**; 100% token `src/index.css` (không chữ trắng trên `brand-coral`, không `#F07452` chữ thường, không `#7B8794`/`#FAF7F2`); `impeccable shot` ở `360px / 768px / 1280px` đạt 0 đè/0 cắt/0 tràn ngang.
- [ ] **Chuẩn UI/UX Pro Max:** 3 nhóm trạng thái độc lập luôn tách rõ bằng Chữ + Icon; 4 tab nội bộ sạch sẽ với 1 CTA chính mỗi tab; cột số dùng `tabular-nums` căn phải; bảng Desktop → Card List Mobile; chạm `>= 44×44px`; focus ô lỗi đầu tiên; chống gửi đôi.
- [ ] **Bảo mật & Nghiệp vụ:** Không cổng thanh toán online, không lưu số thẻ/tài khoản, công thức đối soát minh bạch, chống IDOR (`403`/`404`), mọi API qua `httpClient.js`, không `dangerouslySetInnerHTML`.
- [ ] **Tài liệu & Dừng:** Cập nhật `docs/PROGRESS.md` sau mỗi lát và dừng chờ chủ dự án xác nhận.
