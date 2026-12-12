import { beforeEach, describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import App from '../../App'

describe('homepage section 1', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/')
  })

  it('renders the hero, accessible imagery, and agreed destinations', () => {
    render(<App />)

    expect(screen.getByRole('banner')).toBeInTheDocument()
    expect(screen.getByRole('navigation', { name: 'Điều hướng chính' })).toBeInTheDocument()

    const heading = screen.getByRole('heading', {
      level: 1,
      name: /tôm hùm sông cầu.*kết nối từ biển.*vươn xa giá trị/i,
    })
    expect(heading).toHaveTextContent('Kết nối từ biển,')
    expect(heading).toHaveTextContent('vươn xa giá trị.')
    expect(
      screen.getByText(
        'SC-Lobster là điểm hẹn của người nuôi, thương lái và khách hàng — cùng khám phá nguồn tôm hùm Sông Cầu và câu chuyện của miền biển trù phú.',
      ),
    ).toBeInTheDocument()

    const logo = screen.getByRole('img', { name: 'SC-Lobster' })
    expect(logo).toHaveAttribute('width', '1642')
    expect(logo).toHaveAttribute('height', '683')
    const heroImage = screen.getByRole('img', {
      name: 'Toàn cảnh vịnh Sông Cầu, núi ven biển và lồng bè nuôi tôm hùm.',
    })
    expect(heroImage).toHaveAttribute('width', '4000')
    expect(heroImage).toHaveAttribute('height', '3000')
    expect(heroImage).toHaveAttribute('fetchpriority', 'high')
    expect(heroImage).toHaveAttribute('loading', 'eager')

    expect(screen.getByRole('link', { name: 'Về chúng tôi' })).toHaveAttribute('href', '#cau-chuyen')
    expect(screen.getByRole('link', { name: 'Tôm hùm Sông Cầu' })).toHaveAttribute('href', '#tom-hum-song-cau')
    expect(screen.getByRole('link', { name: 'Nguồn cung' })).toHaveAttribute('href', '/nguon-cung')
    expect(screen.getByRole('link', { name: 'Khám phá' })).toHaveAttribute('href', '#kham-pha')
    expect(screen.getByRole('link', { name: 'Bản đồ' })).toHaveAttribute('href', '/ban-do')
    expect(screen.getByRole('link', { name: 'Cách hoạt động' })).toHaveAttribute('href', '#cach-hoat-dong')
    expect(screen.getByRole('link', { name: 'Khám phá nguồn cung ↗' })).toHaveAttribute('href', '/nguon-cung')
    expect(screen.getByRole('link', { name: 'Tìm nguồn cung →' })).toHaveAttribute('href', '/nguon-cung')
    expect(screen.getByRole('link', { name: 'Khám phá SC-Lobster' })).toHaveAttribute('href', '#cau-chuyen')
    expect(screen.getByRole('link', { name: 'Đăng nhập' })).toHaveAttribute('href', '/dang-nhap')
    expect(screen.getByRole('link', { name: 'Đăng ký' })).toHaveAttribute('href', '/dang-ky')
    expect(document.getElementById('cach-hoat-dong')).toBeInTheDocument()
  })

  it('opens the mobile navigation from the keyboard', async () => {
    const user = userEvent.setup()
    render(<App />)

    const menuButton = screen.getByRole('button', { name: 'Mở menu' })
    menuButton.focus()
    await user.keyboard('{Enter}')

    expect(menuButton).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('navigation', { name: 'Điều hướng chính' })).toBeInTheDocument()
  })
})
