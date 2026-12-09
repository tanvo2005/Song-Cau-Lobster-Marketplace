import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { httpClient } from '../../../lib/httpClient'
import { clearToken, getToken, setToken } from '../../../lib/tokenStorage'
import { AuthProvider, LoginPage, useAuth } from '../index'

function HomeProbe() {
  const { user, isAuthenticated } = useAuth()
  const location = useLocation()

  return (
    <div>
      <p data-testid="probe-path">{location.pathname}</p>
      <p data-testid="probe-auth">
        {isAuthenticated ? `logged-in:${user.full_name}:${user.role.code}` : 'guest'}
      </p>
      <button type="button" onClick={() => httpClient.get('/protected-demo').catch(() => {})}>
        Expire Session
      </button>
    </div>
  )
}

function renderLoginRoute(initialEntry = '/dang-nhap') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<HomeProbe />} />
          <Route path="/ho-nuoi" element={<HomeProbe />} />
          <Route path="/thuong-lai" element={<HomeProbe />} />
          <Route path="/dang-nhap" element={<LoginPage />} />
          <Route path="/dang-ky" element={<p>Trang đăng ký</p>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('LoginPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('renders email, password, submit button, and link to register', () => {
    renderLoginRoute()

    expect(screen.getByRole('heading', { level: 1, name: /^đăng nhập$/i })).toBeInTheDocument()
    const emailInput = screen.getByLabelText(/^email$/i)
    expect(emailInput).toBeInTheDocument()
    expect(emailInput).toHaveAttribute('inputmode', 'email')
    expect(emailInput).toHaveAttribute('autocapitalize', 'none')
    expect(emailInput).toHaveAttribute('spellcheck', 'false')
    expect(screen.getByLabelText(/^mật khẩu$/i)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /^đăng nhập$/i })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /đăng ký/i })).toHaveAttribute('href', '/dang-ky')
  })

  it('validates fields client-side and moves focus to the first invalid field', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    renderLoginRoute()

    await user.click(screen.getByRole('button', { name: /^đăng nhập$/i }))

    expect(fetchSpy).not.toHaveBeenCalled()
    expect(screen.getByText(/vui lòng nhập email/i)).toBeInTheDocument()
    expect(screen.getByText(/vui lòng nhập mật khẩu/i)).toBeInTheDocument()
    expect(screen.getByLabelText(/^email$/i)).toHaveFocus()

    await user.type(screen.getByLabelText(/^email$/i), 'an@example.com')
    await user.click(screen.getByRole('button', { name: /^đăng nhập$/i }))

    expect(fetchSpy).not.toHaveBeenCalled()
    expect(screen.getByLabelText(/^mật khẩu$/i)).toHaveFocus()
  })

  it('submits normalized email, prevents double submit, stores token, and navigates home', async () => {
    const user = userEvent.setup()
    let resolveFetch
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation(
      () => new Promise((resolve) => {
        resolveFetch = resolve
      }),
    )

    renderLoginRoute()

    await user.type(screen.getByLabelText(/^email$/i), '  Farmer@Example.COM ')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')

    const submitButton = screen.getByRole('button', { name: /^đăng nhập$/i })
    await user.click(submitButton)

    expect(submitButton).toBeDisabled()
    expect(screen.getByRole('button', { name: /hiện mật khẩu/i })).toBeDisabled()
    expect(fetchSpy).toHaveBeenCalledTimes(1)

    const [url, options] = fetchSpy.mock.calls[0]
    expect(url).toMatch(/\/api\/v1\/auth\/login$/)
    expect(options.method).toBe('POST')
    expect(JSON.parse(options.body)).toEqual({
      email: 'farmer@example.com',
      password: 'Matkhau123',
    })

    resolveFetch(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 10,
              full_name: 'Nguyễn Văn Hải',
              email: 'farmer@example.com',
              phone: '0901234567',
              status: 'active',
              role: { code: 'FARMER', name: 'Hộ nuôi' },
            },
            token: 'issued-login-token',
            token_type: 'Bearer',
          },
          message: 'Đăng nhập thành công.',
        }),
        { status: 200 },
      ),
    )

    await waitFor(() => {
      expect(screen.getByTestId('probe-path')).toHaveTextContent('/ho-nuoi')
    })
    expect(getToken()).toBe('issued-login-token')
    expect(screen.getByTestId('probe-auth')).toHaveTextContent('logged-in:Nguyễn Văn Hải:FARMER')
  })

  it('returns to saved internal destination after login when redirected from a protected route', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 11,
              full_name: 'Thương Lái C',
              email: 'trader@example.com',
              phone: '0901234567',
              status: 'active',
              role: { code: 'TRADER', name: 'Thương lái / Người mua sỉ' },
            },
            token: 'trader-token',
            token_type: 'Bearer',
          },
          message: 'Đăng nhập thành công.',
        }),
        { status: 200 },
      ),
    )

    renderLoginRoute({ pathname: '/dang-nhap', state: { from: '/thuong-lai' } })

    await user.type(screen.getByLabelText(/^email$/i), 'trader@example.com')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')
    await user.click(screen.getByRole('button', { name: /^đăng nhập$/i }))

    await waitFor(() => {
      expect(screen.getByTestId('probe-path')).toHaveTextContent('/thuong-lai')
    })
  })

  it('shows generic unauthorized message on 401 without storing token', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ message: 'Email hoặc mật khẩu không đúng.' }), { status: 401 }),
    )

    renderLoginRoute()

    await user.type(screen.getByLabelText(/^email$/i), 'wrong@example.com')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'WrongPass1')
    await user.click(screen.getByRole('button', { name: /^đăng nhập$/i }))

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Email hoặc mật khẩu không đúng.')
    })
    expect(screen.getByLabelText(/^email$/i)).toHaveFocus()
    expect(getToken()).toBeNull()
  })

  it('shows locked account notice clearly on 403 without storing token', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ message: 'Tài khoản đã bị khóa.' }), { status: 403 }),
    )

    renderLoginRoute()

    await user.type(screen.getByLabelText(/^email$/i), 'locked@example.com')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')
    await user.click(screen.getByRole('button', { name: /^đăng nhập$/i }))

    await waitFor(() => {
      const alert = screen.getByRole('alert')
      expect(alert).toHaveTextContent(/tài khoản không thể đăng nhập/i)
      expect(alert).toHaveTextContent('Tài khoản đã bị khóa.')
      expect(alert).toHaveTextContent(/liên hệ quản trị viên/i)
    })
    expect(getToken()).toBeNull()
  })

  it('shows session-expired notice when redirected to /dang-nhap after 401', async () => {
    const user = userEvent.setup()
    setToken('soon-expired-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              user: {
                id: 12,
                full_name: 'Hộ Nuôi B',
                role: { code: 'FARMER', name: 'Hộ nuôi' },
              },
              trader_profile: null,
            },
          }),
          { status: 200 },
        ),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ message: 'Bạn chưa đăng nhập.' }), { status: 401 }),
      )

    renderLoginRoute('/')

    await waitFor(() => {
      expect(screen.getByTestId('probe-auth')).toHaveTextContent('logged-in:Hộ Nuôi B:FARMER')
    })

    await user.click(screen.getByRole('button', { name: 'Expire Session' }))

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /^đăng nhập$/i })).toBeInTheDocument()
    })
    expect(screen.getByRole('status')).toHaveTextContent(/phiên đăng nhập đã hết hạn/i)
  })

  it('redirects already authenticated users away from /dang-nhap', async () => {
    setToken('existing-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 5,
              full_name: 'Hộ Nuôi Cũ',
              role: { code: 'FARMER', name: 'Hộ nuôi' },
            },
            trader_profile: null,
          },
        }),
        { status: 200 },
      ),
    )

    renderLoginRoute('/dang-nhap')

    await waitFor(() => {
      expect(screen.getByTestId('probe-path')).toHaveTextContent('/ho-nuoi')
    })
  })
})
