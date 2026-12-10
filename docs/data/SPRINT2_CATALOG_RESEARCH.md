# Tài liệu nghiên cứu, nguồn xác minh và đối chiếu dữ liệu danh mục S2-Q1 (SC-Lobster)

> **Trạng thái S2-Q1:** **ĐÃ HOÀN TẤT & ĐƯỢC CHỦ DỰ ÁN PHÊ DUYỆT** (`areas`: **Đã chốt — 5 ĐVHC 2025**; `lobster_species`: **Đã chốt — 2 loài MVP**; `size_grades`: **Đã chốt — Phương án B, 8 hạng**).
> **File dữ liệu chính thức đã chốt:** [`docs/data/sprint2_catalog_proposal.json`](./sprint2_catalog_proposal.json)
> **File mẫu trống gốc (giữ nguyên):** [`docs/data/sprint2_catalog_template.json`](./sprint2_catalog_template.json)
> **Ngày cập nhật:** 11/12/2026

---

## 0. Xác nhận về cấu trúc schema hiện có (không sửa schema)
- Đối chiếu trực tiếp `docs/database/sc_lobster_schema.sql`:
  - `areas` (dòng 65–77): đã có `id`, `parent_id`, `code`, `name`, `level`, `latitude`, `longitude`, `is_active`.
  - `lobster_species` (dòng 79–89): đã có `id`, `code`, `name`, `scientific_name`, `description`, `sort_order`, `is_active`.
  - `size_grades` (dòng 91–102): đã có `id`, `code`, `name`, `min_weight_g`, `max_weight_g`, `sort_order`, `is_active` và `CHECK ck_size_range`.
- Cột `is_active` **đã có sẵn** trong cả 3 bảng của schema hiện tại; không tự thêm hay sửa đổi bất kỳ cột hoặc giá trị enum nào trong công việc S2-Q1.

---

## 1. Danh mục khu vực (`areas`) — ĐÃ CHỐT CHO LÁT 2.1

### 1.1. Căn cứ pháp lý và phạm vi
- Theo **Nghị quyết số 1660/NQ-UBTVQH15** (ban hành ngày 16/06/2025, hiệu lực **01/07/2025**) của Ủy ban Thường vụ Quốc hội về sắp xếp đơn vị hành chính cấp xã của tỉnh Đắk Lắk năm 2025 (sau khi sáp nhập tỉnh Phú Yên vào tỉnh Đắk Lắk và chấm dứt hoạt động cấp huyện):
  - Địa bàn thị xã Sông Cầu cũ (13 xã/phường trước đây) được tổ chức lại thành **5 đơn vị hành chính cấp xã** thuộc mô hình chính quyền địa phương hai cấp.
- Chủ dự án chốt:
  - Dùng đúng **5 đơn vị hành chính cấp xã mới** là các nút cấp cao nhất (`parent_code = NULL`).
  - **Không** đưa `SONG_CAU` vào bảng `areas` với `level = district` (cụm từ "địa bàn Sông Cầu cũ" chỉ dùng ở metadata/nội dung giới thiệu phạm vi hoạt động).
  - Sử dụng giá trị `level = 'ward'` cho cả phường và xã theo enum hiện tại (`district | ward | zone`), không thêm giá trị enum mới.
  - Giữ lại `XA_XUAN_THO` để phục vụ địa chỉ cư trú hợp lệ của hộ nuôi.
  - Toàn bộ `latitude` và `longitude` để **`NULL`** trong Lát 2.1 (xem xét bổ sung ở Sprint 3 khi chốt giải pháp bản đồ).
  - **Tạm thời chưa đưa** các vùng/tiểu vùng nuôi (`Vịnh Xuân Đài`, `Đầm Cù Mông`, `Vũng La`, `Vũng Chào`, `Vũng Sứ`, `Vũng Lắm`, `Vũng Mắm`) vào dữ liệu chính thức Lát 2.1; chỉ bổ sung dưới `level = 'zone'` sau khi xác minh đầy đủ tên gọi, phạm vi địa lý và quan hệ với đơn vị hành chính tương ứng (không suy đoán `parent_code`).

### 1.2. Danh sách 5 bản ghi `areas` đã chốt

| `code` | `name` | `level` | `parent_code` | `sort_order` | `latitude` / `longitude` | Mức tin cậy | Nguồn pháp lý trực tiếp |
|---|---|---|---|---:|---|---|---|
| `PHUONG_XUAN_DAI` | Phường Xuân Đài | `ward` | `NULL` | 1 | `NULL` | **Đã xác minh** | NQ 1660/NQ-UBTVQH15 (từ phường Xuân Thành và phường Xuân Đài cũ) — `chinhphu.vn`, `daklak.gov.vn`, `thuvienphapluat.vn` |
| `PHUONG_SONG_CAU` | Phường Sông Cầu | `ward` | `NULL` | 2 | `NULL` | **Đã xác minh** | Khoản 93 Điều 1 NQ 1660/NQ-UBTVQH15 (từ phường Xuân Yên, phường Xuân Phú, xã Xuân Phương, xã Xuân Thịnh) — `chinhphu.vn`, `daklak.gov.vn`, `thuvienphapluat.vn` |
| `XA_XUAN_THO` | Xã Xuân Thọ | `ward` | `NULL` | 3 | `NULL` | **Đã xác minh** | NQ 1660/NQ-UBTVQH15 (từ xã Xuân Lâm, xã Xuân Thọ 1, xã Xuân Thọ 2) — `chinhphu.vn`, `daklak.gov.vn`, `thuvienphapluat.vn` |
| `XA_XUAN_CANH` | Xã Xuân Cảnh | `ward` | `NULL` | 4 | `NULL` | **Đã xác minh** | NQ 1660/NQ-UBTVQH15 (từ xã Xuân Bình và xã Xuân Cảnh cũ) — `chinhphu.vn`, `daklak.gov.vn`, `thuvienphapluat.vn` |
| `XA_XUAN_LOC` | Xã Xuân Lộc | `ward` | `NULL` | 5 | `NULL` | **Đã xác minh** | NQ 1660/NQ-UBTVQH15 (từ xã Xuân Hải và xã Xuân Lộc cũ) — `chinhphu.vn`, `daklak.gov.vn`, `thuvienphapluat.vn` |

---

## 2. Danh mục loại tôm hùm (`lobster_species`) — ĐÃ CHỐT CHO MVP

### 2.1. Danh sách 2 loài chủ lực đã chốt

| `code` | `name` | Tên thông dụng khác | `scientific_name` | `sort_order` | Mức tin cậy | Nguồn xác minh |
|---|---|---|---|---:|---|---|
| `TOM_HUM_BONG` | Tôm hùm bông | Tôm hùm sao | *Panulirus ornatus* | 1 | **Đã xác minh** | Trung tâm Khuyến nông Quốc gia (`khuyennongvn.gov.vn`), Tạp chí KH-CN Thủy sản ĐH Nha Trang (`jfst.vn`), VASEP (`vasep.com.vn`), Báo Nhân Dân (`nhandan.vn`) |
| `TOM_HUM_XANH` | Tôm hùm xanh | Tôm hùm đá | *Panulirus homarus* | 2 | **Đã xác minh** | Trung tâm Khuyến nông Quốc gia (`khuyennongvn.gov.vn`), ĐH Nha Trang (`jfst.vn`), FAO (`fao.org`), VASEP (`vasep.com.vn`), Báo Thanh Niên (`thanhnien.vn`) |

### 2.2. Ghi chú thực tiễn sản xuất và lưu ý nghiệp vụ
- **Không đưa vào seed MVP:** `TOM_HUM_TRE` (*Panulirus polyphagus*), `TOM_HUM_DO` (*Panulirus longipes*), `TOM_HUM_SOI` (*Panulirus stimpsoni*).
- **Biến động thực tế theo thời điểm (2023–2025):**
  - Theo báo cáo VASEP (`vasep.com.vn`), Báo Nhân Dân (`nhandan.vn`) và Báo Thanh Niên (`thanhnien.vn`) năm 2024, tổng quy mô tại Sông Cầu đạt khoảng 129.320 lồng nuôi (> 2.190 tấn), trong đó **tôm hùm xanh chiếm tỷ trọng áp đảo**.
  - Do từ cuối 2023–2024 phía Trung Quốc áp dụng quy định nghiêm ngặt với tôm hùm bông nguồn gốc tự nhiên (yêu cầu chứng minh F2 nhân tạo), xuất khẩu chính ngạch tôm hùm bông bị đình trệ mạnh và nhiều hộ nuôi tại Sông Cầu chuyển sang nuôi tôm hùm xanh.
  - Vì vậy: 2 loài `TOM_HUM_BONG` và `TOM_HUM_XANH` là **phạm vi danh mục sản phẩm MVP được lựa chọn**, **không** mặc định cả hai loài luôn có nguồn cung thường xuyên tại mọi thời điểm; hộ nuôi chỉ được đăng tin cho sản phẩm thực tế đang nuôi hoặc có thể cung cấp.

---

## 3. Phân hạng kích cỡ (`size_grades`) — ĐÃ CHỐT PHƯƠNG ÁN B (8 HẠNG)

### 3.1. Cơ sở pháp lý và đặc thù thị trường Sông Cầu
1. **Không có TCVN/QCVN bắt buộc về gram cho tôm hùm sống thương phẩm:**
   - `QCVN 02-34-2:2021/BNNPTNT` chỉ quy định tiêu chuẩn **tôm hùm giống** (theo cm chiều dài thân).
   - `TCVN 7110:2008` áp dụng cho tôm hùm đông lạnh nhanh (an toàn thực phẩm, phương pháp thử), không quy định bảng phân hạng gram cho tôm sống thương phẩm.
   - Mọi phương án dưới đây đều dựa trên **tập quán thu mua thương phẩm thực tế** tại Sông Cầu / Nam Trung Bộ (`Có căn cứ nhưng cần xác nhận`).
2. **Cơ cấu định giá thực tế theo từng loài tại Sông Cầu (2024–2025):**
   - **Tôm hùm xanh** (nguồn: Báo Thanh Niên, VASEP 2024–2025, `tomhumviet.com`, `ghesong.vn`):
     - **Size xuất khẩu chủ lực (Loại 1 xuất khẩu Trung Quốc):** **`200–300g/con`** (~3–5 con/kg; một số đợt gom từ 150–300g/con), thường được thương lái thu mua mạnh nhất và có thời điểm giá cao hơn cả size lớn hơn (670.000–800.000 đ/kg tại bè).
     - **Size trung bình & lớn nội địa:** **`300–400g/con`** (~2,5–3 con/kg) và **`400–500g/con`** (~2–2,5 con/kg), phục vụ chủ yếu nhà hàng nội địa (TP.HCM, Hà Nội…).
     - **Size nhỏ / dạt:** **`< 200g/con`** (≥ 5 con/kg hoặc tôm yếu/ngộp).
   - **Tôm hùm bông** (nguồn: Báo Lao Động, CafeF, Tạp chí Thủy sản Việt Nam, `thuonghieusanpham.vn`):
     - **Loại 1 (hàng tuyển / xuất khẩu):** **`≥ 1.000g/con`** (1 kg up; cỡ đại/VIP từ `≥ 1,5–2,0 kg/con`).
     - **Loại 2 (phổ biến nhất):** **`700–999g/con`** (0,7 đến dưới 1,0 kg/con).
     - **Loại 3 / tôm lỡ:** **`500–699g/con`** (0,5 đến dưới 0,7 kg/con; một số đợt từ 400g).
     - **Tôm nhỏ / dạt:** **`< 400–500g/con`**.
3. **Ràng buộc schema hiện tại:** Bảng `size_grades` **không có cột `species_id`** nên một bộ phân hạng duy nhất phải dùng chung cho cả 2 loài, đồng thời liên tiếp trên tập số nguyên gram (không chồng lấn, không khoảng trống).

### 3.2. Phân tích chi tiết 7 mốc bạn yêu cầu xem xét (Phương án A)

| `code` | Tên hiển thị đề xuất | `min_weight_g` | `max_weight_g` | Ý nghĩa thương mại thực tế | Đánh giá mức độ phù hợp tại Sông Cầu | Nguồn tham khảo |
|---|---|---:|---:|---|---|---|
| `UNDER_200G` | Dưới 200g/con (< 0,2 kg) | `1` | `199` | Tôm xanh cỡ nhỏ/baby (≥ 5 con/kg), hoặc tôm non/tôm lỡ nhỏ. | **Phù hợp.** Tách sạch nhóm tôm nhỏ dưới ngưỡng thương phẩm chuẩn 200g (dù một số đợt xuất khẩu có gom từ 150g). | `tomhumviet.com`, `nongnghiepmoitruong.vn`, `thanhnien.vn` |
| `G200_299` | 200g – 299g/con (0,2 – dưới 0,3 kg) | `200` | `299` | **Size xuất khẩu chủ lực (Loại 1 xuất khẩu Trung Quốc)** của tôm hùm xanh (~3,3–5 con/kg). | **Rất phù hợp.** Trùng khớp chính xác khoảng 0,2–0,3 kg được VASEP & Thanh Niên ghi nhận là phân khúc thu mua chính tại bè Sông Cầu 2024–2025. | `vasep.com.vn`, `thanhnien.vn` (2024–2025) |
| `G300_399` | 300g – 399g/con (0,3 – dưới 0,4 kg) | `300` | `399` | Tôm xanh cỡ trung phổ biến (~2,5–3,3 con/kg, nhóm 3 con/kg) cho nhà hàng nội địa; tôm bông cỡ lứa. | **Rất phù hợp cho tôm xanh.** Tách rõ nhóm ~3 con/kg khỏi nhóm xuất khẩu 200–299g và nhóm lớn 2 con/kg. | `thanhnien.vn`, `ghesong.vn`, `jfst.vn` |
| `G400_499` | 400g – 499g/con (0,4 – dưới 0,5 kg) | `400` | `499` | Tôm xanh cỡ lớn / hàng tuyển (~2–2,5 con/kg, nhà hàng nội địa); ngưỡng dưới tôm bông nhỏ. | **Rất phù hợp cho tôm xanh.** Phản ánh rõ phân khúc 2 con/kg của tôm xanh nuôi đủ vụ (~400–500g theo ĐH Nha Trang). | `jfst.vn`, `thanhnien.vn`, `ghesong.vn`, `tomhumviet.com` |
| `G500_999` | 500g – 999g/con (0,5 – dưới 1,0 kg) | `500` | `999` | Tôm xanh đại (> 0,5 kg, ít gặp) **và** toàn bộ tôm hùm bông dưới 1 kg (gồm cả Loại 3 0,5–0,7 kg lẫn Loại 2 0,7–1,0 kg). | **Điểm cần cân nhắc:** Hợp lý nếu giao dịch chủ yếu là tôm xanh, nhưng **hơi rộng với tôm hùm bông** vì thương lái phân giá khá rõ tại mốc **700g (0,7 kg)** giữa tôm lỡ (0,5–0,7 kg) và tôm Loại 2 (0,7–1,0 kg). | `laodong.vn`, `thuysanvietnam.com.vn`, `thuonghieusanpham.vn` |
| `G1000_1999` | 1.000g – 1.999g/con (1,0 – dưới 2,0 kg) | `1000` | `1999` | Tôm hùm bông Loại 1 (hàng 1 kg up — phân khúc giá trị cao chủ lực). | **Phù hợp.** Khớp chuẩn ranh giới 1,0 kg/con của tôm hùm bông Loại 1; phần lớn tôm bông nuôi thương phẩm rơi vào 1,0–1,8 kg. | `laodong.vn`, `cafef.vn`, `thuysanvietnam.com.vn` |
| `G2000_UP` | Từ 2.000g/con trở lên (≥ 2,0 kg) | `2000` | `NULL` | Tôm hùm bông cỡ đại / VIP (nuôi lâu năm hoặc tự nhiên). | **Phù hợp** như hạng mở trên cùng (`max_weight_g = NULL`), dù sản lượng nuôi lồng ở mốc ≥ 2 kg không nhiều. | `locbien.com`, `daihaisan.com`, `thuysanvietnam.com.vn` |

### 3.3. So sánh các phương án phân hạng kích cỡ cho MVP

| Tiêu chí | **Phương án A (7 hạng — theo 7 mốc bạn yêu cầu phân tích)** | **Phương án B (8 hạng — tách `500–999g` tại mốc 700g)** | **Phương án C (7 hạng — gộp `300–499g`, tách 700g & cắt đỉnh 1.500g)** |
|---|---|---|---|
| **Danh sách mốc (gram)** | `1–199`, `200–299`, `300–399`, `400–499`, `500–999`, `1000–1999`, `≥ 2000` | `1–199`, `200–299`, `300–399`, `400–499`, **`500–699`**, **`700–999`**, `1000–1999`, `≥ 2000` | `1–199`, `200–299`, `300–499`, `500–699`, `700–999`, `1000–1499`, `≥ 1500` |
| **Mức độ khớp Tôm hùm xanh (chủ lực Sông Cầu 2024–2025)** | **Rất cao:** tách đủ `< 200g`, `200–299g` (xuất khẩu chủ lực), `300–399g` (~3 con/kg), `400–499g` (~2 con/kg). | **Rất cao:** giữ nguyên 100% độ chi tiết cho tôm xanh như Phương án A. | **Trung bình:** không tách được 3 con/kg (`300–399g`) với 2 con/kg (`400–499g`). |
| **Mức độ khớp Tôm hùm bông** | **Trung bình:** gộp `500–999g` làm mờ ranh giới giá thực tế tại mốc `700g` (Loại 3 vs Loại 2). | **Rất cao:** tách đúng `500–699g` (Loại 3 / tôm lỡ), `700–999g` (Loại 2 chuẩn thương phẩm), `1000–1999g` (Loại 1), `≥ 2000g` (VIP); khớp cả chú thích `"Size 0.5–0.7 kg/con"` trong `sc_lobster_schema.sql`. | **Cao:** tách tốt dải bông, nhưng mốc đỉnh `≥ 1500g` gộp chung hàng 1,5 kg với hàng đại ≥ 2 kg. |
| **Trải nghiệm chọn trên giao diện (UX)** | Rất gọn (7 lựa chọn). | Gọn (8 lựa chọn, chỉ tăng 1 dòng so với A). | Rất gọn (7 lựa chọn). |
| **Khuyến nghị kỹ thuật** | Chọn nếu ưu tiên tối giản tuyệt đối và xác định giao dịch thực tế hầu như chỉ xoay quanh tôm hùm xanh. | **Khuyến nghị cân bằng nhất cho MVP 2 loài** (giữ trọn ưu điểm tôm xanh của A + chuẩn mốc giá 700g của tôm bông). | Không ưu tiên bằng B vì kém chi tiết cho tôm hùm xanh ở Sông Cầu. |

### 3.4. Danh sách chính thức 8 hạng `size_grades` đã chốt (Phương án B)

| `code` | Tên hiển thị | `min_weight_g` | `max_weight_g` | `sort_order` | Ý nghĩa thương mại chính |
|---|---|---:|---:|---:|---|
| `UNDER_200G` | Dưới 200g/con (< 0,2 kg) | `1` | `199` | 1 | Tôm xanh cỡ nhỏ/baby (≥ 5 con/kg) |
| `G200_299` | 200g – 299g/con (0,2 – dưới 0,3 kg) | `200` | `299` | 2 | Tôm xanh xuất khẩu chủ lực (Loại 1 xuất khẩu Trung Quốc) |
| `G300_399` | 300g – 399g/con (0,3 – dưới 0,4 kg) | `300` | `399` | 3 | Tôm xanh cỡ trung (~3 con/kg, nhà hàng nội địa) |
| `G400_499` | 400g – 499g/con (0,4 – dưới 0,5 kg) | `400` | `499` | 4 | Tôm xanh cỡ lớn/tuyển (~2 con/kg); ngưỡng dưới tôm bông nhỏ |
| `G500_699` | 500g – 699g/con (0,5 – dưới 0,7 kg) | `500` | `699` | 5 | Tôm bông Loại 3 / cỡ vừa; tôm xanh hàng đại |
| `G700_999` | 700g – 999g/con (0,7 – dưới 1,0 kg) | `700` | `999` | 6 | Tôm bông Loại 2 thương phẩm phổ biến |
| `G1000_1999` | 1.000g – 1.999g/con (1,0 – dưới 2,0 kg) | `1000` | `1999` | 7 | Tôm bông Loại 1 (hàng 1 kg up chủ lực) |
| `G2000_UP` | Từ 2.000g/con trở lên (≥ 2,0 kg) | `2000` | `NULL` | 8 | Tôm bông cỡ đại / VIP |
