import { Link, useLocation } from 'react-router-dom'
import wordmark from '../assets/brand/sc-lobster-wordmark.webp'
import { homepageContent } from '../content/homepageContent'

function SiteFooter() {
  const { footer } = homepageContent
  const { pathname } = useLocation()

  if (pathname !== '/') {
    return (
      <footer className="site-footer site-footer--simple">
        <div className="page-container site-footer__simple-inner">
          <p className="site-footer__simple-brand">SC-Lobster</p>
          <p>Marketplace tôm hùm Sông Cầu, Phú Yên.</p>
          <p>Thanh toán được thỏa thuận trực tiếp giữa các bên.</p>
        </div>
      </footer>
    )
  }

  return (
    <footer className="site-footer">
      <div className="page-container">
        <div className="site-footer__grid">
          <div className="site-footer__brand">
            <Link className="site-footer__logo" to="/" aria-label={footer.logoAlt}>
              <img src={wordmark} alt="" width="1642" height="683" />
            </Link>
            <h2>{footer.brandHeading}</h2>
            <p>{footer.brandDescription}</p>
          </div>

          <nav className="site-footer__column" aria-label={footer.exploreHeading}>
            <h2>{footer.exploreHeading}</h2>
            <ul>
              {footer.exploreLinks.map((item) => (
                <li key={item.label}>
                  {item.href ? (
                    item.href.startsWith('/') ? (
                      <Link to={item.href}>{item.label}</Link>
                    ) : (
                      <a href={item.href}>{item.label}</a>
                    )
                  ) : (
                    <span>{item.label}</span>
                  )}
                </li>
              ))}
            </ul>
          </nav>

          <div className="site-footer__column">
            <h2>{footer.supportHeading}</h2>
            <ul>
              {footer.supportLinks.map((label) => (
                <li key={label}><span>{label}</span></li>
              ))}
            </ul>
          </div>

          <div className="site-footer__column">
            <h2>{footer.contactHeading}</h2>
            <ul>
              {footer.contactLines.map((line) => (
                <li key={line}><span>{line}</span></li>
              ))}
            </ul>
          </div>
        </div>

        <div className="site-footer__bottom">
          <p>{footer.copyright}</p>
          <p>{footer.note}</p>
        </div>
      </div>
    </footer>
  )
}

export default SiteFooter
