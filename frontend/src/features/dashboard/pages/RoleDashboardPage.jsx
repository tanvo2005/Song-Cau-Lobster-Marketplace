import { Link } from 'react-router-dom'
import { DASHBOARD_CONFIG } from '../dashboardConfig'
import { useAuth } from '../../auth'

/**
 * Khung trang chính giữ chỗ cho từng vai trò trong Lát 6B-4.
 * @param {{ roleCode: string }} props
 */
export function RoleDashboardPage({ roleCode }) {
  const { user, forbiddenMessage, clearForbiddenMessage } = useAuth()
  const config = DASHBOARD_CONFIG[roleCode]

  if (!config) {
    return null
  }

  return (
    <section className="dashboard-page page-container" aria-labelledby="dashboard-heading">
      <header className="dashboard-header">
        <div>
          <p className="dashboard-header__role">{user?.role?.name || config.heading}</p>
          <h1 id="dashboard-heading">{config.heading}</h1>
          <p className="dashboard-header__greeting">
            Xin chào <strong>{user?.full_name || 'bạn'}</strong>. {config.summary}
          </p>
        </div>
      </header>

      {forbiddenMessage ? (
        <div className="dashboard-alert" role="alert">
          <p>{forbiddenMessage}</p>
          <button
            className="button button--small button--outline"
            type="button"
            onClick={clearForbiddenMessage}
          >
            Đóng thông báo
          </button>
        </div>
      ) : null}

      <div className="dashboard-section">
        <h2>Các chức năng chính</h2>
        <ul className="dashboard-grid">
          {config.modules.map((item) => (
            <li
              className={`dashboard-module${item.to ? ' dashboard-module--interactive' : ''}`}
              key={item.id}
            >
              {item.to ? (
                <Link className="dashboard-module__link" to={item.to}>
                  <div className="dashboard-module__top">
                    <h3>{item.title}</h3>
                    <span className="dashboard-badge dashboard-badge--active">Mở ngay</span>
                  </div>
                  <p>{item.description}</p>
                </Link>
              ) : (
                <>
                  <div className="dashboard-module__top">
                    <h3>{item.title}</h3>
                    <span className="dashboard-badge">Sắp ra mắt</span>
                  </div>
                  <p>{item.description}</p>
                </>
              )}
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}
