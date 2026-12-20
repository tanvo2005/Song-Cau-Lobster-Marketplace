# Đặc tả Thiết kế Giao diện & Triển khai — Sprint 4 (Trung tâm RFQ, Báo giá & Thương lượng B2B)

**Dự án:** SC-Lobster — Marketplace Tôm hùm Sông Cầu (Hybrid B2B + B2C)  
**Mã lát cắt:** `S4-07` (Thương lái tạo RFQ & danh sách RFQ của tôi), `S4-08` (Hộ nuôi hộp RFQ & gửi báo giá), `S4-09` (Luồng thương lượng nhiều vòng, phản hồi, từ chối & xác nhận thỏa thuận)  
**Yêu cầu PRD v1.1:** `US13`, `US14`, `US15`, `US16`, `US17`, `US18`, `FR26`–`FR32`, `BR08`–`BR13`, `BR25`, `NFR07`, `NFR09`, `AC09`, `AC10`  
**Phụ thuộc:** API `S4-01`–`S4-06`, UI `S3-05` (trang chi tiết nguồn cung), Lát `2.10` (`FarmerWorkspaceLayout`, `StatusBadge`)  
**Tech Stack:** React + Vite, JavaScript/JSX thuần (`ADR-0001`), Tailwind CSS v4, `lucide-react`, Vitest + Testing Library  
**Chuẩn chất lượng bắt buộc tuyệt đối:** **Impeccable** (`DESIGN.md`, `PRODUCT.md`, `npx impeccable detect` 0 cảnh báo, `impeccable shot` 3 viewport) **+** **UI/UX Pro Max** (`.agents/skills/ui-ux-pro-max/`, WCAG 2.1 AA, responsive `360px/768px/1280px`)  
**Tài liệu đối chiếu bắt buộc trong repo:** `DESIGN.md`, `PRODUCT.md`, `frontend/src/index.css`, `.agents/skills/ui-ux-pro-max/`, `CONVENTIONS.md`, `AI_WORKFLOW.md`, `SKILL.md`, `docs/ROADMAP.md`, `docs/PRD_SC-Lobster_v1.1.docx`, `docs/SDPS_SC-Lobster_v1.1.docx` (Phụ lục B4)

---

## 1. Hướng dẫn bắt buộc dành cho AI thực thi (Làm tuần tự từng lát: `S4-07` → `S4-08` → `S4-09`)

AI đọc tệp này phải tuân thủ quy trình **1 lát cắt tại 1 thời điểm** theo `AI_WORKFLOW.md`, `SKILL.md`, **Impeccable** và **UI/UX Pro Max**:

1. **Không gộp 3 lát vào 1 PR:** Triển khai lần lượt `S4-07` → dừng duyệt → `S4-08` → dừng duyệt → `S4-09`. Chỉ bắt đầu từng lát khi API phụ thuộc (`S4-01..06`) đã ở trạng thái `Xong` trong `docs/PROGRESS.md`.
2. **Tách biệt hoàn toàn luồng B2B (`BR10`, `BR25`):**
   - Chỉ `TRADER` được tạo RFQ (chỉ trên tin đăng ở trạng thái `open`).
   - `CUSTOMER` (khách cá nhân) **không** truy cập được màn hình RFQ; nếu vào URL `/thuong-lai/rfq*` hoặc `/ho-nuoi/rfq*` phải bị `ProtectedRoute` chặn sang `/khong-co-quyen`.
3. **Bất biến phiên bản thương lượng & Xác nhận hai chiều (`BR09`, `BR12`, `BR13`, `Q2`):**
   - Mỗi báo giá và đề xuất điều chỉnh là một phiên bản bất biến (`V1`, `V2`…); tuyệt đối không có nút sửa/xóa phiên bản đã gửi.
   - **Bên gửi đề xuất mới nhất KHÔNG được tự chấp nhận đề xuất của chính mình** — nút `Chấp nhận thỏa thuận` chỉ hiển thị cho bên **nhận** đề xuất mới nhất đang còn hiệu lực.
4. **Minh bạch giá & thanh toán ngoại tuyến (`BR08`, `BR18`):** Phân biệt rõ *Giá tham khảo trên tin đăng* với *Đơn giá đề xuất/thỏa thuận* trong thương lượng; không có nút thanh toán online.
5. **TDD & Bảo mật:** Viết test Vitest trước (xác nhận ĐỎ), mọi gọi API qua `httpClient.js`, không đọc `localStorage` trực tiếp, cấm `dangerouslySetInnerHTML`, xử lý lỗi `409` đồng thời (khi 2 bên thao tác cùng lúc) bằng thông báo rõ ràng + tải lại trạng thái mới nhất.

---

## 2. Quy chuẩn Tuyệt đối: Impeccable & UI/UX Pro Max

### 2.1. Quy chuẩn Impeccable (`DESIGN.md` & `src/index.css`)

- **Register:** `product register` — chỉ dùng **Be Vietnam Pro** (weights `400`, `600`, `700`) qua token `font-*`, `text-body` (`16px`), `text-small` (`14px`), `text-eyebrow` (`12px`), `text-card-heading`. Không dùng serif biểu cảm.
- **Màu sắc & Tương phản WCAG AA (100% token `src/index.css`, cấm hardcode):**
  - Bề mặt: `white` (`#FFFFFF`) cho nền trang, thẻ, bảng, modal; `mint` (`#EFF6F6`) cho thanh lọc/tabs, thẻ phiên bản mới nhất cần đối chiếu; `mint-badge` (`#E2F1EF`) cho thông tin tóm tắt nguồn cung & nhãn vai trò gửi. **Không dùng `#FAF7F2`.**
  - Nút CTA chính: nền `brand-coral` (`#F07452`) + chữ **`coral-label` (`#0E3247`)** — **cấm chữ trắng trên nền `#F07452`**.
  - Đơn giá nổi bật & lỗi validation: dùng **`text-coral` (`#B0543A`)** đạt AA.
  - Chữ chính `brand-navy` (`#0E3247`), nội dung `body` (`#52606D`), chữ phụ `muted` (`#666F7B`, cấm `#7B8794`).
- **Hình khối & Chuyển động:** Nút `rounded-lg` (`min-h-[44px]`), thẻ/modal `rounded-2xl` + bóng `card` (modal/drawer dùng `raised`), badge `rounded-full`, `opacity-disabled`, `duration-fast`, `ease-standard`, tôn trọng `prefers-reduced-motion`.

### 2.2. Bảng 8 Trạng thái RFQ (Phụ lục B4 `SDPS`) — Bắt buộc Chữ + Icon

| Giá trị API | Nhãn hiển thị | Icon (`lucide-react`) | Cặp token trạng thái (AA `>= 4.5:1`) |
| :--- | :--- | :--- | :--- |
| `new` | Mới tạo | `FilePlus2` | `status-neutral-bg` / `status-neutral-text` |
| `sent` | Đã gửi | `Send` | `status-warning-bg` / `status-warning-text` |
| `responding` | Đang phản hồi | `MessageSquare` | `status-warning-bg` / `status-warning-text` |
| `quoted` | Đã có báo giá | `FileSpreadsheet` | `status-warning-bg` / `status-warning-text` |
| `accepted` | Đã chấp nhận | `CheckCircle2` | `status-success-bg` / `status-success-text` |
| `rejected` | Bị từ chối | `XCircle` | `status-danger-bg` / `status-danger-text` |
| `expired` | Hết hạn | `TimerOff` | `status-neutral-bg` / `status-neutral-text` |
| `cancelled` | Đã hủy | `Ban` | `status-neutral-bg` / `status-neutral-text` |

**Trạng thái từng phiên bản báo giá (`quotations.status`):** `sent` (Đã gửi), `countered` (Đã đề xuất lại), `accepted` (Đã chấp nhận), `rejected` (Bị từ chối), `expired` (Hết hạn), `withdrawn` (Đã rút) — luôn hiển thị bằng `StatusBadge` Chữ + Icon.

### 2.3. Quy chuẩn UI/UX Pro Max (Thương lượng B2B Rõ ràng, Không nhầm lẫn)

- **1 CTA chính duy nhất theo lượt phản hồi:** Trên màn hình chi tiết RFQ, chỉ hành động ưu tiên nhất của người đang tới lượt (ví dụ: `Gửi báo giá` cho Hộ nuôi khi mới nhận RFQ, hoặc `Chấp nhận thỏa thuận` cho bên nhận đề xuất mới nhất) dùng `brand-coral` + `coral-label`; các thao tác phụ (`Đề xuất điều chỉnh`, `Từ chối`, `Hủy RFQ`) dùng nút viền trung tính.
- **Tách biệt rõ "Đề xuất mới nhất" vs "Lịch sử phiên bản":** Dòng thời gian thương lượng gắn nhãn nổi bật `Phiên bản mới nhất · Chờ phản hồi` cho đề xuất hiện hành, hiển thị rõ chênh lệch so với phiên bản ngay trước (VD: đơn giá và số lượng) để hai bên quyết định nhanh mà không phải dò lại từng dòng.
- **Hiển thị rõ hạn hiệu lực (`Q9`):** Mốc hết hạn RFQ / báo giá hiển thị rõ bằng chữ (`Hết hạn: dd/mm/yyyy HH:mm`), không chỉ bằng màu sắc.
- **Ước tính tạm tính minh bạch:** Khi nhập đơn giá đề xuất (VNĐ/kg) và số lượng (kg), hiển thị ngay dòng *Giá trị tạm tính = Số lượng × Đơn giá đề xuất* kèm ghi chú *Giá trị cuối cùng sẽ tính theo khối lượng cân thực tế khi giao nhận*.
- **Responsive `360px / 768px / 1280px`:** Tabs 8 trạng thái cuộn ngang mượt; danh sách bảng Desktop chuyển Card List ở `< 768px`; chi tiết RFQ dùng bố cục 2 cột Desktop (`lg:grid-cols-12`) và 1 cột trên Mobile.

---

## 3. Kiến trúc Route & Bản đồ File

### 3.1. Route bảo vệ theo vai trò

| Đường dẫn | Trang | Quyền | Lát cắt |
| :--- | :--- | :--- | :--- |
| `/thuong-lai/rfq` | `TraderRfqListPage` (kèm `TraderWorkspaceLayout`) | `TRADER` | `S4-07` |
| `/nguon-cung/:id` | Nối nút CTA `Gửi yêu cầu báo giá (RFQ)` mở `CreateRfqModal` | `TRADER` | `S4-07` |
| `/ho-nuoi/rfq` | `FarmerRfqListPage` (dùng `FarmerWorkspaceLayout`) | `FARMER` | `S4-08` |
| `/thuong-lai/rfq/:id` | `RfqDetailPage` (ngữ cảnh `TRADER`) | `TRADER` | `S4-09` |
| `/ho-nuoi/rfq/:id` | `RfqDetailPage` (ngữ cảnh `FARMER`) | `FARMER` | `S4-09` |

### 3.2. Danh sách file dự kiến (`frontend/src/features/rfq/`)

| Lát | Hành động | Đường dẫn file | Trách nhiệm chính |
| :--- | :--- | :--- | :--- |
| `S4-07` | Tạo mới | `frontend/src/features/trader/components/TraderWorkspaceLayout.jsx` | Khung Workspace Thương lái (Sidebar Desktop `240px` + Drawer Mobile bàn phím, đồng bộ `FarmerWorkspaceLayout`) |
| `S4-07` | Tạo mới | `frontend/src/features/rfq/api/rfqApi.js` | Gọi `POST /rfqs`, `GET /rfqs`, `GET /rfqs/{id}`, `GET /rfqs/{id}/contact`, `POST /rfqs/{id}/quotations`, `POST /quotations/{id}/counter`, `POST /quotations/{id}/reject`, `POST /quotations/{id}/confirm`, `POST /rfqs/{id}/reject`, `POST /rfqs/{id}/cancel` theo đúng hợp đồng API `S4-01..S4-06b` (không dùng `/responses`) |
| `S4-07` | Tạo mới | `frontend/src/features/rfq/constants/rfqConstants.js` | Bản đồ 8 trạng thái RFQ, 6 trạng thái báo giá, quy tắc validate client |
| `S4-07` | Tạo mới | `frontend/src/features/rfq/components/CreateRfqModal.jsx` | Modal tạo RFQ ngay từ `/nguon-cung/:id` (hiển thị tóm tắt tin nguồn cung + form yêu cầu) |
| `S4-07` | Tạo mới | `frontend/src/features/rfq/pages/TraderRfqListPage.jsx` | Trang "RFQ của tôi" (`/thuong-lai/rfq`) |
| `S4-07` | Cập nhật | `SupplyRoleActionBox.jsx`, `RoleDashboardPage.jsx`, `App.jsx` | Nối nút gửi RFQ trên chi tiết tin, liên kết từ `/thuong-lai` và khai báo route |
| `S4-08` | Tạo mới | `frontend/src/features/rfq/components/QuotationFormModal.jsx` | Modal/Form hộ nuôi gửi báo giá đầu tiên (đơn giá, số lượng, điều kiện giao nhận, thời hạn hiệu lực) |
| `S4-08` | Tạo mới | `frontend/src/features/rfq/pages/FarmerRfqListPage.jsx` | Hộp RFQ đến của Hộ nuôi (`/ho-nuoi/rfq`) |
| `S4-08` | Cập nhật | `FarmerWorkspaceLayout.jsx`, `RoleDashboardPage.jsx`, `App.jsx` | Thêm mục `Yêu cầu báo giá (RFQ)` vào Sidebar Hộ nuôi & khai báo route |
| `S4-09` | Tạo mới | `frontend/src/features/rfq/components/QuotationTimeline.jsx` | Dòng thời gian bất biến các phiên bản báo giá & đề xuất điều chỉnh |
| `S4-09` | Tạo mới | `frontend/src/features/rfq/components/RfqActionPanel.jsx` | Khối hành động theo lượt (Đề xuất điều chỉnh, Chấp nhận thỏa thuận, Từ chối, Hủy RFQ) kèm Modal xác nhận |
| `S4-09` | Tạo mới | `frontend/src/features/rfq/pages/RfqDetailPage.jsx` | Trang chi tiết & thương lượng dùng chung cho `/thuong-lai/rfq/:id` và `/ho-nuoi/rfq/:id` |
| Tests | Tạo mới | `frontend/src/features/rfq/pages/__tests__/*.test.jsx` | 3 bộ test Vitest tương ứng cho `S4-07`, `S4-08`, `S4-09` |

---

## 4. Đặc tả Thiết kế Chi tiết từng Lát

### 4.1. Lát `S4-07` — Thương lái Tạo RFQ & Danh sách "RFQ của tôi" *(đã đồng bộ với API thực tế `S4-01..S4-06b` & `ADR-0006`)*

- **Modal Tạo RFQ (`CreateRfqModal` từ `/nguon-cung/:id`):**
  - Khối tóm tắt nguồn cung đầu modal (`bg-mint rounded-2xl p-4`): Tên tin, loại tôm, kích cỡ (chỉ-đọc kế thừa từ tin đăng), khu vực, tồn kho hiện có, giá tham khảo (`text-coral`).
  - Các trường nhập (`BR11`, `FR27`, khớp schema `rfqs` & `S4-01`):
    1. **Số lượng cần mua (kg)** (`requested_quantity_kg`, bắt buộc `*`, chuỗi thập phân `> 0`, hiển thị cảnh báo mềm nếu vượt `available_quantity_kg`).
    2. **Đơn giá mong muốn (VNĐ/kg)** (`target_unit_price`, tùy chọn, số nguyên `> 0`).
    3. **Ngày dự kiến cần hàng** (`needed_by_date`, tùy chọn, `Y-m-d`, `>= hôm nay`). *(Không có cột `delivery_location` trong schema; thương lái ghi vào `note` nếu cần.)*
    4. **Yêu cầu / Ghi chú thêm** (`note`, tùy chọn, tối đa **1000** ký tự) — bắt buộc hiển thị dòng nhắc minh bạch (`ADR-0006` §19.5, chuỗi tập trung trong file nội dung): *"Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại."*
  - Nút chính (`brand-coral` + `coral-label`, `rounded-lg`, `min-h-[44px]`): **Gửi yêu cầu báo giá** (khóa khi pending; sau khi `201`, hiện thông báo thành công kèm nút chuyển ngay sang `/thuong-lai/rfq/:id`).
- **Trang Danh sách `/thuong-lai/rfq`:**
  - Bọc trong `TraderWorkspaceLayout`, 1 thẻ `<h1>`: **Yêu cầu báo giá của tôi (RFQ)**.
  - Thanh Tabs trạng thái cuộn ngang mượt (khớp `ADR-0006` §8): `Tất cả`, `Đến lượt bạn` (`status=quoted`), `Chờ hộ nuôi phản hồi` (`status=sent,responding`), `Đã chấp nhận` (`status=accepted`), `Kết thúc khác` (`status=rejected,expired,cancelled`).
  - Bảng Desktop (`>= 768px`) → Card List Mobile (`360px`): Mã RFQ, Nguồn cung (loại tôm, kích cỡ, khu vực), Hộ nuôi, Số lượng yêu cầu (kg), Báo giá mới nhất (VNĐ/kg nếu có), Hạn hiệu lực (`deadline_at`), `StatusBadge` Chữ + Icon (`display_status`), nút **Xem & thương lượng**.
  - Đủ 4 trạng thái UI (Loading skeleton, Empty state kèm nút **Khám phá nguồn cung** → `/nguon-cung`, Error + Thử lại, Data + phân trang).

### 4.2. Lát `S4-08` — Hộ nuôi Hộp RFQ & Gửi Báo giá *(đã đồng bộ với API thực tế `S4-03b` & `ADR-0006`)*

- **Trang Danh sách `/ho-nuoi/rfq`:**
  - Bọc trong `FarmerWorkspaceLayout`, 1 thẻ `<h1>`: **Hộp yêu cầu báo giá (RFQ)**.
  - Bộ lọc theo trạng thái (mặc định ưu tiên lọc các RFQ đang cần hộ nuôi phản hồi `status=sent,responding`; các tab khác: `Tất cả`, `Chờ thương lái` (`quoted`), `Đã chấp nhận` (`accepted`), `Kết thúc khác` (`rejected,expired,cancelled`)), bảng Desktop → Card List Mobile hiển thị: Mã RFQ, Thương lái (tên/đơn vị kinh doanh), Nguồn cung, Số lượng khách cần (kg), Ngày cần hàng (`needed_by_date`), Hạn phản hồi (`deadline_at`), `StatusBadge` (`display_status`), nút hành động (**Gửi báo giá** khi `status === 'sent'` chưa quá hạn hoặc **Xem chi tiết**).
- **Form Gửi Báo giá (`QuotationFormModal` / panel):**
  - Hiển thị tóm tắt yêu cầu của Thương lái ở trên và nhãn chỉ-đọc `Hiệu lực báo giá: 3 ngày kể từ lúc gửi (do hệ thống tự động thiết lập)`.
  - Các trường (`BR12`, `FR29`, khớp `S4-03b`):
    1. **Đơn giá đề xuất (VNĐ/kg)** (`unit_price`, bắt buộc `*`, số nguyên `> 0`).
    2. **Số lượng có thể cung cấp (kg)** (`quantity_kg`, bắt buộc `*`, chuỗi thập phân `> 0` và `<= available_quantity_kg` theo `Q-S4-6`).
    3. **Khối tạm tính tự động (`bg-mint-badge rounded-xl p-3`):** `Tổng tạm tính = ROUND(Số lượng × Đơn giá, 0)` + chú thích *Giá trị cuối cùng tính theo khối lượng cân thực tế*.
    4. **Điều kiện giao nhận** (`delivery_terms`, tùy chọn, tối đa 500 ký tự).
    5. **Điều kiện thanh toán ngoại tuyến** (`payment_terms`, tùy chọn, tối đa 500 ký tự — nhắc chỉ là mô tả ngoại tuyến, không xử lý tiền).
    6. **Ngày giao dự kiến** (`delivery_date`, tùy chọn, `Y-m-d`, `>= hôm nay`).
    7. **Ghi chú thêm** (`note`, tùy chọn, tối đa 1000 ký tự) — bắt buộc hiển thị dòng nhắc minh bạch (`ADR-0006` §19.5).
  - Nút chính (`brand-coral` + `coral-label`, `rounded-lg`, `min-h-[44px]`): **Gửi báo giá** (gọi `POST /api/v1/rfqs/{id}/quotations`).

### 4.3. Lát `S4-09` — Luồng Thương lượng Nhiều vòng & Xác nhận Thỏa thuận *(đã đồng bộ với API thực tế `S4-04..S4-06b`)*

- **Bố cục 2 cột trên Desktop (`lg:grid-cols-12 gap-6`):**
  - **Cột trái (`lg:col-span-4`):** Thẻ tóm tắt RFQ (mã RFQ, `StatusBadge` theo `display_status`, hạn hiệu lực `deadline_at`, thông tin nguồn cung + giá tham khảo, thông tin đối tác rút gọn, nút `Từ chối RFQ` cho Hộ nuôi khi `sent` qua `POST /rfqs/{id}/reject` hoặc nút `Hủy RFQ` cho Thương lái khi đang mở qua `POST /rfqs/{id}/cancel` — luôn có Modal xác nhận).
  - **Cột phải (`lg:col-span-8`):**
    1. **Banner kết quả khi đã chốt (`status === 'accepted'`):** Nền `status-success-bg`, chữ `status-success-text`, hiển thị đầy đủ khối `agreement` (đơn giá, số lượng, `estimated_total_vnd` tạm tính, điều kiện giao nhận/thanh toán, ngày giao) + nút **Xem thông tin liên hệ đối tác** (khi `can_view_contact === true`, gọi `GET /api/v1/rfqs/{id}/contact` trả họ tên + SĐT đối tác và ghi chú lượt xem được ghi nhận vào nhật ký kiểm toán theo `Q-S4-7`) + nút chuyển sang đơn hàng (nối sang Sprint 5 khi có).
    2. **Dòng thời gian các phiên bản báo giá bất biến (`QuotationTimeline`):**
       - Sắp xếp rõ ràng theo thứ tự phiên bản (`V1`, `V2`, `V3`…), mỗi thẻ hiển thị: số phiên bản, vai trò & tên người gửi (`Hộ nuôi` / `Thương lái`), thời điểm gửi, `StatusBadge` phiên bản, Đơn giá đề xuất (`text-coral` `font-bold`), Số lượng (kg), Tổng tạm tính, `delivery_terms`, `payment_terms`, `delivery_date`, `note`, và `reject_reason` (nếu có).
       - Phiên bản mới nhất đang có hiệu lực nổi bật với nền `mint` + viền `brand-navy`, kèm chỉ báo thay đổi so với phiên bản trước (VD: `Đơn giá: -50.000 đ/kg`).
    3. **Khối Hành động theo Lượt (`RfqActionPanel`):**
       - **Chỉ bên nhận đề xuất mới nhất (đang `status === 'sent'` và `!is_expired`)** mới thấy 3 hành động:
         - Nút CTA chính (`brand-coral` + `coral-label`): **Chấp nhận thỏa thuận** → mở Modal xác nhận tóm tắt đầy đủ (`unit_price`, `quantity_kg`, `estimated_total_vnd` tạm tính, `delivery_terms`, `payment_terms`, `delivery_date` và cảnh báo đây là **cam kết chính thức không thể hoàn tác** theo `Q-S4-4`) trước khi gọi `POST /api/v1/quotations/{quotation}/confirm`.
         - Nút phụ (`brand-navy` outline): **Đề xuất điều chỉnh** → mở form tạo phiên bản mới (`unit_price`, `quantity_kg`, `delivery_terms`, `payment_terms`, `delivery_date`, `note` kèm dòng nhắc minh bạch `Q-S4-13`) gọi `POST /api/v1/quotations/{quotation}/counter`.
         - Nút phụ (`text-coral` outline): **Từ chối đề xuất** → mở Modal bắt buộc nhập lý do (`5–500` ký tự) gọi `POST /api/v1/quotations/{quotation}/reject`.
       - **Bên vừa gửi đề xuất mới nhất:** Hiển thị hộp thông báo `mint-badge` *Đã gửi đề xuất phiên bản `VX` — đang chờ đối tác phản hồi* (không có nút tự chấp nhận).
       - **Khi RFQ đã `accepted` / `rejected` / `expired` / `cancelled` hoặc `is_expired === true`:** Khóa/ẩn toàn bộ form phản hồi và nêu rõ trạng thái kết thúc (kèm `close_reason` nếu có).

---

## 5. Kịch bản Kiểm thử TDD (Vitest + Testing Library — Viết trước & Xác nhận RED)

1. **`TraderRfqListPage.test.jsx` (`S4-07`):**
   - Tạo RFQ từ `/nguon-cung/:id`: validate số lượng `> 0`, focus ô lỗi đầu tiên khi `422`, chống gửi đôi, gửi `POST /rfqs` thành công.
   - Danh sách `/thuong-lai/rfq`: đủ 4 trạng thái UI, lọc theo trạng thái, phân trang; `CUSTOMER` và `FARMER` vào `/thuong-lai/rfq` bị chặn sang `/khong-co-quyen`.
2. **`FarmerRfqListPage.test.jsx` (`S4-08`):**
   - Hiển thị hộp RFQ đến của hộ nuôi, lọc trạng thái, mở form gửi báo giá đầu tiên, tính đúng tạm tính `Số lượng × Đơn giá`, validate `unit_price > 0` và `quantity_kg > 0`, gửi `POST /rfqs/{id}/quotations` thành công.
   - `TRADER` / `CUSTOMER` vào `/ho-nuoi/rfq` bị chặn sang `/khong-co-quyen`.
3. **`RfqDetailPage.test.jsx` (`S4-09`):**
   - Render dòng thời gian nhiều phiên bản bất biến (`V1`, `V2`, `V3`) không có nút sửa/xóa bản cũ.
   - Bên gửi phiên bản mới nhất **không** thấy nút `Chấp nhận thỏa thuận`; bên nhận thấy đủ `Chấp nhận thỏa thuận`, `Đề xuất điều chỉnh`, `Từ chối`.
   - Gửi đề xuất điều chỉnh tạo phiên bản mới trong timeline; bấm `Chấp nhận thỏa thuận` mở Modal xác nhận điều kiện cuối và gọi API confirm; xử lý `409` đồng thời bằng thông báo rõ ràng + tải lại dữ liệu.
   - Trạng thái `expired`/`cancelled`/`rejected` khóa mọi nút phản hồi; xử lý `403`/`404` chống IDOR gọn gàng.

---

## 6. Cổng Kiểm định Tuyệt đối Impeccable & UI/UX Pro Max (Definition of Done)

Áp dụng cho từng lát (`S4-07`, `S4-08`, `S4-09`) trước khi commit:

- [ ] **TDD & Hồi quy:** Test mới đã từng **ĐỎ** đúng lý do, sau khi code đạt **XANH** 100%; toàn bộ hồi quy frontend xanh 100%.
- [ ] **Lint & Build:** `npm run lint` 0 lỗi; `npm run build` sạch.
- [ ] **Chuẩn Impeccable:** `npx impeccable detect src/` đạt **0 cảnh báo, 0 advisory**; 100% token `src/index.css` (không chữ trắng trên `brand-coral`, không `#F07452` chữ thường, không `#7B8794`/`#FAF7F2`); `impeccable shot` ở `360px / 768px / 1280px` đạt 0 đè/0 cắt/0 tràn ngang.
- [ ] **Chuẩn UI/UX Pro Max:** 1 CTA chính theo đúng lượt phản hồi; timeline phân tách rõ phiên bản mới nhất và lịch sử bất biến; bảng Desktop → Card List Mobile; chạm `>= 44×44px`; focus ô lỗi đầu tiên; chống gửi đôi; đủ 4 trạng thái UI.
- [ ] **Bảo mật & Nghiệp vụ:** Chỉ `TRADER` tạo RFQ, `CUSTOMER` không vào luồng B2B, không tự chấp nhận báo giá của chính mình, không nút thanh toán online, mọi API qua `httpClient.js`, không `dangerouslySetInnerHTML`.
- [ ] **Tài liệu & Dừng:** Cập nhật `docs/PROGRESS.md` sau mỗi lát và dừng chờ chủ dự án xác nhận.
