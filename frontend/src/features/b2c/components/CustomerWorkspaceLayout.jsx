import { useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { ChevronRight, Compass, LayoutDashboard, Menu, ShoppingBag, User, X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { CUSTOMER_SIDEBAR_ITEMS } from '../constants/b2cConstants'
import '../../farm/farm.css'

const ICONS = {
  dashboard: LayoutDashboard,
  compass: Compass,
  shoppingBag: ShoppingBag,
  user: User,
}

function CustomerNavItems({ activeId, onNavigate }) {
  return (
    <ul className="farm-nav-list">
      {CUSTOMER_SIDEBAR_ITEMS.map((item) => {
        const IconComponent = ICONS[item.icon] || LayoutDashboard
        const isActive = item.id === activeId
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

export function CustomerWorkspaceLayout({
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

  const closeDrawer = () => setIsDrawerOpen(false)

  useDialogFocusTrap({
    isOpen: isDrawerOpen,
    containerRef: drawerRef,
    initialFocusRef: closeRef,
    onClose: closeDrawer,
  })

  return (
    <section className="farm-workspace" aria-label={pageTitle}>
      <div className="farm-workspace__inner page-container">
        <aside className="farm-sidebar" aria-label="Điều hướng khu vực khách hàng">
          <div className="farm-sidebar__card">
            <p className="farm-sidebar__title">Khu vực Khách hàng</p>
            <nav aria-label="Danh mục khách hàng">
              <CustomerNavItems activeId={activeNavId} />
            </nav>
          </div>
        </aside>

        <div className="farm-content">
          <div className="farm-mobile-bar">
            <button
              type="button"
              className="farm-mobile-trigger"
              aria-expanded={isDrawerOpen}
              aria-controls="customer-workspace-drawer"
              onClick={() => setIsDrawerOpen(true)}
            >
              <Menu size={18} aria-hidden="true" focusable="false" />
              <span>Danh mục khách hàng</span>
            </button>
          </div>

          <nav className="farm-breadcrumb" aria-label="Đường dẫn trang">
            <Link to="/khach-hang">Khu vực Khách hàng</Link>
            <ChevronRight size={14} aria-hidden="true" focusable="false" />
            <span aria-current="page">{breadcrumbLabel || pageTitle}</span>
          </nav>

          <header className="farm-page-header">
            <div className="farm-page-header__text">
              <h1 className="farm-page-header__title">{pageTitle}</h1>
              {pageSubtitle ? <p className="farm-page-header__subtitle">{pageSubtitle}</p> : null}
            </div>
            {headerAction ? <div className="farm-page-header__action">{headerAction}</div> : null}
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
            id="customer-workspace-drawer"
            className="farm-drawer"
            role="dialog"
            aria-modal="true"
            aria-label="Danh mục khu vực khách hàng"
          >
            <div className="farm-drawer__header">
              <p className="farm-sidebar__title">Khu vực Khách hàng</p>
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
            <nav aria-label="Danh mục khách hàng trên thiết bị nhỏ">
              <CustomerNavItems activeId={activeNavId} onNavigate={closeDrawer} />
            </nav>
          </div>
        </div>
      ) : null}
    </section>
  )
}
