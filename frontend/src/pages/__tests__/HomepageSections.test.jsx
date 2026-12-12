import { beforeEach, describe, expect, it } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import App from '../../App'

describe('public homepage sections', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/')
  })

  it('renders the designed sections, content, imagery, landmarks, and agreed destinations', () => {
    render(<App />)

    expect(screen.getByRole('main')).toBeInTheDocument()
    expect(screen.getByRole('contentinfo')).toBeInTheDocument()
    expect(screen.getByRole('region', { name: 'Một nhịp cầu từ biển xanh đến thị trường.' })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Người nuôi', level: 3 })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Thương lái', level: 3 })).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Khách hàng', level: 3 })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Cách chúng tôi kết nối' })).toHaveAttribute(
      'href',
      '#cach-hoat-dong',
    )

    expect(screen.getByRole('region', { name: 'Gặp gỡ tôm hùm Sông Cầu.' })).toBeInTheDocument()
    expect(screen.getByText('Từ biển đến sinh kế:')).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Tôm hùm xanh dưới nước.' })).toBeInTheDocument()

    expect(screen.getByRole('region', { name: 'Đến vì biển đẹp. Ở lại vì con người.' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Tiếp tục hành trình ẩm thực' })).toHaveAttribute(
      'href',
      '#am-thuc',
    )
    expect(screen.getByRole('region', { name: 'Chạm vào nhịp sống Sông Cầu.' })).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Người làm biển chuyển khay tôm tại khu vực lồng bè.' })).toBeInTheDocument()

    expect(screen.getByRole('region', { name: 'Mỗi món ngon, một lý do để nhớ.' })).toBeInTheDocument()
    expect(screen.getByRole('img', { name: 'Tô cháo tôm hùm nóng với rau thơm.' })).toBeInTheDocument()
    expect(screen.getByText('Và còn nhiều đặc sản miền biển khác đang chờ bạn khám phá.')).toBeInTheDocument()

    const process = screen.getByRole('region', { name: 'Kết nối đơn giản, trao đổi rõ ràng.' })
    expect(within(process).getAllByRole('listitem')).toHaveLength(3)
    expect(within(process).getByText('01')).toHaveAttribute('aria-hidden', 'true')
    expect(within(process).getByRole('link', { name: 'Gửi thông tin nguồn cung' })).toHaveAttribute(
      'href',
      '/dang-ky',
    )
    expect(within(process).getByRole('link', { name: 'Gửi yêu cầu báo giá' })).toHaveAttribute(
      'href',
      '/dang-ky',
    )

    expect(screen.getByRole('heading', { name: 'Bạn là hộ nuôi tôm hùm?' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Đăng ký trở thành hộ nuôi' })).toHaveAttribute(
      'href',
      '/dang-ky',
    )
    expect(screen.getByRole('link', { name: 'Nguồn cung tôm hùm' })).toHaveAttribute(
      'href',
      '#nguon-cung',
    )
    expect(screen.getByRole('link', { name: 'Khám phá Sông Cầu' })).toHaveAttribute(
      'href',
      '#kham-pha',
    )
    expect(screen.getByRole('link', { name: 'Ẩm thực địa phương' })).toHaveAttribute(
      'href',
      '#am-thuc',
    )
    expect(screen.getByRole('link', { name: 'Bản đồ vùng nuôi' })).toHaveAttribute(
      'href',
      '/ban-do',
    )
    expect(screen.getByText('Hướng dẫn giao dịch', { exact: true }).closest('a')).toBeNull()
    expect(screen.queryByRole('link', { name: 'Điều khoản sử dụng' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Chính sách bảo mật' })).not.toBeInTheDocument()

    const images = within(screen.getByRole('main')).getAllByRole('img')
    expect(images.length).toBeGreaterThan(10)
    images.forEach((image) => {
      expect(image).toHaveAttribute('alt')
      expect(image.getAttribute('alt')).not.toBe('')
      expect(image).toHaveAttribute('width')
      expect(image).toHaveAttribute('height')
    })
  })

  it('shows section headings without the removed eyebrow labels', () => {
    render(<App />)

    for (const label of [
      'CÂU CHUYỆN SC-LOBSTER',
      'BÁU VẬT DƯỚI LÀN NƯỚC',
      'KẾT NỐI GIAO THƯƠNG',
      'KHÁM PHÁ SÔNG CẦU',
      'CON NGƯỜI & MIỀN BIỂN',
      'HƯƠNG VỊ BIỂN KHƠI',
      'CÁCH HOẠT ĐỘNG',
    ]) {
      expect(screen.queryByText(label, { exact: true })).not.toBeInTheDocument()
    }

    expect(screen.getByRole('heading', { name: 'Kết nối đơn giản, trao đổi rõ ràng.' })).toBeInTheDocument()
  })
})
