import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../constants/auth'
import { clearToken, setToken } from '../../../lib/tokenStorage'
import ForbiddenPage from '../../../pages/ForbiddenPage'
import { AuthProvider, ProtectedRoute } from '../index'

function LoginProbe() {
  const location = useLocation()
  return (
    <div>
      <h1>Đăng nhập</h1>
      <p data-testid="login-from">{location.state?.from || 'none'}</p>
    </div>
  )
}

function renderProtectedApp(initialEntry) {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="/" element={<p>Trang chủ</p>} />
          <Route path="/dang-nhap" element={<LoginProbe />} />
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
            <Route path="/ho-nuoi" element={<h1>Khu vực Hộ nuôi</h1>} />
          </Route>
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
            <Route path="/quan-tri" element={<h1>Khu vực Quản trị</h1>} />
          </Route>
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('ProtectedRoute and ForbiddenPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('renders LoadingState while restoring session without premature redirect', () => {
    setToken('pending-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))

    renderProtectedApp('/ho-nuoi')

    expect(screen.getByRole('status')).toHaveTextContent(/đang kiểm tra/i)
    expect(screen.queryByRole('heading', { name: 'Đăng nhập' })).not.toBeInTheDocument()
  })

  it('redirects unauthenticated visitors to /dang-nhap and preserves target path', async () => {
    renderProtectedApp('/ho-nuoi')

    await waitFor(() => {
      expect(screen.getByRole('heading', { name: 'Đăng nhập' })).toBeInTheDocument()
    })
    expect(screen.getByTestId('login-from')).toHaveTextContent('/ho-nuoi')
  })

  it('redirects authenticated users with mismatched role to /khong-co-quyen', async () => {
    setToken('farmer-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 4,
              full_name: 'Hộ Nuôi A',
              role: { code: 'FARMER', name: 'Hộ nuôi' },
            },
            trader_profile: null,
          },
        }),
        { status: 200 },
      ),
    )

    renderProtectedApp('/quan-tri')

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
    expect(screen.getByText(/403/)).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /về khu vực của bạn/i })).toHaveAttribute('href', '/ho-nuoi')
    expect(screen.getByRole('link', { name: /về trang chủ/i })).toHaveAttribute('href', '/')
  })

  it('renders protected route when user role matches allowedRoles', async () => {
    setToken('farmer-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 4,
              full_name: 'Hộ Nuôi A',
              role: { code: 'FARMER', name: 'Hộ nuôi' },
            },
            trader_profile: null,
          },
        }),
        { status: 200 },
      ),
    )

    renderProtectedApp('/ho-nuoi')

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Khu vực Hộ nuôi' })).toBeInTheDocument()
    })
  })
})
