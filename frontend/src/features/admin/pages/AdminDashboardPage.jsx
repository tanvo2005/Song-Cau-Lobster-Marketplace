import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { RefreshCw } from 'lucide-react'
import { fetchAdminStats } from '../api/adminApi'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'
import { formatAdminVnd } from '../constants/adminConstants'

export function AdminDashboardPage() {
  const [stats, setStats] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const loadStats = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const data = await fetchAdminStats()
      setStats(data)
    } catch (err) {
      setError(err?.message || 'Không thể tải chỉ số vận hành hệ thống.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadStats()
  }, [loadStats])

  return (
    <AdminWorkspaceLayout
      activeNavId="dashboard"
      pageTitle="Tổng quan quản trị"
      pageSubtitle="Chỉ số vận hành thực tế từ cơ sở dữ liệu nền tảng SC-Lobster."
      breadcrumbLabel="Tổng quan"
      headerAction={
        <Link className="farm-btn farm-btn--primary" to="/admin/xac-minh">
          Mở hàng đợi xác minh
        </Link>
      }
    >
      <div className="farm-stack">
        {loading ? (
          <div className="farm-card" role="status">
            <p className="farm-card__desc">Đang tải số liệu thống kê thực tế...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button type="button" className="farm-btn farm-btn--secondary" onClick={loadStats}>
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : stats ? (
          <>
            <div className="admin-kv-grid">
              <article className="farm-card farm-stack">
                <p className="farm-table__sub">Tổng người dùng</p>
                <p className="farm-page-header__title tabular-nums">{stats.users?.total ?? 0}</p>
                <p className="farm-table__sub">
                  Hộ nuôi: {stats.users?.by_role?.FARMER ?? 0} · Thương lái: {stats.users?.by_role?.TRADER ?? 0} · Khách lẻ: {stats.users?.by_role?.CUSTOMER ?? 0} · Bị khóa: {stats.users?.locked ?? 0}
                </p>
                <Link className="farm-btn farm-btn--secondary farm-btn--sm" to="/admin/nguoi-dung">
                  Quản lý người dùng
                </Link>
              </article>

              <article className="farm-card farm-stack">
                <p className="farm-table__sub">Tin nguồn cung đang mở</p>
                <p className="farm-page-header__title tabular-nums">{stats.supply_listings?.open ?? 0}</p>
                <p className="farm-table__sub">
                  Chờ duyệt: {stats.supply_listings?.pending_review ?? 0} · Tạm hết: {stats.supply_listings?.sold_out ?? 0} · Tổng: {stats.supply_listings?.total ?? 0}
                </p>
                <Link className="farm-btn farm-btn--secondary farm-btn--sm" to="/admin/kiem-duyet-tin">
                  Kiểm duyệt tin đăng
                </Link>
              </article>

              <article className="farm-card farm-stack">
                <p className="farm-table__sub">Yêu cầu báo giá (RFQ)</p>
                <p className="farm-page-header__title tabular-nums">{stats.rfqs?.total ?? 0}</p>
                <p className="farm-table__sub">
                  Đang thương lượng: {stats.rfqs?.active ?? 0} · Đã chốt thỏa thuận: {stats.rfqs?.accepted ?? 0}
                </p>
                <Link className="farm-btn farm-btn--secondary farm-btn--sm" to="/admin/giao-dich">
                  Giám sát giao dịch
                </Link>
              </article>

              <article className="farm-card farm-stack">
                <p className="farm-table__sub">Đơn hàng B2B</p>
                <p className="farm-page-header__title tabular-nums">{stats.orders?.total ?? 0}</p>
                <p className="farm-table__sub">
                  Đang xử lý: {stats.orders?.active ?? 0} · Hoàn tất: {stats.orders?.completed ?? 0} · Đã hủy: {stats.orders?.cancelled ?? 0}
                </p>
                <p className="farm-table__sub tabular-nums">
                  Thanh toán ngoại tuyến đã xác nhận: <strong>{formatAdminVnd(stats.orders?.total_confirmed_payment_vnd ?? 0)}</strong>
                </p>
              </article>
            </div>

            <div className="admin-kv-grid">
              <article className="farm-card farm-stack">
                <h2 className="farm-card__title">Hộ nuôi & Xác minh</h2>
                <p className="farm-card__desc tabular-nums">
                  Tổng hộ nuôi: <strong>{stats.farms?.total ?? 0}</strong> · Đã xác minh: <strong>{stats.farms?.verified ?? 0}</strong> · Hồ sơ chờ duyệt: <strong>{stats.farms?.pending_requests ?? 0}</strong>
                </p>
                <div>
                  <Link className="farm-btn farm-btn--secondary farm-btn--sm" to="/admin/xac-minh">
                    Duyệt hồ sơ xác minh
                  </Link>
                </div>
              </article>

              <article className="farm-card farm-stack">
                <h2 className="farm-card__title">Yêu cầu mua hàng B2C & Danh mục</h2>
                <p className="farm-card__desc tabular-nums">
                  Tổng yêu cầu mua B2C: <strong>{stats.purchase_requests?.total ?? 0}</strong> · Mới gửi: <strong>{stats.purchase_requests?.new ?? 0}</strong>
                </p>
                <div>
                  <Link className="farm-btn farm-btn--secondary farm-btn--sm" to="/admin/danh-muc">
                    Quản lý danh mục
                  </Link>
                </div>
              </article>
            </div>
          </>
        ) : null}
      </div>
    </AdminWorkspaceLayout>
  )
}
