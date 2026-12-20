import { useEffect } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import SiteFooter from './SiteFooter'
import SiteHeader from './SiteHeader'

const pageTitles = {
  '/': 'SC-Lobster | Marketplace tôm hùm Sông Cầu',
  '/nguon-cung': 'Khám phá nguồn cung | SC-Lobster',
  '/ban-do': 'Bản đồ vùng nuôi | SC-Lobster',
  '/dang-nhap': 'Đăng nhập | SC-Lobster',
  '/dang-ky': 'Đăng ký | SC-Lobster',
  '/ho-nuoi': 'Khu vực Hộ nuôi | SC-Lobster',
  '/ho-nuoi/ho-so-ho-nuoi': 'Hồ sơ hộ nuôi | SC-Lobster',
  '/ho-nuoi/be-nuoi': 'Quản lý bè nuôi | SC-Lobster',
  '/ho-nuoi/xac-minh': 'Xác minh hộ nuôi | SC-Lobster',
  '/ho-nuoi/nguon-cung': 'Tin đăng nguồn cung | SC-Lobster',
  '/ho-nuoi/nguon-cung/tao-moi': 'Tạo tin nguồn cung | SC-Lobster',
  '/ho-nuoi/rfq': 'Hộp yêu cầu báo giá (RFQ) | SC-Lobster',
  '/ho-nuoi/don-hang': 'Quản lý đơn hàng | SC-Lobster',
  '/ho-nuoi/yeu-cau-mua': 'Yêu cầu mua hàng B2C | SC-Lobster',
  '/thuong-lai': 'Khu vực Thương lái | SC-Lobster',
  '/thuong-lai/rfq': 'Yêu cầu báo giá (RFQ) | SC-Lobster',
  '/thuong-lai/don-hang': 'Quản lý đơn hàng | SC-Lobster',
  '/khach-hang': 'Khu vực Khách hàng | SC-Lobster',
  '/khach-hang/yeu-cau-mua': 'Yêu cầu mua của tôi | SC-Lobster',
  '/quan-tri': 'Khu vực Quản trị | SC-Lobster',
  '/admin': 'Tổng quan quản trị | SC-Lobster',
  '/admin/xac-minh': 'Duyệt hồ sơ xác minh | SC-Lobster',
  '/admin/kiem-duyet-tin': 'Kiểm duyệt tin đăng | SC-Lobster',
  '/admin/nguoi-dung': 'Quản lý người dùng | SC-Lobster',
  '/admin/danh-muc': 'Quản lý danh mục | SC-Lobster',
  '/admin/giao-dich': 'Giám sát giao dịch | SC-Lobster',
  '/ho-so': 'Hồ sơ cá nhân | SC-Lobster',
  '/thong-bao': 'Thông báo | SC-Lobster',
  '/khong-co-quyen': 'Không có quyền truy cập | SC-Lobster',
}

function SiteLayout() {
  const { pathname } = useLocation()

  useEffect(() => {
    if (pageTitles[pathname]) {
      document.title = pageTitles[pathname]
    } else if (/^\/nguon-cung\/[^/]+$/.test(pathname)) {
      document.title = 'Chi tiết nguồn cung | SC-Lobster'
    } else if (/^\/ho-nuoi\/nguon-cung\/[^/]+\/chinh-sua$/.test(pathname)) {
      document.title = 'Chỉnh sửa tin nguồn cung | SC-Lobster'
    } else if (/^\/(thuong-lai|ho-nuoi)\/rfq\/[^/]+$/.test(pathname)) {
      document.title = 'Chi tiết thương lượng RFQ | SC-Lobster'
    } else if (/^\/(thuong-lai|ho-nuoi)\/don-hang\/[^/]+$/.test(pathname)) {
      document.title = 'Chi tiết đơn hàng | SC-Lobster'
    } else {
      document.title = 'Không tìm thấy trang | SC-Lobster'
    }
  }, [pathname])

  return (
    <div className="site-shell">
      <a className="skip-link" href="#main-content">Bỏ qua điều hướng</a>
      <SiteHeader />
      <main id="main-content">
        <Outlet />
      </main>
      <SiteFooter />
    </div>
  )
}

export default SiteLayout
