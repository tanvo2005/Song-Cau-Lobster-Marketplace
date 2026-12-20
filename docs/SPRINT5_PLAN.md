# Kế hoạch Triển khai Sprint 5 — Đơn hàng, Cân thực tế, Đối soát & Thanh toán Ngoại tuyến (`S5-01`..`S5-09`)

**Tài liệu nền tảng:** `docs/ROADMAP.md`, `docs/database/sc_lobster_schema.sql`, `docs/adr/0007-orders-settlement-and-offline-payment.md`, `docs/ui_spec_sprint5_orders_and_settlement.md`, `CONVENTIONS.md`.

---

## 1. Chia lát cắt tuần tự

| Lát | Phạm vi | Migration / Bảng | Endpoint chính | Kiểm chứng bắt buộc |
|---|---|---|---|---|
| **S5-01** | API tạo đơn từ thỏa thuận `accepted`, chụp snapshot điều kiện (`BR15`), trừ tồn kho `Q1` dưới khóa PK, chống trùng 1 thỏa thuận → 1 đơn (`uq_orders_quotation`), `order_events` | `orders`, `order_events` | `POST /api/v1/orders` | TDD RED→GREEN, `OrderLockContractTest`, đồng thời thật 30 vòng (2 bên cùng bấm tạo đơn; 2 thỏa thuận cùng tranh tồn kho), bất biến DB |
| **S5-02** | API danh sách & chi tiết đơn hàng theo vai trò (`404` người ngoài cuộc), chuyển trạng thái `confirm`/`start`/`deliver`/`complete`/`cancel` (hủy trước `delivered` hoàn tồn kho, hủy `pending_confirmation` không phạt), ghi `order_events` & `audit_logs` | — | `GET /api/v1/orders`, `GET /api/v1/orders/{order}`, `POST /api/v1/orders/{order}/{confirm\|start\|deliver\|complete\|cancel}` | TDD RED→GREEN, ma trận trạng thái + IDOR, đồng thời thật 30 vòng (`confirm` vs `cancel`, `deliver` vs `cancel`), `EXPLAIN` index |
| **S5-03** | API ghi nhận cân thực tế, đơn giá cuối, điều chỉnh (`adjustment_amount`, `adjustment_note`), DB tự tính `final_amount` (STORED GENERATED), lưu snapshot `order_events.payload`, cập nhật lại `payment_status` nếu cần | `order_settlements` | `PUT /api/v1/orders/{order}/settlement`, `GET /api/v1/orders/{order}/settlement` | TDD RED→GREEN (kiểm công thức DB GENERATED khớp `VndMoney`, `adjustment_amount` âm/dương, chặn `final_amount < 0`), migration fresh/rollback/migrate |
| **S5-04** | API đối soát xác nhận hai bên theo `revision_no`, báo bất đồng, sửa sau xác nhận tăng `revision_no` + bắt buộc `adjustment_note` + reset xác nhận + lịch sử `revisions` | `settlement_confirmations` | `POST /api/v1/orders/{order}/settlement/confirm`, `POST /api/v1/orders/{order}/settlement/dispute`, `GET /api/v1/orders/{order}/settlement/revisions` | TDD RED→GREEN, đồng thời thật 30 vòng (2 bên confirm cùng lúc; sửa khi đang confirm), bất biến DB |
| **S5-05** | API thanh toán ngoại tuyến (`cash \| bank_transfer \| other`, không số thẻ/tài khoản), đối tác xác nhận/báo tranh chấp (cấm tự xác nhận), tính lại `payment_status` độc lập (`unpaid`/`partial`/`paid`/`disputed`) | `order_payments` | `GET /api/v1/orders/{order}/payments`, `POST /api/v1/orders/{order}/payments`, `POST /api/v1/orders/{order}/payments/{payment}/{confirm\|dispute}` | TDD RED→GREEN, đồng thời thật 30 vòng (confirm vs dispute cùng payment), kiểm tính độc lập `BR20` |
| **S5-06** | API dòng thời gian lịch sử giao dịch hợp nhất (`order_events` + thông tin đối soát/thanh toán rút gọn, bất biến) | — | `GET /api/v1/orders/{order}/events` | TDD RED→GREEN, chống N+1 (`preventLazyLoading`), IDOR `404` |
| **Sync UI Spec** | Đồng bộ `docs/ui_spec_sprint5_orders_and_settlement.md` với API thực tế (`bank_transfer`, `adjustment_amount`, endpoint tường minh) | — | — | Commit `docs:` riêng trước `S5-07` |
| **S5-07** | UI Danh sách & Chi tiết đơn hàng (`/ho-nuoi/don-hang*`, `/thuong-lai/don-hang*`), `OrderThreeStatusBar`, `OrderStepper`, chuyển trạng thái + tạo đơn từ `RfqDetailPage` | — | — | Vitest TDD RED→GREEN, ESLint 0, Vite build, `impeccable detect src/` 0 |
| **S5-08** | UI Tab `Cân thực tế & Đối soát` (`OrderSettlementTab`): nhập cân/giá/điều chỉnh, bảng đối chiếu, xác nhận/bất đồng 2 bên, lịch sử `revision_no` | — | — | Vitest TDD RED→GREEN, ESLint 0, Vite build, `impeccable detect src/` 0 |
| **S5-09** | UI Tab `Thanh toán ngoại tuyến` (`OrderPaymentTab`, 0 trường thẻ/tài khoản) & Tab `Lịch sử giao dịch` (`OrderEventTimelineTab`) | — | — | Vitest TDD RED→GREEN, full regression frontend, ESLint 0, Vite build, `impeccable detect src/` 0 |

---

## 2. Bảng chuyển trạng thái `orders.order_status`

| Từ trạng thái | Sang trạng thái | Ai được làm | Endpoint | Điều kiện & Tác động |
|---|---|---|---|---|
| *(chưa có)* | `pending_confirmation` | `TRADER` hoặc `FARMER` (chủ RFQ `accepted`) | `POST /api/v1/orders` | Kiểm & trừ `supply_listings.available_quantity_kg`; nếu về `0` → tin `sold_out`; 1 thỏa thuận chỉ 1 đơn (`uq_orders_quotation`) |
| `pending_confirmation` | `confirmed` | `FARMER` | `POST /api/v1/orders/{order}/confirm` | Ghi `order_events`, `audit_logs` |
| `confirmed` | `in_progress` | `FARMER` | `POST /api/v1/orders/{order}/start` | Ghi `order_events`, `audit_logs` |
| `in_progress` | `delivered` | `FARMER` hoặc `TRADER` | `POST /api/v1/orders/{order}/deliver` | Ghi `order_events`, `audit_logs` |
| `delivered` | `completed` | `FARMER` hoặc `TRADER` | `POST /api/v1/orders/{order}/complete` | Bắt buộc `settlement_status = confirmed`; ghi `completed_at`, `order_events`, `audit_logs`; **không** chặn bởi `payment_status` |
| `pending_confirmation`, `confirmed`, `in_progress` | `cancelled` | `TRADER` hoặc `FARMER` | `POST /api/v1/orders/{order}/cancel` | Bắt buộc `reason` 5–500 ký tự; hoàn `agreed_quantity_kg` vào `supply_listings.available_quantity_kg` (mở lại `open` nếu đang `sold_out`); ở `pending_confirmation` không phạt |

---

## 3. Luật khóa PK & Bất biến CSDL Sprint 5

- Mọi `lockForUpdate()` trong Sprint 5 **chỉ dùng điều kiện bằng trên PK** (`ADR-0006` §15, `ADR-0007` §2.5).
- Bất biến kiểm tra cuối Sprint 5 trên DB dev `sc_lobster`:
  1. Không có `quotation_id` nào sinh > 1 `orders` (`uq_orders_quotation`).
  2. Không có `supply_listings.available_quantity_kg < 0`.
  3. Mọi `order_settlements` có `final_amount = ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount` và `final_amount >= 0`.
  4. Mọi đơn có `settlement_status = 'confirmed'` phải có đúng 2 dòng `settlement_confirmations` (`buyer` + `seller`, `decision = 'confirmed'`) ở cùng `revision_no` hiện tại.
  5. Không có `order_payments` nào có `confirmed_by = declared_by`.
