import { ROLE_CODES } from '../../constants/auth'

/**
 * Cấu hình khung trang chính (dashboard giữ chỗ) cho 4 vai trò trong Lát 6B-4.
 * Không chứa số liệu thống kê giả lập theo PRODUCT.md và DESIGN.md.
 * @readonly
 */
export const DASHBOARD_CONFIG = Object.freeze({
  [ROLE_CODES.FARMER]: {
    heading: 'Khu vực Hộ nuôi',
    summary:
      'Quản lý hồ sơ hộ nuôi, bè nuôi, gửi xác minh nguồn gốc và tiếp nhận yêu cầu thu mua từ thương lái, khách hàng.',
    modules: [
      {
        id: 'farmer-profile',
        title: 'Hồ sơ hộ nuôi',
        description: 'Khai báo và cập nhật thông tin hộ nuôi, khu vực Sông Cầu và trạng thái xác minh.',
        to: '/ho-nuoi/ho-so-ho-nuoi',
      },
      {
        id: 'farmer-rafts',
        title: 'Quản lý bè nuôi',
        description: 'Thêm, sửa danh sách lồng bè, lưu tọa độ riêng tư và chuyển trạng thái hoạt động.',
        to: '/ho-nuoi/be-nuoi',
      },
      {
        id: 'farmer-verification',
        title: 'Xác minh hộ nuôi',
        description: 'Gửi tài liệu xác minh an toàn và theo dõi trạng thái xét duyệt từ quản trị viên.',
        to: '/ho-nuoi/xac-minh',
      },
      {
        id: 'farmer-supply',
        title: 'Tin đăng nguồn cung',
        description: 'Tạo tin nguồn cung tôm hùm, cập nhật số lượng dự kiến, còn lại và trạng thái mở bán.',
        to: '/ho-nuoi/nguon-cung',
      },
      {
        id: 'farmer-rfq',
        title: 'Hộp yêu cầu báo giá (RFQ)',
        description: 'Tiếp nhận yêu cầu báo giá từ thương lái, gửi báo giá và thương lượng trực tiếp.',
        to: '/ho-nuoi/rfq',
      },
      {
        id: 'farmer-orders',
        title: 'Đơn hàng & đối soát',
        description: 'Theo dõi đơn hàng, xác nhận khối lượng cân thực tế và thanh toán ngoại tuyến.',
      },
    ],
  },
  [ROLE_CODES.TRADER]: {
    heading: 'Khu vực Thương lái',
    summary:
      'Tìm nguồn tôm hùm theo chủng loại, kích cỡ, sản lượng và thực hiện quy trình yêu cầu báo giá, thương lượng, đối soát đơn hàng.',
    modules: [
      {
        id: 'trader-supply',
        title: 'Tìm kiếm nguồn cung',
        description: 'Lọc tin đăng đang mở theo loại tôm, phân hạng kích cỡ, số lượng và khu vực nuôi.',
        to: '/nguon-cung',
      },
      {
        id: 'trader-rfq',
        title: 'Yêu cầu báo giá (RFQ)',
        description: 'Gửi yêu cầu báo giá tới hộ nuôi, theo dõi các vòng thương lượng và xác nhận thỏa thuận.',
        to: '/thuong-lai/rfq',
      },
      {
        id: 'trader-orders',
        title: 'Đơn hàng & đối soát',
        description: 'Theo dõi trạng thái đơn, xác nhận cân thực tế, giá cuối và khai báo thanh toán trực tiếp.',
      },
      {
        id: 'trader-business',
        title: 'Hồ sơ kinh doanh',
        description: 'Cập nhật tên đơn vị thu mua, địa chỉ liên hệ và ghi chú giao dịch cá nhân.',
        to: '/ho-so',
      },
    ],
  },
  [ROLE_CODES.CUSTOMER]: {
    heading: 'Khu vực Khách hàng',
    summary:
      'Khám phá nguồn tôm hùm Sông Cầu minh bạch, gửi yêu cầu mua trực tiếp tới hộ nuôi và theo dõi phản hồi.',
    modules: [
      {
        id: 'customer-explore',
        title: 'Nguồn cung đang mở',
        description: 'Xem thông tin loại tôm, quy cách, giá tham khảo và khu vực nuôi tại Sông Cầu.',
      },
      {
        id: 'customer-requests',
        title: 'Yêu cầu mua của tôi',
        description: 'Gửi yêu cầu mua lẻ trực tiếp cho hộ nuôi và theo dõi trạng thái phản hồi.',
        to: '/khach-hang/yeu-cau-mua',
      },
      {
        id: 'customer-account',
        title: 'Hồ sơ cá nhân',
        description: 'Quản lý họ tên và số điện thoại liên hệ phục vụ trao đổi mua bán.',
      },
    ],
  },
  [ROLE_CODES.ADMIN]: {
    heading: 'Khu vực Quản trị',
    summary:
      'Xét duyệt xác minh hộ nuôi, kiểm duyệt tin đăng nguồn cung, quản lý tài khoản, danh mục và giám sát giao dịch toàn hệ thống.',
    modules: [
      {
        id: 'admin-verification',
        title: 'Duyệt hồ sơ xác minh',
        description: 'Xem tài liệu xác minh riêng tư, phê duyệt hoặc từ chối kèm lý do và ghi nhật ký.',
        to: '/admin/xac-minh',
      },
      {
        id: 'admin-moderation',
        title: 'Kiểm duyệt tin đăng',
        description: 'Duyệt, ẩn hoặc từ chối tin nguồn cung để chỉ tin hợp lệ được hiển thị công khai.',
        to: '/admin/kiem-duyet-tin',
      },
      {
        id: 'admin-users',
        title: 'Quản lý người dùng & danh mục',
        description: 'Tra cứu tài khoản, khóa/mở khóa và quản trị danh mục loại tôm, kích cỡ, khu vực.',
      },
      {
        id: 'admin-monitoring',
        title: 'Giám sát giao dịch & thống kê',
        description: 'Theo dõi trạng thái RFQ, đơn hàng và các chỉ số vận hành của nền tảng.',
        to: '/admin/giao-dich',
      },
    ],
  },
})
