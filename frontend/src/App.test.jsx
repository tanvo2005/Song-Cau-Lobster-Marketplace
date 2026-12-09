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

  it('navigates to the registration page from the header link', async () => {
    const user = userEvent.setup()
    render(<App />)

    const registerLink = screen.getByRole('link', { name: 'Đăng ký', exact: true })
    const loginLink = screen.getByRole('link', { name: 'Đăng nhập', exact: true })
    expect(registerLink).toHaveAttribute('href', '/dang-ky')
    expect(loginLink).toHaveAttribute('href', '/dang-nhap')

    await user.click(registerLink)

    expect(screen.getByRole('heading', { level: 1, name: /đăng ký tài khoản/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /tạo tài khoản/i })).toBeInTheDocument()
  })

  it('renders the login form at the public sign-in route', () => {
    window.history.replaceState({}, '', '/dang-nhap')
    render(<App />)

    expect(screen.getByRole('heading', { level: 1, name: /^đăng nhập$/i })).toBeInTheDocument()
    expect(screen.getByLabelText(/^email$/i)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /^đăng nhập$/i })).toBeInTheDocument()
  })
})
