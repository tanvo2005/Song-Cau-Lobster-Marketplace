# ADR-0005: Quyền riêng tư tọa độ bè nuôi, tách lớp adapter bản đồ và nạp bất đồng bộ Leaflet ở frontend

- **Status:** Accepted
- **Date:** 2026-12-13

## Bối cảnh (Context)

Form thêm/sửa bè nuôi trên `/ho-nuoi/be-nuoi` (Lát 2.10) trước đây chỉ có hai ô nhập tay `Vĩ độ` và `Kinh độ`. Để hộ nuôi tại Sông Cầu đặt tọa độ bè thuận tiện hơn trên điện thoại hoặc máy tính, tính năng bổ sung hai cách nhập tùy chọn: (1) tự định vị thiết bị qua trình duyệt (Geolocation API — Chức năng B) và (2) chọn/kéo ghim trên bản đồ OpenStreetMap (Leaflet — Chức năng C).

Đồng thời, tọa độ bè nuôi là dữ liệu nhạy cảm thuộc quyền riêng tư của chủ hộ theo `BR24`, `NFR15` và `ADR-0004`, và bản đồ Leaflet (~150 kB JS + ~15,6 kB CSS) trước đây đang được import tĩnh trong `AreaMapPanel.jsx`, kéo toàn bộ Leaflet vào bundle khởi động của mọi trang.

## Quyết định (Decision)

1. **Quyền riêng tư tuyệt đối cho tọa độ bè nuôi (`BR24`, `NFR15`):**
   - Tọa độ bè (`latitude`, `longitude`) chỉ tồn tại trong React state của form trong thời gian thao tác và chỉ gửi tới API nội bộ của dự án (`/api/v1/farmer/rafts`).
   - **Không** đưa tọa độ vào URL/query/hash, `localStorage`/`sessionStorage`, `console.log` hay nội dung thông báo lỗi.
   - **Cấm** gọi bất kỳ dịch vụ reverse geocoding / tìm địa chỉ bên thứ ba (như Nominatim, Google Geocoding...) hoặc analytics; lưu lượng mạng ra ngoài duy nhất khi người dùng chủ động mở bản đồ là tải tile nền OpenStreetMap theo cấu hình tập trung trong `mapConfig.js`.
   - Bản đồ chọn vị trí bè chỉ xuất hiện trong modal quản lý bè của chủ hộ; giữ nguyên `location_visibility = 'area_only'` và không hiển thị bè trên `/ban-do` công khai.

2. **Tự định vị thiết bị (Chức năng B) là opt-in tường minh với ngưỡng có tên:**
   - Chỉ gọi `navigator.geolocation.getCurrentPosition` khi người dùng chủ động bấm nút `"Dùng vị trí hiện tại của tôi"`, không tự gọi khi mở modal.
   - Dùng hằng số có tên trong `raftLocationConfig.js` (không magic number): `GEOLOCATION_TIMEOUT_MS = 15000`, `GEOLOCATION_MAX_AGE_MS = 0`, `ACCURACY_WARN_THRESHOLD_M = 100`, `DISTANCE_WARN_THRESHOLD_KM = 30` (tính bằng Haversine so với tâm mặc định `SONG_CAU_DEFAULT_VIEW.center` từ `mapConfig.js`), `COORDINATE_PRECISION = 7`.
   - Cảnh báo khoảng cách `> 30 km` là cảnh báo mềm (không chặn lưu); luôn hiển thị sai số `±N m` và lời nhắc kéo ghim nếu người dùng không đứng tại bè; xử lý đủ 5 nhánh lỗi Geolocation với hướng dẫn tiếng Việt và luôn giữ nhập tay + chọn bản đồ khả dụng.

3. **Tách lớp adapter Leaflet & dùng chung loader nạp bất đồng bộ:**
   - Tách toàn bộ thao tác trực tiếp với Leaflet của form bè vào `frontend/src/features/farm/lib/raftMapAdapter.js` để:
     - Cô lập API thư viện bản đồ (tạo `L.divIcon` thay PNG mặc định tránh lỗi đường dẫn dưới Vite, `invalidateSize()`, `destroy()`, tách `layerGroup` thuộc miền `MAP_LAYER_DOMAINS.RAFTS`).
     - Mock gọn nhẹ, rõ ràng trong Vitest/jsdom.
   - Tạo loader dùng chung `frontend/src/lib/leafletLoader.js` nạp động `import('leaflet')` + `import('leaflet/dist/leaflet.css')` cho cả `AreaMapPanel` (S3-06) và `raftMapAdapter` (form bè), giúp Vite tách Leaflet thành chunk riêng và không nạp khi mở trang `/ho-nuoi/be-nuoi` hoặc khi bản đồ đang thu gọn.
   - Tái sử dụng một nguồn cấu hình tile/ghi công/tâm mặc định duy nhất từ `mapConfig.js` qua public export của `features/discovery/index.js`.

## Phương án đã loại (Rejected Alternatives)

1. **Cài `react-leaflet`:**
   - *Lý do loại:* Tăng thêm phụ thuộc ngoài không cần thiết (trái nguyên tắc gọn nhẹ đã chốt ở Q8), kém chủ động khi tách chunk nạp động và kiểm soát vòng đời `invalidateSize()`/`remove()` trong modal.
2. **Tích hợp geocoder / reverse geocoding (Nominatim, plugin tìm địa chỉ):**
   - *Lý do loại:* Làm rò rỉ tọa độ chính xác của bè nuôi ra dịch vụ bên thứ ba (vi phạm `BR24`, `NFR15`), đồng thời tăng phụ thuộc rate-limit của dịch vụ ngoài.
3. **Lưu tọa độ nháp hoặc vị trí gần nhất vào `localStorage` / `sessionStorage` / URL:**
   - *Lý do loại:* Dễ để sót dữ liệu tọa độ nhạy cảm trên thiết bị dùng chung hoặc rò rỉ qua lịch sử trình duyệt/Referer header.
4. **Giữ `import L from 'leaflet'` tĩnh ở đầu file:**
   - *Lý do loại:* Đẩy ~150 kB JS và ~15,6 kB CSS vào bundle khởi động của mọi trang kể cả trang không dùng bản đồ.

## Hệ quả (Consequences)

- **Tích cực:** Giảm mạnh kích thước bundle khởi động (tách hoàn toàn Leaflet JS + CSS thành chunk riêng); bảo vệ tuyệt đối quyền riêng tư tọa độ bè nuôi; cấu trúc gọn, dễ kiểm thử đơn vị và dễ thay nhà cung cấp tile tại một chỗ duy nhất (`mapConfig.js`).
- **Đánh đổi cần lưu ý:** Khi người dùng mở bản đồ lần đầu có thêm một bước tải chunk bất đồng bộ ngắn (được phủ bằng trạng thái `"Đang tải bản đồ..."` và nút `"Thử tải lại bản đồ"` nếu lỗi mạng). Các tương tác kéo ghim vật lý, tải tile thực tế và `invalidateSize()` không mô phỏng đầy đủ trong jsdom nên cần giữ kiểm chứng trên trình duyệt thật (CDP) khi sửa lớp adapter.
