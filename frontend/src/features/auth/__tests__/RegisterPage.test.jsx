import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, getToken, setToken } from '../../../lib/tokenStorage'
import { AuthProvider, RegisterPage, useAuth } from '../index'

function HomeProbe() {
  const { user, isAuthenticated } = useAuth()
  const location = useLocation()

  return (
    <div>
      <p data-testid="probe-path">{location.pathname}</p>
      <p data-testid="probe-auth">{isAuthenticated ? `logged-in:${user.full_name}:${user.role.code}` : 'guest'}</p>
    </div>
  )
}

function renderRegisterRoute() {
  return render(
    <MemoryRouter initialEntries={['/dang-ky']}>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<HomeProbe />} />
          <Route path="/ho-nuoi" element={<HomeProbe />} />
          <Route path="/thuong-lai" element={<HomeProbe />} />
          <Route path="/dang-ky" element={<RegisterPage />} />
          <Route path="/dang-nhap" element={<p>Trang đăng nhập</p>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('RegisterPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('renders only self-registrable roles and excludes ADMIN', () => {
    renderRegisterRoute()

    expect(screen.getByRole('heading', { level: 1, name: /đăng ký tài khoản/i })).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: /hộ nuôi/i })).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: /thương lái/i })).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: /khách hàng/i })).toBeInTheDocument()
    expect(screen.queryByRole('radio', { name: /quản trị/i })).not.toBeInTheDocument()
    expect(screen.getByRole('link', { name: /đăng nhập/i })).toHaveAttribute('href', '/dang-nhap')
  })

  it('validates fields client-side before sending API request', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    renderRegisterRoute()

    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))

    expect(fetchSpy).not.toHaveBeenCalled()
    expect(screen.getByText(/vui lòng chọn vai trò/i)).toBeInTheDocument()
    expect(screen.getByText(/vui lòng nhập họ và tên/i)).toBeInTheDocument()
    expect(screen.getByText(/vui lòng nhập email/i)).toBeInTheDocument()
    expect(screen.getByText(/vui lòng nhập số điện thoại/i)).toBeInTheDocument()
    expect(screen.getByText(/vui lòng nhập mật khẩu/i)).toBeInTheDocument()

    await user.click(screen.getByRole('radio', { name: /hộ nuôi/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), 'A')
    await user.type(screen.getByLabelText(/^email/i), 'khong-hop-le')
    await user.type(screen.getByLabelText(/số điện thoại/i), '12345')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'abcdefghi')
    await user.type(screen.getByLabelText(/xác nhận mật khẩu/i), 'khacnhau1')

    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))

    expect(fetchSpy).not.toHaveBeenCalled()
    expect(screen.getByText(/họ và tên phải có ít nhất 2 ký tự/i)).toBeInTheDocument()
    expect(screen.getByText(/email phải là địa chỉ email hợp lệ/i)).toBeInTheDocument()
    expect(screen.getByText(/số điện thoại không đúng định dạng/i)).toBeInTheDocument()
    expect(screen.getByText(/mật khẩu phải có ít nhất một chữ số/i)).toBeInTheDocument()
    expect(screen.getByText(/mật khẩu xác nhận không khớp/i)).toBeInTheDocument()
  })

  it('moves keyboard focus to the first invalid field after a failed submit', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch')

    renderRegisterRoute()

    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))
    expect(screen.getByRole('radio', { name: /hộ nuôi/i })).toHaveFocus()

    await user.click(screen.getByRole('radio', { name: /hộ nuôi/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), 'A')
    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))
    expect(screen.getByLabelText(/họ và tên/i)).toHaveFocus()
  })

  it('moves focus to the field rejected by the server', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          message: 'Dữ liệu gửi lên không hợp lệ.',
          errors: { email: ['email đã được sử dụng.'] },
        }),
        { status: 422 },
      ),
    )

    renderRegisterRoute()

    await user.click(screen.getByRole('radio', { name: /hộ nuôi/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), 'Nguyễn Văn An')
    await user.type(screen.getByLabelText(/^email/i), 'an@example.com')
    await user.type(screen.getByLabelText(/số điện thoại/i), '0912345678')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')
    await user.type(screen.getByLabelText(/xác nhận mật khẩu/i), 'Matkhau123')
    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))

    await waitFor(() => {
      expect(screen.getByLabelText(/^email/i)).toHaveFocus()
    })
  })

  it('submits normalized payload, prevents double submit, auto-logs in, and navigates home', async () => {
    const user = userEvent.setup()
    let resolveFetch
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation(
      () => new Promise((resolve) => {
        resolveFetch = resolve
      }),
    )

    renderRegisterRoute()

    await user.click(screen.getByRole('radio', { name: /thương lái/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), '  Trần Thị Bích  ')
    await user.type(screen.getByLabelText(/^email/i), '  Bich.Trader@Example.COM ')
    await user.type(screen.getByLabelText(/số điện thoại/i), '0901 234.567')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Secret123')
    await user.type(screen.getByLabelText(/xác nhận mật khẩu/i), 'Secret123')

    const submitButton = screen.getByRole('button', { name: /tạo tài khoản/i })
    await user.click(submitButton)

    expect(submitButton).toBeDisabled()
    expect(fetchSpy).toHaveBeenCalledTimes(1)

    const [url, options] = fetchSpy.mock.calls[0]
    expect(url).toMatch(/\/api\/v1\/auth\/register$/)
    expect(options.method).toBe('POST')
    expect(JSON.parse(options.body)).toEqual({
      role: 'TRADER',
      full_name: 'Trần Thị Bích',
      email: 'bich.trader@example.com',
      phone: '0901234567',
      password: 'Secret123',
      password_confirmation: 'Secret123',
    })

    resolveFetch(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 15,
              full_name: 'Trần Thị Bích',
              email: 'bich.trader@example.com',
              phone: '0901234567',
              status: 'active',
              role: { code: 'TRADER', name: 'Thương lái / Người mua sỉ' },
            },
            token: 'issued-register-token',
            token_type: 'Bearer',
          },
          message: 'Đăng ký thành công.',
        }),
        { status: 201 },
      ),
    )

    await waitFor(() => {
      expect(screen.getByTestId('probe-path')).toHaveTextContent('/thuong-lai')
    })
    expect(getToken()).toBe('issued-register-token')
    expect(screen.getByTestId('probe-auth')).toHaveTextContent('logged-in:Trần Thị Bích:TRADER')
  })

  it('displays server 422 field validation errors without storing token', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          message: 'Dữ liệu gửi lên không hợp lệ.',
          errors: {
            email: ['email đã được sử dụng.'],
          },
        }),
        { status: 422 },
      ),
    )

    renderRegisterRoute()

    await user.click(screen.getByRole('radio', { name: /hộ nuôi/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), 'Nguyễn Văn An')
    await user.type(screen.getByLabelText(/^email/i), 'an@example.com')
    await user.type(screen.getByLabelText(/số điện thoại/i), '0912345678')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')
    await user.type(screen.getByLabelText(/xác nhận mật khẩu/i), 'Matkhau123')

    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))

    await waitFor(() => {
      expect(screen.getByText('email đã được sử dụng.')).toBeInTheDocument()
    })
    expect(screen.getByRole('alert')).toHaveTextContent('Dữ liệu gửi lên không hợp lệ.')
    expect(screen.getByLabelText(/^email/i)).toHaveAttribute('aria-invalid', 'true')
    expect(getToken()).toBeNull()
  })

  it('displays rate limit or network failure banner cleanly', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          message: 'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.',
        }),
        { status: 429 },
      ),
    )

    renderRegisterRoute()

    await user.click(screen.getByRole('radio', { name: /khách hàng/i }))
    await user.type(screen.getByLabelText(/họ và tên/i), 'Lê Thị Hoa')
    await user.type(screen.getByLabelText(/^email/i), 'hoa@example.com')
    await user.type(screen.getByLabelText(/số điện thoại/i), '0987654321')
    await user.type(screen.getByLabelText(/^mật khẩu$/i), 'Matkhau123')
    await user.type(screen.getByLabelText(/xác nhận mật khẩu/i), 'Matkhau123')

    await user.click(screen.getByRole('button', { name: /tạo tài khoản/i }))

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent(
        'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.',
      )
    })
  })

  it('redirects already authenticated users away from /dang-ky', async () => {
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

    renderRegisterRoute()

    await waitFor(() => {
      expect(screen.getByTestId('probe-path')).toHaveTextContent('/ho-nuoi')
    })
  })
})

