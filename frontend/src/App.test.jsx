import { beforeEach, describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import App from './App'

describe('public SC-Lobster pages', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/')
  })

  it('presents the marketplace and links to sign-in and sign-up', () => {
    render(<App />)

    expect(screen.getByRole('main')).toBeInTheDocument()
    expect(screen.getByRole('heading', { level: 1, name: /tôm hùm/i })).toBeInTheDocument()
    expect(screen.getByRole('img', { name: /sc-lobster/i })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /đăng nhập/i })).toHaveAttribute('href', '/dang-nhap')
    expect(
      screen.getAllByRole('link', { name: /đăng ký/i }).some((link) => link.getAttribute('href') === '/dang-ky'),
    ).toBe(true)
  })

  it('navigates to a sign-up placeholder without pretending registration is available', async () => {
    const user = userEvent.setup()
    render(<App />)

    await user.click(screen.getByRole('link', { name: 'Đăng ký tham gia' }))

    expect(screen.getByRole('heading', { name: /đăng ký/i })).toBeInTheDocument()
    expect(screen.getByText(/chưa.*(tích hợp|khả dụng)/i)).toBeInTheDocument()
  })

  it('provides a sign-in placeholder at the public route', () => {
    window.history.replaceState({}, '', '/dang-nhap')
    render(<App />)

    expect(screen.getByRole('heading', { name: /đăng nhập/i })).toBeInTheDocument()
    expect(screen.getByText(/chưa.*(tích hợp|khả dụng)/i)).toBeInTheDocument()
  })
})
