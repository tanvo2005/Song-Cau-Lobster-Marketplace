# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Hộ nuôi tôm hùm:** đăng thông tin hộ nuôi, bè nuôi và nguồn cung; tiếp nhận yêu cầu thu mua; thương lượng giá với người mua.
- **Thương lái/người mua sỉ:** tìm nguồn hàng theo loại tôm, kích cỡ, số lượng và khu vực; gửi yêu cầu báo giá, thương lượng và xác nhận đơn hàng.
- **Khách hàng cá nhân:** đặc biệt là người dân và khách du lịch tại địa phương; tìm hiểu, tham khảo giá và gửi yêu cầu mua tôm hùm.
- **Quản trị viên:** quản lý tài khoản, xác minh thông tin hộ nuôi, kiểm duyệt tin đăng và theo dõi hoạt động giao dịch.

Sản phẩm tập trung vào các bên tham gia nuôi và mua bán tôm hùm tại Sông Cầu, Phú Yên.

## Product Purpose

SC-Lobster kết nối hộ nuôi với thương lái, người mua sỉ và khách hàng cá nhân trên một Marketplace tập trung. Mục tiêu là giúp các bên tìm nguồn cung nhanh hơn và thực hiện giao dịch mua bán tôm hùm địa phương thuận tiện, minh bạch và hiệu quả hơn.

## Public Homepage

The public homepage presents SC-Lobster using the **brand register**: coastal imagery, the approved navy/coral palette on white and mint surfaces, and expressive typography. It is an informational introduction, not a live marketplace; sample supply cards are explicitly illustrative. Use the shared tokens in [DESIGN.md](./DESIGN.md) for all colors, type sizes, spacing, radii, and shadows.

Future authenticated application screens use the **product register**, optimized for operational tasks and information clarity. Do not carry the homepage's expressive layout into those screens by default.

## Positioning

SC-Lobster là Marketplace chuyên biệt cho ngành tôm hùm tại Sông Cầu, kết hợp giao dịch B2B và B2C. Khác với việc chỉ đăng tin mua bán, nền tảng kết hợp hồ sơ hộ nuôi, thông tin bè nuôi trên bản đồ và quy trình báo giá, thương lượng, xác nhận đơn hàng, rồi đối soát giao dịch sau giao nhận.

## Operating Context

Giao dịch bắt đầu từ thông tin nguồn cung do hộ nuôi đăng và nhu cầu tìm kiếm của người mua. Hai bên có thể gửi yêu cầu báo giá (RFQ), trao đổi, thương lượng giá và xác nhận đơn hàng. Sau khi giao nhận, họ ghi nhận khối lượng thực tế, đơn giá cuối cùng và giá trị giao dịch. Thanh toán diễn ra trực tiếp bên ngoài hệ thống; nền tảng chỉ ghi nhận thông tin thanh toán.

## Capabilities and Constraints

- Hỗ trợ đăng ký, đăng nhập và phân quyền theo vai trò; hộ nuôi và thương lái có tài khoản riêng.
- Quản lý hồ sơ hộ nuôi, bè nuôi và nguồn cung; cho phép cập nhật, đăng tải và tìm kiếm nguồn cung theo loại tôm, kích cỡ, số lượng và khu vực.
- Hiển thị khu vực nuôi trên bản đồ, nhưng không mặc định công khai tọa độ chính xác của bè nuôi.
- Hỗ trợ RFQ, phản hồi báo giá, thương lượng và xác nhận đơn hàng.
- Giá trên tin đăng chỉ mang tính tham khảo; giá cuối cùng do hai bên thương lượng.
- Ghi nhận khối lượng thực tế, đơn giá cuối cùng, giá trị giao dịch và thông tin thanh toán để đối soát. MVP không tích hợp cổng thanh toán trực tuyến.
- Bảo vệ thông tin cá nhân và tài liệu xác minh; không mặc định công khai chúng.
- Quản trị viên quản lý tài khoản, xác minh thông tin hộ nuôi, kiểm duyệt tin đăng và theo dõi giao dịch.
- Các ràng buộc pháp lý và vận hành cụ thể chưa được quyết định.

## Brand Commitments

- Tên dự án: **Marketplace tôm hùm Sông Cầu (SC-Lobster)**.
- Phạm vi địa phương đã xác định: Sông Cầu, Phú Yên.
- Dùng logo được cung cấp tại `src/assets/brand/lo-go-tom-hum-v2.0.png` cho giao diện frontend hiện tại.
- Các cam kết nhận diện/thương hiệu khác chưa được quyết định.

## Evidence on Hand

Đã có logo tại `src/assets/brand/lo-go-tom-hum-v2.0.png`; không có ảnh nguồn cung, dữ liệu giao dịch, số liệu hiệu quả, khách hàng chứng thực hoặc nội dung chứng thực đã xác thực. Không tự tạo các bằng chứng này.

## Product Principles

- Kết nối trực tiếp các bên tham gia thị trường tôm hùm địa phương.
- Giúp người mua tìm nguồn phù hợp theo loại, kích cỡ, số lượng và khu vực.
- Phân biệt rõ giá tham khảo với giá giao dịch cuối cùng đã thương lượng.
- Ghi nhận dữ liệu giao nhận và đối soát mà không giả định thanh toán diễn ra trên nền tảng.
- Bảo vệ dữ liệu cá nhân, tài liệu xác minh và vị trí chính xác của bè nuôi.
