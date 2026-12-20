import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  ChevronRight,
  Compass,
  FileSpreadsheet,
  LayoutDashboard,
  Menu,
  PackageCheck,
  UserRound,
  X,
} from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import '../../farm/farm.css'

export const TRADER_SIDEBAR_ITEMS = Object.freeze([
  { id: 'overview', label: 'Tổng quan', to: '/thuong-lai', icon: 'dashboard', upcoming: false },
  { id: 'discover', label: 'Khám phá nguồn cung', to: '/nguon-cung', icon: 'compass', upcoming: false },
  { id: 'rfqs', label: 'Yêu cầu báo giá (RFQ)', to: '/thuong-lai/rfq', icon: 'rfq', upcoming: false },
  { id: 'orders', label: 'Đơn hàng & đối soát', to: '/thuong-lai/don-hang', icon: 'orders', upcoming: false },
  { id: 'profile', label: 'Hồ sơ cá nhân', to: '/ho-so', icon: 'profile', upcoming: false },
])

const SIDEBAR_ICONS = {
  dashboard: LayoutDashboard,
  compass: Compass,
  rfq: FileSpreadsheet,
  orders: PackageCheck,
  profile: UserRound,
}

function TraderNavItems({ activeId, onNavigate }) {
  return (
    <ul className="farm-nav-list">
      {TRADER_SIDEBAR_ITEMS.map((item) => {
        const IconComponent = SIDEBAR_ICONS[item.icon] || LayoutDashboard
        const isActive = item.id === activeId

        if (item.upcoming || !item.to) {
          return (
            <li key={item.id}>
              <div className="farm-nav-item farm-nav-item--upcoming">
                <span className="farm-nav-item__main">
                  <IconComponent size={18} aria-hidden="true" focusable="false" />
                  <span>{item.label}</span>
                </span>
                <span className="farm-nav-tag">Sắp mở</span>
              </div>
            </li>
          )
        }

        return (
          <li key={item.id}>
            <Link
              to={item.to}
              className={`farm-nav-item${isActive ? ' farm-nav-item--active' : ''}`}
              aria-current={isActive ? 'page' : undefined}
              onClick={onNavigate}
            >
              <span className="farm-nav-item__main">
                <IconComponent size={18} aria-hidden="true" focusable="false" />
                <span>{item.label}</span>
              </span>
            </Link>
          </li>
        )
      })}
    </ul>
  )
}

/**
 * Khung Workspace Thương lái (Sidebar Desktop 240px + Mobile Drawer bàn phím).
 * Không tạo thẻ <main> lồng nhau vì SiteLayout đã bao bọc <main id="main-content">.
 */
export function TraderWorkspaceLayout({
  activeNavId,
  pageTitle,
  pageSubtitle,
  breadcrumbLabel,
  headerAction = null,
  children,
}) {
  const [isDrawerOpen, setIsDrawerOpen] = useState(false)
  const drawerRef = useRef(null)
  const closeRef = useRef(null)

  const closeDrawer = () => {
    setIsDrawerOpen(false)
  }

  useDialogFocusTrap({
    isOpen: isDrawerOpen,
    containerRef: drawerRef,
    initialFocusRef: closeRef,
    onClose: closeDrawer,
  })

  return (
    <section className="farm-workspace page-container" aria-labelledby="trader-page-heading">
      <div className="farm-workspace__shell">
        <aside className="farm-sidebar" aria-label="Thanh bên thương lái">
          <p className="farm-sidebar__title">Khu vực thương lái</p>
          <nav aria-label="Điều hướng thương lái">
            <TraderNavItems activeId={activeNavId} />
          </nav>
        </aside>

        <div className="flex-1 min-w-0">
          <div className="farm-mobile-bar">
            <nav aria-label="Đường dẫn trang">
              <ol className="farm-breadcrumb">
                <li>
                  <Link to="/thuong-lai">Khu vực thương lái</Link>
                </li>
                <li aria-hidden="true">
                  <ChevronRight size={14} focusable="false" />
                </li>
                <li className="farm-breadcrumb__current" aria-current="page">
                  {breadcrumbLabel}
                </li>
              </ol>
            </nav>

            <button
              type="button"
              className="farm-btn farm-btn--secondary farm-btn--compact farm-mobile-bar__trigger"
              aria-expanded={isDrawerOpen}
              aria-controls="trader-mobile-drawer"
              onClick={() => setIsDrawerOpen(true)}
            >
              <Menu size={18} aria-hidden="true" focusable="false" />
              <span>Danh mục thương lái</span>
            </button>
          </div>

          <header className="farm-page-header">
            <div>
              <h1 id="trader-page-heading" className="farm-page-header__title">
                {pageTitle}
              </h1>
              <p className="farm-page-header__subtitle">{pageSubtitle}</p>
            </div>
            {headerAction ? <div>{headerAction}</div> : null}
          </header>

          {children}
        </div>
      </div>

      {isDrawerOpen ? (
        <div
          className="farm-drawer-backdrop"
          role="presentation"
          onClick={(event) => {
            if (event.target === event.currentTarget) {
              closeDrawer()
            }
          }}
        >
          <div
            ref={drawerRef}
            id="trader-mobile-drawer"
            className="farm-drawer"
            role="dialog"
            aria-modal="true"
            aria-label="Danh mục thương lái"
            tabIndex={-1}
          >
            <div className="farm-drawer__header">
              <p className="farm-drawer__title">Danh mục thương lái</p>
              <button
                ref={closeRef}
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng danh mục"
                onClick={closeDrawer}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <nav aria-label="Điều hướng thương lái di động">
              <TraderNavItems activeId={activeNavId} onNavigate={() => setIsDrawerOpen(false)} />
            </nav>
          </div>
        </div>
      ) : null}
    </section>
  )
}
