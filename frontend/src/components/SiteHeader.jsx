import { useEffect, useRef, useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { Menu, X } from 'lucide-react'
import wordmark from '../assets/brand/sc-lobster-wordmark.webp'
import { getRoleHomePath } from '../constants/auth'
import { homepageContent } from '../content/homepageContent'
import { useAuth } from '../features/auth'
import { NotificationBell } from '../features/notifications'

function SiteHeader() {
  const [isMenuOpen, setIsMenuOpen] = useState(false)
  const [isLoggingOut, setIsLoggingOut] = useState(false)
  const menuToggleRef = useRef(null)
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const isHomePage = pathname === '/'
  const { isAuthenticated, isLoading, user, logout } = useAuth()
  const isLoggedIn = isAuthenticated && Boolean(user)
  const workspacePath = getRoleHomePath(user?.role?.code)
  const { header } = homepageContent
  const closeMenu = () => setIsMenuOpen(false)

  const handleLogout = async () => {
    if (isLoggingOut) {
      return
    }

    setIsLoggingOut(true)
    try {
      await logout()
      closeMenu()
      navigate('/', { replace: true })
    } finally {
      setIsLoggingOut(false)
    }
  }

  useEffect(() => {
    if (!isMenuOpen) {
      return undefined
    }

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setIsMenuOpen(false)
        menuToggleRef.current?.focus()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [isMenuOpen])

  return (
    <header className={`site-header${isLoggedIn ? ' site-header--authenticated' : ''}`}>
      <div className="site-header__inner page-container">
        <Link className="site-brand" to="/" aria-label={header.brandLabel} onClick={closeMenu}>
          <img src={wordmark} alt={header.logoAlt} width="1642" height="683" />
        </Link>

        <button
          ref={menuToggleRef}
          className="site-menu-toggle"
          type="button"
          aria-label={isMenuOpen ? header.closeMenuLabel : header.openMenuLabel}
          aria-expanded={isMenuOpen}
          aria-controls="site-menu"
          onClick={() => setIsMenuOpen((isOpen) => !isOpen)}
        >
          {isMenuOpen ? (
            <X aria-hidden="true" focusable="false" />
          ) : (
            <Menu aria-hidden="true" focusable="false" />
          )}
        </button>

        <div
          className={`site-header__menu${isMenuOpen ? ' site-header__menu--open' : ''}`}
          id="site-menu"
        >
          <nav className="site-nav" aria-label={header.navigationLabel}>
            {header.links.map((item) => {
              if (!item.href) {
                return <span className="site-nav__plain" key={item.label}>{item.label}</span>
              }

              if (item.href.startsWith('/')) {
                return (
                  <Link
                    className="site-nav__link"
                    to={item.href}
                    aria-current={pathname === item.href ? 'page' : undefined}
                    key={item.label}
                    onClick={closeMenu}
                  >
                    {item.label}
                  </Link>
                )
              }

              return isHomePage ? (
                <a className="site-nav__link" href={item.href} key={item.label} onClick={closeMenu}>
                  {item.label}
                </a>
              ) : (
                <Link className="site-nav__link" to={`/${item.href}`} key={item.label} onClick={closeMenu}>
                  {item.label}
                </Link>
              )
            })}
          </nav>

          <div className="site-header__actions">
            {!isLoggedIn ? (
              <Link
                className="button button--small button--outline"
                to="/nguon-cung"
                aria-current={pathname === '/nguon-cung' ? 'page' : undefined}
                onClick={closeMenu}
              >
                {header.discoverLabel}
              </Link>
            ) : null}
            {isLoading ? (
              <span className="site-header__status" role="status">
                Đang kiểm tra...
              </span>
            ) : isLoggedIn ? (
              <>
                <NotificationBell onNavigate={closeMenu} />
                <div className="site-header__user">
                  <span className="site-header__user-name" title={user.full_name}>
                    {user.full_name}
                  </span>
                  {user.role?.name ? (
                    <span className="site-header__user-role">{user.role.name}</span>
                  ) : null}
                </div>
                {workspacePath !== '/' ? (
                  <Link
                    className={`button button--small site-header__primary-action${pathname === workspacePath ? ' button--current-primary' : ''}`}
                    to={workspacePath}
                    aria-current={pathname === workspacePath ? 'page' : undefined}
                    onClick={closeMenu}
                  >
                    Khu vực làm việc
                  </Link>
                ) : null}
                <Link
                  className={`button button--small button--outline${pathname === '/ho-so' ? ' button--current' : ''}`}
                  to="/ho-so"
                  aria-current={pathname === '/ho-so' ? 'page' : undefined}
                  onClick={closeMenu}
                >
                  Hồ sơ cá nhân
                </Link>
                <button
                  className="button button--small button--outline"
                  type="button"
                  disabled={isLoggingOut}
                  onClick={handleLogout}
                >
                  {isLoggingOut ? 'Đang đăng xuất...' : 'Đăng xuất'}
                </button>
              </>
            ) : (
              <>
                <Link
                  className={`button button--small button--outline${pathname === '/dang-nhap' ? ' button--current' : ''}`}
                  to="/dang-nhap"
                  aria-current={pathname === '/dang-nhap' ? 'page' : undefined}
                  onClick={closeMenu}
                >
                  {header.loginLabel}
                </Link>
                <Link
                  className="button button--small"
                  to="/dang-ky"
                  aria-current={pathname === '/dang-ky' ? 'page' : undefined}
                  onClick={closeMenu}
                >
                  {header.registerLabel}
                </Link>
              </>
            )}
          </div>
        </div>
      </div>
    </header>
  )
}

export default SiteHeader
