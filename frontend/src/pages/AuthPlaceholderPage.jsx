import { Link } from 'react-router-dom'

function AuthPlaceholderPage({ mode }) {
  const isRegister = mode === 'register'
  const heading = isRegister ? 'Đăng ký tài khoản' : 'Đăng nhập'

  return (
    <section className="placeholder-page" aria-labelledby="placeholder-title">
      <h1 id="placeholder-title">{heading}</h1>
      <p>
        Chức năng {isRegister ? 'đăng ký' : 'đăng nhập'} chưa khả dụng trong bản xem trước.
        Phần kết nối tài khoản sẽ được bổ sung sau.
      </p>
      <Link className="button" to="/">Quay lại trang chủ</Link>
    </section>
  )
}

export default AuthPlaceholderPage
