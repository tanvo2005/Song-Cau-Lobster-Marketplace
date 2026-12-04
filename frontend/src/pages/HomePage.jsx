import { Link } from 'react-router-dom'

const participants = [
  {
    name: 'Hộ nuôi',
    description: 'Giới thiệu hộ nuôi, bè nuôi và nguồn cung tôm hùm.',
  },
  {
    name: 'Thương lái và người mua sỉ',
    description: 'Tìm nguồn hàng theo loại tôm, kích cỡ, số lượng và khu vực.',
  },
  {
    name: 'Khách hàng cá nhân',
    description: 'Tìm hiểu thông tin và gửi yêu cầu mua tôm hùm địa phương.',
  },
]

const tradeSteps = [
  {
    title: 'Nguồn cung',
    description: 'Hộ nuôi chia sẻ thông tin về bè nuôi và tôm sẵn sàng giao dịch.',
  },
  {
    title: 'Yêu cầu báo giá',
    description: 'Người mua tìm nguồn phù hợp và gửi yêu cầu tới hộ nuôi.',
  },
  {
    title: 'Thương lượng',
    description: 'Hai bên trao đổi điều kiện, thống nhất giá và xác nhận đơn hàng.',
  },
  {
    title: 'Giao nhận và đối soát',
    description: 'Ghi nhận khối lượng thực tế và giá trị giao dịch sau giao nhận.',
  },
]

function HomePage() {
  return (
    <div className="home-page">
      <section className="home-board" aria-labelledby="home-title">
        <div className="home-board__heading">
          <h1 id="home-title">
            Tôm hùm Sông Cầu,
            <span> kết nối đúng người mua.</span>
          </h1>
          <p className="home-board__intro">
            SC-Lobster hướng tới kết nối hộ nuôi với thương lái và khách hàng cá nhân
            trong một marketplace dành riêng cho tôm hùm địa phương.
          </p>
          <div className="home-board__actions">
            <a className="button" href="#cach-hoat-dong">Tìm hiểu cách hoạt động</a>
            <Link className="text-link" to="/dang-ky">Đăng ký tham gia</Link>
          </div>
          <p className="home-board__location">Sông Cầu · Phú Yên</p>
        </div>

        <div className="home-board__roles">
          <h2 id="vai-tro">Một điểm gặp cho các bên trong giao dịch</h2>
          <ul className="participant-list">
            {participants.map((participant, index) => (
              <li className={`participant-row participant-row--${index + 1}`} key={participant.name}>
                <h3>{participant.name}</h3>
                <p>{participant.description}</p>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section className="trade-section" id="cach-hoat-dong" aria-labelledby="trade-title">
        <div className="section-heading">
          <h2 id="trade-title">Từ nguồn nuôi đến cuộc giao dịch</h2>
          <p>
            Các bên có thể trao đổi yêu cầu, thương lượng điều kiện và xác nhận đơn hàng
            theo nhu cầu thực tế.
          </p>
        </div>
        <ol className="trade-steps">
          {tradeSteps.map((step) => (
            <li className="trade-step" key={step.title}>
              <h3>{step.title}</h3>
              <p>{step.description}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="settlement-section" aria-labelledby="settlement-title">
        <div className="settlement-section__copy">
          <h2 id="settlement-title">Rõ ràng về giá và thanh toán</h2>
          <p>
            Giá trên thông tin nguồn cung chỉ mang tính tham khảo. Giá cuối cùng do
            người mua và hộ nuôi thương lượng; việc thanh toán diễn ra trực tiếp giữa
            hai bên, ngoài nền tảng.
          </p>
        </div>
        <p className="settlement-section__stamp">Thông tin thật<br />Thỏa thuận trực tiếp</p>
      </section>

      <section className="closing-section" aria-labelledby="closing-title">
        <h2 id="closing-title">Bắt đầu từ một cuộc kết nối.</h2>
        <p>Tìm hiểu các vai trò và cách marketplace hỗ trợ giao dịch tôm hùm tại Sông Cầu.</p>
        <Link className="button button--light" to="/dang-ky">Tạo tài khoản</Link>
      </section>
    </div>
  )
}

export default HomePage
