import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { Menu, X } from 'lucide-react'
import wordmark from '../assets/brand/sc-lobster-wordmark.webp'
import { homepageContent } from '../content/homepageContent'

function SiteHeader() {
  const [isMenuOpen, setIsMenuOpen] = useState(false)
  const menuToggleRef = useRef(null)
  const { header } = homepageContent
  const closeMenu = () => setIsMenuOpen(false)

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
    <header className="site-header">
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
            {header.links.map((item) => item.href ? (
              <a className="site-nav__link" href={item.href} key={item.label} onClick={closeMenu}>
                {item.label}
              </a>
            ) : (
              <span className="site-nav__plain" key={item.label}>{item.label}</span>
            ))}
          </nav>

          <div className="site-header__actions">
            <a className="button button--small button--outline" href="#nguon-cung" onClick={closeMenu}>
              {header.discoverLabel}
            </a>
            <Link className="button button--small button--outline" to="/dang-nhap" onClick={closeMenu}>
              {header.loginLabel}
            </Link>
            <Link className="button button--small" to="/dang-ky" onClick={closeMenu}>
              {header.registerLabel}
            </Link>
          </div>
        </div>
      </div>
    </header>
  )
}

export default SiteHeader
