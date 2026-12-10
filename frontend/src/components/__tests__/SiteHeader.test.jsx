import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider } from '../../features/auth'
import { clearToken, getToken, setToken } from '../../lib/tokenStorage'
import SiteHeader from '../SiteHeader'

function LocationIndicator() {
  const location = useLocation()
  return <p data-testid="header-path">{location.pathname}</p>
}

function renderHeader(initialEntry = '/') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <SiteHeader />
        <Routes>
          <Route path="*" element={<LocationIndicator />} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('SiteHeader authentication state', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows login and register links for guests', () => {
    renderHeader()

    expect(screen.getByRole('link', { name: 'Đăng nhập' })).toHaveAttribute('href', '/dang-nhap')
    expect(screen.getByRole('link', { name: 'Đăng ký' })).toHaveAttribute('href', '/dang-ky')
    expect(screen.queryByRole('button', { name: /đăng xuất/i })).not.toBeInTheDocument()
  })

  it('shows authenticated user identity and logs out cleanly', async () => {
    const user = userEvent.setup()
    setToken('header-valid-token')
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              user: {
                id: 9,
                full_name: 'Lê Minh Tuấn',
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

    renderHeader('/dang-ky')

    await waitFor(() => {
      expect(screen.getByRole('button', { name: /đăng xuất/i })).toBeInTheDocument()
    })

    expect(screen.getByText('Lê Minh Tuấn')).toBeInTheDocument()
    expect(screen.getByText('Hộ nuôi')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Khu vực làm việc' })).toHaveAttribute('href', '/ho-nuoi')
    expect(screen.getByRole('link', { name: 'Hồ sơ cá nhân' })).toHaveAttribute('href', '/ho-so')
    expect(screen.queryByRole('link', { name: 'Đăng nhập' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Đăng ký' })).not.toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /đăng xuất/i }))

    await waitFor(() => {
      expect(screen.getByRole('link', { name: 'Đăng nhập' })).toBeInTheDocument()
    })
    expect(screen.getByTestId('header-path')).toHaveTextContent('/')
    expect(getToken()).toBeNull()
    expect(fetchSpy).toHaveBeenCalledTimes(2)
    expect(fetchSpy.mock.calls[1][0]).toMatch(/\/api\/v1\/auth\/logout$/)
  })

  it('points section links back to homepage and marks current page on /dang-nhap', () => {
    renderHeader('/dang-nhap')

    expect(screen.getByRole('link', { name: 'Khám phá nguồn cung ↗' })).toHaveAttribute(
      'href',
      '/#nguon-cung',
    )
    expect(screen.getByRole('link', { name: 'Về chúng tôi' })).toHaveAttribute('href', '/#cau-chuyen')
    expect(screen.getByRole('link', { name: 'Đăng nhập' })).toHaveAttribute('aria-current', 'page')
    expect(screen.getByRole('link', { name: 'Đăng ký' })).not.toHaveAttribute('aria-current')
  })

  it('exposes full user name via title attribute for long-name truncation', async () => {
    const longName = 'Nguyễn Thị Phương Thảo Sông Cầu Phú Yên'
    setToken('long-name-token')
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            user: {
              id: 21,
              full_name: longName,
              role: { code: 'TRADER', name: 'Thương lái / Người mua sỉ' },
            },
            trader_profile: null,
          },
        }),
        { status: 200 },
      ),
    )

    renderHeader('/')

    await waitFor(() => {
      expect(screen.getByText(longName)).toHaveAttribute('title', longName)
    })
  })
})
