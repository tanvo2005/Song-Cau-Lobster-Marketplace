import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../constants/auth'
import { httpClient } from '../../../lib/httpClient'
import { clearToken, setToken } from '../../../lib/tokenStorage'
import { AuthProvider } from '../../auth'
import { RoleDashboardPage } from '../index'

function renderDashboard(roleCode, userPayload) {
  setToken('dash-token')
  vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
    new Response(
      JSON.stringify({
        data: {
          user: userPayload,
          trader_profile: null,
        },
      }),
      { status: 200 },
    ),
  )

  return render(
    <MemoryRouter initialEntries={['/dashboard']}>
      <AuthProvider>
        <Routes>
          <Route
            path="/dashboard"
            element={(
              <>
                <RoleDashboardPage roleCode={roleCode} />
                <button type="button" onClick={() => httpClient.get('/admin/only').catch(() => {})}>
                  Trigger 403
                </button>
              </>
            )}
          />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('RoleDashboardPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it.each([
    [ROLE_CODES.FARMER, 'Hộ nuôi', 'Khu vực Hộ nuôi', /hồ sơ hộ nuôi/i],
    [ROLE_CODES.TRADER, 'Thương lái / Người mua sỉ', 'Khu vực Thương lái', /yêu cầu báo giá/i],
    [ROLE_CODES.CUSTOMER, 'Khách hàng cá nhân', 'Khu vực Khách hàng', /yêu cầu mua/i],
    [ROLE_CODES.ADMIN, 'Quản trị viên', 'Khu vực Quản trị', /duyệt hồ sơ xác minh/i],
  ])('renders placeholder workspace for %s', async (roleCode, roleName, expectedHeading, expectedModule) => {
    renderDashboard(roleCode, {
      id: 1,
      full_name: 'Người Dùng Mẫu',
      role: { code: roleCode, name: roleName },
    })

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: expectedHeading })).toBeInTheDocument()
    })
    expect(screen.getByText(/người dùng mẫu/i)).toBeInTheDocument()
    expect(screen.getByRole('heading', { level: 3, name: expectedModule })).toBeInTheDocument()
    expect(screen.getAllByText(/sắp ra mắt/i).length).toBeGreaterThan(0)
  })

  it('displays centralized 403 alert when an API rejects permission and allows dismissing it', async () => {
    const user = userEvent.setup()
    renderDashboard(ROLE_CODES.CUSTOMER, {
      id: 2,
      full_name: 'Khách Lẻ',
      role: { code: ROLE_CODES.CUSTOMER, name: 'Khách hàng cá nhân' },
    })

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: 'Khu vực Khách hàng' })).toBeInTheDocument()
    })

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ message: 'Bạn không có quyền thực hiện chức năng này.' }), {
        status: 403,
      }),
    )

    await user.click(screen.getByRole('button', { name: 'Trigger 403' }))

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Bạn không có quyền thực hiện chức năng này.')
    })

    await user.click(screen.getByRole('button', { name: /đóng thông báo/i }))
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })
})
