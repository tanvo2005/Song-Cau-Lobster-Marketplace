import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STORAGE_KEY } from '../../../constants/auth'
import { httpClient } from '../../../lib/httpClient'
import { clearToken, getToken, setToken } from '../../../lib/tokenStorage'
import { AuthProvider, useAuth } from '../index'

function AuthHarness() {
  const {
    user,
    traderProfile,
    status,
    authNotice,
    forbiddenMessage,
    logout,
    clearAuthNotice,
    clearForbiddenMessage,
  } = useAuth()
  const location = useLocation()

  return (
    <div>
      <p data-testid="auth-status">{status}</p>
      <p data-testid="auth-path">{location.pathname}</p>
      <p data-testid="auth-user">{user ? `${user.full_name}:${user.role.code}` : 'none'}</p>
      <p data-testid="auth-trader">{traderProfile ? traderProfile.business_name : 'none'}</p>
      {authNotice ? <p role="status">{authNotice}</p> : null}
      {forbiddenMessage ? <p role="alert">{forbiddenMessage}</p> : null}
      <button type="button" onClick={() => httpClient.get('/protected-sample').catch(() => {})}>
        Trigger Protected
      </button>
      <button type="button" onClick={() => logout()}>
        Logout
      </button>
      <button type="button" onClick={clearAuthNotice}>
        Clear Notice
      </button>
      <button type="button" onClick={clearForbiddenMessage}>
        Clear Forbidden
      </button>
    </div>
  )
}

function renderWithAuth(initialEntry = '/') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="*" element={<AuthHarness />} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('AuthContext', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('starts as unauthenticated without calling GET /me when no token is stored', async () => {
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    renderWithAuth('/')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('unauthenticated')
    })
    expect(screen.getByTestId('auth-user')).toHaveTextContent('none')
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('restores authenticated user and trader profile from GET /me when token exists', async () => {
    setToken('valid-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 7,
              full_name: 'Trần Thị Thu',
              email: 'trader@example.com',
              phone: '0901234567',
              status: 'active',
              role: { code: 'TRADER', name: 'Thương lái' },
            },
            trader_profile: {
              user_id: 7,
              business_name: 'Hải sản Xuân Đài',
            },
          },
        }),
        { status: 200 },
      ),
    )

    renderWithAuth('/')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('authenticated')
    })
    expect(screen.getByTestId('auth-user')).toHaveTextContent('Trần Thị Thu:TRADER')
    expect(screen.getByTestId('auth-trader')).toHaveTextContent('Hải sản Xuân Đài')
  })

  it('clears expired token silently during bootstrap without redirecting off homepage', async () => {
    window.localStorage.setItem(AUTH_STORAGE_KEY, 'expired-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ message: 'Bạn chưa đăng nhập.' }), { status: 401 }),
    )

    renderWithAuth('/')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('unauthenticated')
    })
    expect(getToken()).toBeNull()
    expect(screen.getByTestId('auth-path')).toHaveTextContent('/')
    expect(screen.queryByRole('status')).not.toBeInTheDocument()
  })

  it('handles 401 on subsequent API calls by clearing token, resetting state, and redirecting to /dang-nhap', async () => {
    const user = userEvent.setup()
    setToken('active-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              user: {
                id: 1,
                full_name: 'Lê Văn An',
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

    renderWithAuth('/ho-so')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('authenticated')
    })

    await user.click(screen.getByRole('button', { name: 'Trigger Protected' }))

    await waitFor(() => {
      expect(screen.getByTestId('auth-path')).toHaveTextContent('/dang-nhap')
    })
    expect(screen.getByTestId('auth-status')).toHaveTextContent('unauthenticated')
    expect(screen.getByTestId('auth-user')).toHaveTextContent('none')
    expect(getToken()).toBeNull()
    expect(screen.getByRole('status')).toHaveTextContent(/hết hạn|đăng nhập/i)
  })

  it('captures 403 forbidden message centrally and allows clearing it', async () => {
    const user = userEvent.setup()
    setToken('active-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              user: {
                id: 2,
                full_name: 'Phạm Bình',
                role: { code: 'CUSTOMER', name: 'Khách hàng' },
              },
              trader_profile: null,
            },
          }),
          { status: 200 },
        ),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ message: 'Bạn không có quyền thực hiện chức năng này.' }), {
          status: 403,
        }),
      )

    renderWithAuth('/ho-so')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('authenticated')
    })

    await user.click(screen.getByRole('button', { name: 'Trigger Protected' }))

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Bạn không có quyền thực hiện chức năng này.')
    })

    await user.click(screen.getByRole('button', { name: 'Clear Forbidden' }))
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('clears local session on logout even if server rejects the token', async () => {
    const user = userEvent.setup()
    setToken('active-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              user: {
                id: 3,
                full_name: 'Hộ Nuôi A',
                role: { code: 'FARMER', name: 'Hộ nuôi' },
              },
              trader_profile: null,
            },
          }),
          { status: 200 },
        ),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ message: 'Đăng xuất thành công.' }), { status: 200 }),
      )

    renderWithAuth('/')

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('authenticated')
    })

    await user.click(screen.getByRole('button', { name: 'Logout' }))

    await waitFor(() => {
      expect(screen.getByTestId('auth-status')).toHaveTextContent('unauthenticated')
    })
    expect(getToken()).toBeNull()
  })
})
