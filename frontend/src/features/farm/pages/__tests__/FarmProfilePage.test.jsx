import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { FarmProfilePage } from '../FarmProfilePage'

const AREAS_FIXTURE = [
  { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward', sort_order: 1 },
  { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward', sort_order: 2 },
  { id: 3, code: 'XA_XUAN_THO', name: 'Xã Xuân Thọ', level: 'ward', sort_order: 3 },
  { id: 4, code: 'XA_XUAN_CANH', name: 'Xã Xuân Cảnh', level: 'ward', sort_order: 4 },
  { id: 5, code: 'XA_XUAN_LOC', name: 'Xã Xuân Lộc', level: 'ward', sort_order: 5 },
]

const FARMER_USER = {
  id: 10,
  full_name: 'Nguyễn Văn Hải',
  email: 'hai.farmer@example.test',
  phone: '0905123456',
  status: 'active',
  role: { code: ROLE_CODES.FARMER, name: 'Hộ nuôi' },
}

const VERIFIED_FARM = {
  id: 1,
  name: 'Hộ nuôi Tôm hùm Xuân Đài',
  representative_name: 'Nguyễn Văn Hải',
  phone: '0905123456',
  address: 'Khu phố Phú Mỹ, Phường Xuân Đài',
  area_id: 1,
  area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  description: 'Chuyên nuôi tôm hùm xanh thương phẩm',
  verification_status: 'verified',
  verified_at: '2026-12-10T08:00:00.000000Z',
}

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function renderFarmProfileRoute() {
  return render(
    <MemoryRouter initialEntries={['/ho-nuoi/ho-so-ho-nuoi']}>
      <AuthProvider>
        <main id="main-content">
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="/ho-nuoi/ho-so-ho-nuoi" element={<FarmProfilePage />} />
            </Route>
            <Route path="/ho-nuoi/xac-minh" element={<h1>Trang xác minh</h1>} />
            <Route path="/khong-co-quyen" element={<h1>Không có quyền truy cập</h1>} />
            <Route path="/dang-nhap" element={<h1>Đăng nhập</h1>} />
          </Routes>
        </main>
      </AuthProvider>
    </MemoryRouter>,
  )
}

function mockAuthAndCatalog(userPayload, handlers) {
  setToken('farm-test-token')

  return vi.spyOn(globalThis, 'fetch').mockImplementation((input, init = {}) => {
    const url = new URL(String(input))
    const method = (init.method || 'GET').toUpperCase()
    const path = url.pathname

    if (method === 'GET' && path === '/api/v1/me') {
      return Promise.resolve(jsonResponse({ data: { user: userPayload, trader_profile: null } }))
    }

    if (method === 'GET' && path === '/api/v1/areas') {
      return Promise.resolve(jsonResponse({ data: AREAS_FIXTURE }))
    }

    return handlers({ method, path, url, init })
  })
}

describe('FarmProfilePage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows loading skeleton while fetching farm data and renders empty state on 404 then creates farm via POST', async () => {
    const user = userEvent.setup()
    let resolveFarmGet
    let capturedPostBody = null

    mockAuthAndCatalog(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        return new Promise((resolve) => {
          resolveFarmGet = resolve
        })
      }

      if (method === 'POST' && path === '/api/v1/farmer/farm') {
        capturedPostBody = JSON.parse(String(init.body))
        return Promise.resolve(
          jsonResponse(
            {
              data: {
                id: 2,
                name: capturedPostBody.name,
                representative_name: capturedPostBody.representative_name,
                phone: '0905123456',
                address: capturedPostBody.address,
                area_id: capturedPostBody.area_id,
                area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
                description: capturedPostBody.description,
                verification_status: 'unsubmitted',
                verified_at: null,
              },
              message: 'Khai báo hồ sơ hộ nuôi thành công.',
            },
            201,
          ),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByLabelText(/đang tải hồ sơ hộ nuôi/i)).toBeInTheDocument()
      expect(typeof resolveFarmGet).toBe('function')
    })

    resolveFarmGet(jsonResponse({ message: 'Chưa khai báo hồ sơ hộ nuôi.' }, 404))

    await waitFor(() => {
      expect(screen.getByText(/bạn chưa khai báo hồ sơ hộ nuôi/i)).toBeInTheDocument()
    })

    await user.click(screen.getByRole('button', { name: /khai báo hồ sơ hộ nuôi/i }))

    const areaSelect = screen.getByLabelText(/khu vực nuôi/i)
    const optionLabels = within(areaSelect).getAllByRole('option').map((opt) => opt.textContent)
    expect(optionLabels.slice(1)).toEqual([
      'Phường Xuân Đài',
      'Phường Sông Cầu',
      'Xã Xuân Thọ',
      'Xã Xuân Cảnh',
      'Xã Xuân Lộc',
    ])

    await user.type(screen.getByLabelText(/tên hộ nuôi/i), '  Hộ nuôi Xuân Đài Mới  ')
    await user.type(screen.getByLabelText(/người đại diện/i), 'Nguyễn Văn Hải')
    await user.type(screen.getByLabelText(/số điện thoại liên hệ/i), '0905 123 456')
    await user.selectOptions(areaSelect, '1')
    await user.type(screen.getByLabelText(/địa chỉ chi tiết/i), 'Khu phố 1, Phường Xuân Đài')
    await user.type(screen.getByLabelText(/giới thiệu hộ nuôi/i), 'Hộ nuôi tôm hùm xanh lâu năm')

    await user.click(screen.getByRole('button', { name: /lưu hồ sơ hộ nuôi/i }))

    await waitFor(() => {
      expect(screen.getByRole('status')).toHaveTextContent(/khai báo hồ sơ hộ nuôi thành công/i)
    })

    expect(capturedPostBody).toEqual({
      name: 'Hộ nuôi Xuân Đài Mới',
      representative_name: 'Nguyễn Văn Hải',
      phone: '0905 123 456',
      area_id: 1,
      address: 'Khu phố 1, Phường Xuân Đài',
      description: 'Hộ nuôi tôm hùm xanh lâu năm',
    })
    expect(capturedPostBody).not.toHaveProperty('owner_user_id')
    expect(capturedPostBody).not.toHaveProperty('verification_status')
    expect(capturedPostBody).not.toHaveProperty('verified_at')
    expect(screen.getByText(/chưa gửi xác minh/i)).toBeInTheDocument()
  })

  it('shows verified farm profile, audit notice, verification link, updates via PATCH, and has no delete button or nested main', async () => {
    const user = userEvent.setup()
    let capturedPatchBody = null

    mockAuthAndCatalog(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        return Promise.resolve(jsonResponse({ data: VERIFIED_FARM }))
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/farm') {
        capturedPatchBody = JSON.parse(String(init.body))
        return Promise.resolve(
          jsonResponse({
            data: { ...VERIFIED_FARM, ...capturedPatchBody },
            message: 'Cập nhật hồ sơ hộ nuôi thành công.',
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByDisplayValue('Hộ nuôi Tôm hùm Xuân Đài')).toBeInTheDocument()
    })

    expect(document.querySelectorAll('main')).toHaveLength(1)
    expect(screen.getByRole('heading', { level: 1, name: /hồ sơ hộ nuôi/i })).toBeInTheDocument()
    expect(screen.getAllByText(/đã xác minh/i).length).toBeGreaterThan(0)
    expect(screen.getByText(/ghi nhận nhật ký/i)).toBeInTheDocument()

    const verificationLink = screen.getByRole('link', { name: /xem chi tiết/i })
    expect(verificationLink).toHaveAttribute('href', '/ho-nuoi/xac-minh')

    const sidebarNav = screen.getByRole('navigation', { name: /điều hướng hộ nuôi/i })
    expect(within(sidebarNav).getByRole('link', { name: /xác minh hộ nuôi/i })).toHaveAttribute(
      'href',
      '/ho-nuoi/xac-minh',
    )
    expect(within(sidebarNav).getByRole('link', { name: /tin đăng nguồn cung/i })).toHaveAttribute(
      'href',
      '/ho-nuoi/nguon-cung',
    )
    expect(within(sidebarNav).queryByText(/sắp mở/i)).not.toBeInTheDocument()

    expect(screen.queryByRole('button', { name: /xóa hộ|xóa hồ sơ/i })).not.toBeInTheDocument()

    const addressInput = screen.getByLabelText(/địa chỉ chi tiết/i)
    await user.clear(addressInput)
    await user.type(addressInput, 'Khu phố 2, Phường Xuân Đài')
    await user.click(screen.getByRole('button', { name: /cập nhật hồ sơ/i }))

    await waitFor(() => {
      expect(screen.getByRole('status')).toHaveTextContent(/cập nhật hồ sơ hộ nuôi thành công/i)
    })

    expect(capturedPatchBody).toMatchObject({ address: 'Khu phố 2, Phường Xuân Đài' })
    expect(capturedPatchBody).not.toHaveProperty('owner_user_id')
    expect(capturedPatchBody).not.toHaveProperty('verification_status')
  })

  it('validates client-side, focuses first invalid input, and skips API submission', async () => {
    const user = userEvent.setup()
    const mutateSpy = vi.fn()

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        return Promise.resolve(jsonResponse({ message: 'Chưa khai báo hồ sơ hộ nuôi.' }, 404))
      }

      mutateSpy(method, path)
      return Promise.resolve(jsonResponse({ message: 'Unexpected' }, 500))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByRole('button', { name: /khai báo hồ sơ hộ nuôi/i })).toBeInTheDocument()
    })

    await user.click(screen.getByRole('button', { name: /khai báo hồ sơ hộ nuôi/i }))
    await user.type(screen.getByLabelText(/số điện thoại liên hệ/i), '12345')
    await user.click(screen.getByRole('button', { name: /lưu hồ sơ hộ nuôi/i }))

    const nameInput = screen.getByLabelText(/tên hộ nuôi/i)
    const phoneInput = screen.getByLabelText(/số điện thoại liên hệ/i)

    expect(nameInput).toHaveAttribute('aria-invalid', 'true')
    expect(phoneInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(nameInput)
    expect(mutateSpy).not.toHaveBeenCalled()
  })

  it('displays server 422 field error, moves focus to rejected phone input, and prevents double submit', async () => {
    const user = userEvent.setup()
    let resolvePatch
    let patchCount = 0

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        return Promise.resolve(jsonResponse({ data: VERIFIED_FARM }))
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/farm') {
        patchCount += 1
        return new Promise((resolve) => {
          resolvePatch = resolve
        })
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByDisplayValue('0905123456')).toBeInTheDocument()
    })

    const phoneInput = screen.getByLabelText(/số điện thoại liên hệ/i)
    await user.clear(phoneInput)
    await user.type(phoneInput, '0905999888')

    const submitButton = screen.getByRole('button', { name: /cập nhật hồ sơ/i })
    await user.click(submitButton)

    expect(submitButton).toBeDisabled()
    await user.click(submitButton)
    expect(patchCount).toBe(1)

    resolvePatch(
      jsonResponse(
        {
          message: 'Dữ liệu gửi lên không hợp lệ.',
          errors: { phone: ['Số điện thoại không đúng định dạng Việt Nam.'] },
        },
        422,
      ),
    )

    await waitFor(() => {
      expect(screen.getByText('Số điện thoại không đúng định dạng Việt Nam.')).toBeInTheDocument()
    })

    expect(phoneInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(phoneInput)
  })

  it('renders error state on 500 and recovers when clicking retry', async () => {
    const user = userEvent.setup()
    let attempt = 0

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        attempt += 1
        if (attempt === 1) {
          return Promise.resolve(jsonResponse({ message: 'Lỗi kết nối máy chủ.' }, 500))
        }
        return Promise.resolve(jsonResponse({ data: VERIFIED_FARM }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Lỗi kết nối máy chủ.')
    })

    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getByDisplayValue('Hộ nuôi Tôm hùm Xuân Đài')).toBeInTheDocument()
    })
  })

  it('exposes semantic autoComplete attributes on farm inputs and traps focus inside mobile drawer', async () => {
    const user = userEvent.setup()

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/farm') {
        return Promise.resolve(jsonResponse({ data: VERIFIED_FARM }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByDisplayValue('Hộ nuôi Tôm hùm Xuân Đài')).toBeInTheDocument()
    })

    expect(screen.getByLabelText(/tên hộ nuôi/i)).toHaveAttribute('autocomplete', 'organization')
    expect(screen.getByLabelText(/người đại diện/i)).toHaveAttribute('autocomplete', 'name')
    expect(screen.getByLabelText(/số điện thoại liên hệ/i)).toHaveAttribute('autocomplete', 'tel')
    expect(screen.getByLabelText(/địa chỉ chi tiết/i)).toHaveAttribute('autocomplete', 'street-address')

    const drawerTrigger = screen.getByRole('button', { name: /danh mục hộ nuôi/i })
    await user.click(drawerTrigger)

    const drawer = screen.getByRole('dialog', { name: /danh mục hộ nuôi/i })
    const closeBtn = within(drawer).getByRole('button', { name: /đóng danh mục/i })
    expect(document.activeElement).toBe(closeBtn)

    await user.tab({ shift: true })
    expect(drawer.contains(document.activeElement)).toBe(true)
    expect(document.activeElement).not.toBe(closeBtn)

    await user.keyboard('{Escape}')
    expect(screen.queryByRole('dialog', { name: /danh mục hộ nuôi/i })).not.toBeInTheDocument()
    expect(document.activeElement).toBe(drawerTrigger)
  })

  it.each([
    [ROLE_CODES.TRADER, 'Thương lái'],
    [ROLE_CODES.CUSTOMER, 'Khách hàng cá nhân'],
  ])('redirects non-FARMER role %s to /khong-co-quyen', async (roleCode, roleName) => {
    mockAuthAndCatalog(
      {
        id: 99,
        full_name: 'Người dùng khác',
        email: 'other@example.test',
        status: 'active',
        role: { code: roleCode, name: roleName },
      },
      () => Promise.resolve(jsonResponse({ message: 'Forbidden' }, 403)),
    )

    renderFarmProfileRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
  })
})
