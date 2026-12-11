import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  Anchor,
  ChevronRight,
  LayoutDashboard,
  Menu,
  Package,
  ShieldCheck,
  Waves,
  X,
} from 'lucide-react'
import { FARMER_SIDEBAR_ITEMS } from '../constants/farmConstants'
import '../farm.css'

const SIDEBAR_ICONS = {
  dashboard: LayoutDashboard,
  anchor: Anchor,
  waves: Waves,
  shield: ShieldCheck,
  package: Package,
}

/**
 * Danh sách mục điều hướng hộ nuôi dùng chung cho Sidebar Desktop và Drawer Mobile.
 * @param {{ activeId: string, onNavigate?: () => void }} props
 */
function FarmerNavItems({ activeId, onNavigate }) {
  return (
    <ul className="farm-nav-list">
      {FARMER_SIDEBAR_ITEMS.map((item) => {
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
 * Khung Workspace Hộ nuôi (Sidebar Desktop 240px + Mobile Drawer + Breadcrumb + Header trang).
 * Không tạo thẻ <main> lồng nhau vì SiteLayout đã bao bọc <main id="main-content">.
 * @param {{ activeNavId: string, pageTitle: string, pageSubtitle: string, breadcrumbLabel: string, headerAction?: import('react').ReactNode, children: import('react').ReactNode }} props
 */
export function FarmerWorkspaceLayout({
  activeNavId,
  pageTitle,
  pageSubtitle,
  breadcrumbLabel,
  headerAction = null,
  children,
}) {
  const [isDrawerOpen, setIsDrawerOpen] = useState(false)
  const triggerRef = useRef(null)
  const closeRef = useRef(null)

  useEffect(() => {
    if (!isDrawerOpen) {
      return undefined
    }

    closeRef.current?.focus()

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setIsDrawerOpen(false)
        triggerRef.current?.focus()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [isDrawerOpen])

  const closeDrawer = () => {
    setIsDrawerOpen(false)
    triggerRef.current?.focus()
  }

  return (
    <section className="farm-workspace page-container" aria-labelledby="farmer-page-heading">
      <div className="farm-workspace__shell">
        <aside className="farm-sidebar" aria-label="Thanh bên hộ nuôi">
          <p className="farm-sidebar__title">Khu vực hộ nuôi</p>
          <nav aria-label="Điều hướng hộ nuôi">
            <FarmerNavItems activeId={activeNavId} />
          </nav>
        </aside>

        <div className="flex-1 min-w-0">
          <div className="farm-mobile-bar">
            <nav aria-label="Đường dẫn trang">
              <ol className="farm-breadcrumb">
                <li>
                  <Link to="/ho-nuoi">Khu vực hộ nuôi</Link>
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
              ref={triggerRef}
              type="button"
              className="farm-btn farm-btn--secondary farm-btn--compact farm-mobile-bar__trigger"
              aria-expanded={isDrawerOpen}
              aria-controls="farmer-mobile-drawer"
              onClick={() => setIsDrawerOpen(true)}
            >
              <Menu size={18} aria-hidden="true" focusable="false" />
              <span>Danh mục hộ nuôi</span>
            </button>
          </div>

          <header className="farm-page-header">
            <div>
              <h1 id="farmer-page-heading" className="farm-page-header__title">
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
            id="farmer-mobile-drawer"
            className="farm-drawer"
            role="dialog"
            aria-modal="true"
            aria-label="Danh mục hộ nuôi"
          >
            <div className="farm-drawer__header">
              <p className="farm-drawer__title">Danh mục hộ nuôi</p>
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
            <nav aria-label="Điều hướng hộ nuôi di động">
              <FarmerNavItems activeId={activeNavId} onNavigate={() => setIsDrawerOpen(false)} />
            </nav>
          </div>
        </div>
      ) : null}
    </section>
  )
}
