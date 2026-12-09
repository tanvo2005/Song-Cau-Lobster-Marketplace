import { ShieldAlert } from 'lucide-react'
import { Link } from 'react-router-dom'
import { getRoleHomePath } from '../constants/auth'
import { useAuth } from '../features/auth'

/**
 * Trang thông báo lỗi 403 khi tài khoản không đủ quyền truy cập khu vực yêu cầu.
 */
function ForbiddenPage() {
  const { isAuthenticated, user } = useAuth()
  const roleHomePath = isAuthenticated ? getRoleHomePath(user?.role?.code) : '/'

  return (
    <section className="status-page page-container" aria-labelledby="forbidden-title">
      <div className="status-panel">
        <span className="status-panel__code">
          <ShieldAlert aria-hidden="true" focusable="false" />
          Lỗi 403
        </span>
        <h1 id="forbidden-title">Không có quyền truy cập</h1>
        <p className="status-panel__description">
          Tài khoản hiện tại không có quyền mở khu vực này. Nếu bạn cho rằng đây là nhầm lẫn, vui lòng kiểm tra lại vai trò tài khoản hoặc liên hệ quản trị viên.
        </p>
        {isAuthenticated && user?.role?.name ? (
          <p className="status-panel__meta">
            Vai trò hiện tại: <strong>{user.role.name}</strong>
          </p>
        ) : null}
        <div className="status-panel__actions">
          {isAuthenticated && roleHomePath !== '/' ? (
            <Link className="button" to={roleHomePath}>
              Về khu vực của bạn
            </Link>
          ) : null}
          <Link className={`button${isAuthenticated && roleHomePath !== '/' ? ' button--outline' : ''}`} to="/">
            Về trang chủ
          </Link>
        </div>
      </div>
    </section>
  )
}

export default ForbiddenPage
