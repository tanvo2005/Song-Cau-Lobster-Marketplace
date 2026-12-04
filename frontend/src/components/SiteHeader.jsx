import { Link } from 'react-router-dom'
import wordmark from '../assets/brand/sc-lobster-wordmark.png'

function SiteHeader() {
  return (
    <header className="site-header">
      <div className="site-header__inner">
        <Link className="site-brand" to="/" aria-label="SC-Lobster, về trang chủ">
          <img src={wordmark} alt="SC-Lobster" />
        </Link>

        <nav className="site-nav" aria-label="Điều hướng chính">
          <a href="/#cach-hoat-dong">Cách hoạt động</a>
          <a href="/#vai-tro">Dành cho ai</a>
        </nav>

        <div className="site-header__actions">
          <Link className="text-link" to="/dang-nhap">Đăng nhập</Link>
          <Link className="button button--small" to="/dang-ky">Đăng ký</Link>
        </div>
      </div>
    </header>
  )
}

export default SiteHeader
