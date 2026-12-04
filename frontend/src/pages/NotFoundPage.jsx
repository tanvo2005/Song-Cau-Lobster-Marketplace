import { Link } from 'react-router-dom'

function NotFoundPage() {
  return (
    <section className="placeholder-page" aria-labelledby="not-found-title">
      <h1 id="not-found-title">Không tìm thấy trang</h1>
      <p>Địa chỉ này không có nội dung. Bạn có thể quay lại trang chủ.</p>
      <Link className="button" to="/">Về trang chủ</Link>
    </section>
  )
}

export default NotFoundPage
