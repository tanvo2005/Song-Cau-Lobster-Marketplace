import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { LoadingState } from '../../../components/feedback'
import { useAuth } from '../hooks/useAuth'

/**
 * Route bảo vệ theo trạng thái đăng nhập và danh sách vai trò cho phép (client-side UX).
 * Quyền thực thi thật luôn do server kiểm tra ở từng API.
 * @param {{ allowedRoles?: string[] }} props
 */
export function ProtectedRoute({ allowedRoles = [] }) {
  const location = useLocation()
  const { isAuthenticated, isLoading, user } = useAuth()

  if (isLoading) {
    return (
      <section className="status-page page-container" aria-label="Đang kiểm tra quyền truy cập">
        <LoadingState message="Đang kiểm tra quyền truy cập..." />
      </section>
    )
  }

  if (!isAuthenticated) {
    return <Navigate to="/dang-nhap" replace state={{ from: location.pathname }} />
  }

  const currentRole = user?.role?.code
  if (allowedRoles.length > 0 && (!currentRole || !allowedRoles.includes(currentRole))) {
    return <Navigate to="/khong-co-quyen" replace />
  }

  return <Outlet />
}
