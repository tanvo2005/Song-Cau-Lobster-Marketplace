import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { RaftManagementPage } from '../RaftManagementPage'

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

const RAFTS_FIXTURE = [
  {
    id: 10,
    farm_id: 1,
    code: 'BE-01',
    name: 'Cụm bè số 1',
    area_id: 1,
    area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
    latitude: 13.4512345,
    longitude: 109.2234567,
    location_visibility: 'area_only',
    status: 'active',
    note: 'Bè nuôi tôm hùm xanh',
  },
  {
    id: 11,
    farm_id: 1,
    code: 'BE-02',
    name: null,
    area_id: 2,
    area: { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward' },
    latitude: null,
    longitude: null,
    location_visibility: 'area_only',
    status: 'inactive',
    note: null,
  },
]

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function renderRaftManagementRoute() {
  return render(
    <MemoryRouter initialEntries={['/ho-nuoi/be-nuoi']}>
      <AuthProvider>
        <main id="main-content">
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="/ho-nuoi/be-nuoi" element={<RaftManagementPage />} />
            </Route>
            <Route path="/ho-nuoi/ho-so-ho-nuoi" element={<h1>Hồ sơ hộ nuôi</h1>} />
            <Route path="/khong-co-quyen" element={<h1>Không có quyền truy cập</h1>} />
            <Route path="/dang-nhap" element={<h1>Đăng nhập</h1>} />
          </Routes>
        </main>
      </AuthProvider>
    </MemoryRouter>,
  )
}

function mockAuthAndCatalog(userPayload, handlers) {
  setToken('raft-test-token')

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

describe('RaftManagementPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows 409 blocker requiring farm profile with link to /ho-nuoi/ho-so-ho-nuoi', async () => {
    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({ message: 'Vui lòng khai báo hồ sơ hộ nuôi trước khi quản lý bè nuôi.' }, 409),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getByText(/cần khai báo hồ sơ hộ nuôi trước/i)).toBeInTheDocument()
    })

    const farmLink = screen.getByRole('link', { name: /khai báo hồ sơ hộ nuôi ngay/i })
    expect(farmLink).toHaveAttribute('href', '/ho-nuoi/ho-so-ho-nuoi')
  })

  it('shows error state on 500 and recovers on retry', async () => {
    const user = userEvent.setup()
    let attempts = 0

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        attempts += 1
        if (attempts === 1) {
          return Promise.resolve(jsonResponse({ message: 'Không thể tải danh sách bè nuôi.' }, 500))
        }
        return Promise.resolve(
          jsonResponse({
            data: RAFTS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: 2 },
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Không thể tải danh sách bè nuôi.')
    })

    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })
  })

  it('renders raft list with area_only badge and status badges, filters with page=1 reset, and supports clear filters', async () => {
    const user = userEvent.setup()
    const recordedQueries = []

    mockAuthAndCatalog(FARMER_USER, ({ method, path, url }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        recordedQueries.push(Object.fromEntries(url.searchParams.entries()))
        const statusParam = url.searchParams.get('status')
        const areaParam = url.searchParams.get('area_id')

        const filtered = RAFTS_FIXTURE.filter((raft) => {
          if (statusParam && raft.status !== statusParam) {
            return false
          }
          if (areaParam && String(raft.area_id) !== areaParam) {
            return false
          }
          return true
        })

        return Promise.resolve(
          jsonResponse({
            data: filtered,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: filtered.length },
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    expect(screen.getAllByText(/chỉ công khai khu vực/i).length).toBeGreaterThan(0)
    expect(screen.getAllByText(/đã lưu tọa độ riêng tư/i).length).toBeGreaterThan(0)
    expect(screen.getAllByText('Đang hoạt động').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Ngừng sử dụng').length).toBeGreaterThan(0)
    expect(screen.queryByRole('button', { name: /xóa bè/i })).not.toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText(/lọc theo trạng thái/i), 'inactive')

    await waitFor(() => {
      expect(recordedQueries.at(-1)).toMatchObject({ status: 'inactive', page: '1' })
    })

    await user.selectOptions(screen.getByLabelText(/lọc theo khu vực/i), '1')

    await waitFor(() => {
      expect(recordedQueries.at(-1)).toMatchObject({ status: 'inactive', area_id: '1', page: '1' })
      expect(screen.getByText(/không tìm thấy bè nuôi phù hợp/i)).toBeInTheDocument()
    })

    await user.click(screen.getAllByRole('button', { name: /xóa bộ lọc/i })[0])

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })
  })

  it('creates a new raft with trimmed uppercase code, valid coordinate pair, and never sends location_visibility exact', async () => {
    const user = userEvent.setup()
    let capturedPostBody = null
    let rafts = [...RAFTS_FIXTURE]

    mockAuthAndCatalog(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: rafts,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: rafts.length },
          }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/rafts') {
        capturedPostBody = JSON.parse(String(init.body))
        const created = {
          id: 12,
          farm_id: 1,
          code: capturedPostBody.code,
          name: capturedPostBody.name,
          area_id: capturedPostBody.area_id,
          area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
          latitude: capturedPostBody.latitude,
          longitude: capturedPostBody.longitude,
          location_visibility: 'area_only',
          status: 'active',
          note: capturedPostBody.note,
        }
        rafts = [...rafts, created]
        return Promise.resolve(jsonResponse({ data: created, message: 'Thêm bè nuôi thành công.' }, 201))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    await user.click(screen.getByRole('button', { name: /thêm bè nuôi/i }))
    const dialog = screen.getByRole('dialog')
    expect(within(dialog).getByText(/chỉ công khai khu vực/i)).toBeInTheDocument()

    await user.type(within(dialog).getByLabelText(/mã bè/i), '  be-03  ')
    await user.type(within(dialog).getByLabelText(/tên bè/i), 'Cụm bè số 3')
    await user.selectOptions(within(dialog).getByLabelText(/khu vực nuôi/i), '1')
    await user.type(within(dialog).getByLabelText(/vĩ độ/i), '13.45')
    await user.type(within(dialog).getByLabelText(/kinh độ/i), '109.22')
    await user.type(within(dialog).getByLabelText(/ghi chú/i), 'Bè mới thả giống')

    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    await waitFor(() => {
      expect(screen.getAllByText('BE-03').length).toBeGreaterThan(0)
    })

    expect(capturedPostBody).toEqual({
      code: 'BE-03',
      name: 'Cụm bè số 3',
      area_id: 1,
      latitude: 13.45,
      longitude: 109.22,
      note: 'Bè mới thả giống',
    })
    expect(capturedPostBody).not.toHaveProperty('location_visibility')
  })

  it('validates coordinate pair client-side and handles server 422 duplicate raft code with focus', async () => {
    const user = userEvent.setup()
    let postCalls = 0

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: RAFTS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: RAFTS_FIXTURE.length },
          }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/rafts') {
        postCalls += 1
        return Promise.resolve(
          jsonResponse(
            {
              message: 'Dữ liệu gửi lên không hợp lệ.',
              errors: { code: ['Mã bè đã tồn tại trong hộ nuôi của bạn.'] },
            },
            422,
          ),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    await user.click(screen.getByRole('button', { name: /thêm bè nuôi/i }))
    const dialog = screen.getByRole('dialog')
    const codeInput = within(dialog).getByLabelText(/mã bè/i)
    const latInput = within(dialog).getByLabelText(/vĩ độ/i)
    const lngInput = within(dialog).getByLabelText(/kinh độ/i)

    await user.type(codeInput, 'BE-01')
    await user.selectOptions(within(dialog).getByLabelText(/khu vực nuôi/i), '1')
    await user.type(latInput, '13.45')
    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    expect(lngInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(lngInput)
    expect(postCalls).toBe(0)

    await user.type(lngInput, '109.22')
    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    await waitFor(() => {
      expect(within(dialog).getByText('Mã bè đã tồn tại trong hộ nuôi của bạn.')).toBeInTheDocument()
    })

    expect(codeInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(codeInput)
    expect(postCalls).toBe(1)
  })

  it('updates an existing raft via PATCH and refreshes the list', async () => {
    const user = userEvent.setup()
    let capturedPatchBody = null
    let rafts = [...RAFTS_FIXTURE]

    mockAuthAndCatalog(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: rafts,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: rafts.length },
          }),
        )
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/rafts/10') {
        capturedPatchBody = JSON.parse(String(init.body))
        rafts = rafts.map((r) => (r.id === 10 ? { ...r, ...capturedPatchBody } : r))
        return Promise.resolve(jsonResponse({ data: rafts[0], message: 'Cập nhật bè nuôi thành công.' }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    await user.click(screen.getAllByRole('button', { name: /^sửa$/i })[0])
    const dialog = screen.getByRole('dialog')
    const nameInput = within(dialog).getByLabelText(/tên bè/i)
    await user.clear(nameInput)
    await user.type(nameInput, 'Cụm bè số 1 - Đã nâng cấp')
    await user.click(within(dialog).getByRole('button', { name: /lưu thay đổi/i }))

    await waitFor(() => {
      expect(screen.getAllByText('Cụm bè số 1 - Đã nâng cấp').length).toBeGreaterThan(0)
    })

    expect(capturedPatchBody).toMatchObject({ name: 'Cụm bè số 1 - Đã nâng cấp' })
  })

  it('deactivates active raft with ADR-0004 warning modal and reactivates inactive raft without delete actions', async () => {
    const user = userEvent.setup()
    let deactivateCalled = false
    let activateCalled = false
    let rafts = [...RAFTS_FIXTURE]

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: rafts,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: rafts.length },
          }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/rafts/10/deactivate') {
        deactivateCalled = true
        rafts = rafts.map((r) => (r.id === 10 ? { ...r, status: 'inactive' } : r))
        return Promise.resolve(jsonResponse({ data: rafts[0], message: 'Đã ngừng sử dụng bè nuôi.' }))
      }

      if (method === 'POST' && path === '/api/v1/farmer/rafts/11/activate') {
        activateCalled = true
        rafts = rafts.map((r) => (r.id === 11 ? { ...r, status: 'active' } : r))
        return Promise.resolve(jsonResponse({ data: rafts[1], message: 'Đã kích hoạt lại bè nuôi.' }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    expect(screen.queryByRole('button', { name: /xóa bè/i })).not.toBeInTheDocument()

    await user.click(screen.getAllByRole('button', { name: /ngừng sử dụng/i })[0])
    const deactivateDialog = screen.getByRole('dialog')
    expect(within(deactivateDialog).getByText(/chờ duyệt/i)).toBeInTheDocument()
    await user.click(within(deactivateDialog).getByRole('button', { name: /xác nhận ngừng sử dụng/i }))

    await waitFor(() => {
      expect(deactivateCalled).toBe(true)
    })

    const be02Row = screen.getByRole('cell', { name: 'BE-02' }).closest('tr')
    await user.click(within(be02Row).getByRole('button', { name: /kích hoạt lại/i }))
    const activateDialog = screen.getByRole('dialog')
    await user.click(within(activateDialog).getByRole('button', { name: /xác nhận kích hoạt/i }))

    await waitFor(() => {
      expect(activateCalled).toBe(true)
    })
  })

  it('traps focus inside RaftFormModal, preserves hint in aria-describedby on error, and restores focus on close', async () => {
    const user = userEvent.setup()

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: RAFTS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: RAFTS_FIXTURE.length },
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    const addTrigger = screen.getByRole('button', { name: /thêm bè nuôi/i })
    addTrigger.focus()
    await user.click(addTrigger)

    const dialog = screen.getByRole('dialog')
    expect(dialog.contains(document.activeElement)).toBe(true)
    expect(document.body.style.overflow).toBe('hidden')

    const closeBtn = within(dialog).getByRole('button', { name: /đóng hộp thoại/i })
    closeBtn.focus()
    await user.tab({ shift: true })
    expect(dialog.contains(document.activeElement)).toBe(true)
    expect(document.activeElement).toBe(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))
    const codeInput = within(dialog).getByLabelText(/mã bè/i)
    expect(codeInput).toHaveAttribute('aria-invalid', 'true')
    expect(codeInput).toHaveAttribute('aria-describedby', 'raft-code-hint raft-code-error')

    await user.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(document.body.style.overflow).toBe('')
    expect(document.activeElement).toBe(addTrigger)
  })

  it('traps focus in RaftToggleStatusModal and restores focus to trigger button on Escape', async () => {
    const user = userEvent.setup()

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: RAFTS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: RAFTS_FIXTURE.length },
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getAllByText('BE-01').length).toBeGreaterThan(0)
    })

    const be01Row = screen.getByRole('cell', { name: 'BE-01' }).closest('tr')
    const deactivateTrigger = within(be01Row).getByRole('button', { name: /ngừng sử dụng/i })
    deactivateTrigger.focus()
    await user.click(deactivateTrigger)

    const dialog = screen.getByRole('dialog')
    expect(dialog.contains(document.activeElement)).toBe(true)

    const closeBtn = within(dialog).getByRole('button', { name: /đóng hộp thoại/i })
    closeBtn.focus()
    await user.tab({ shift: true })
    expect(dialog.contains(document.activeElement)).toBe(true)

    await user.keyboard('{Escape}')
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(document.activeElement).toBe(deactivateTrigger)
  })

  it('shows error alert with retry when loading areas catalog fails on raft page', async () => {
    const user = userEvent.setup()
    let areaAttempts = 0
    setToken('raft-test-token')

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init = {}) => {
      const url = new URL(String(input))
      const method = (init.method || 'GET').toUpperCase()
      const path = url.pathname

      if (method === 'GET' && path === '/api/v1/me') {
        return Promise.resolve(jsonResponse({ data: { user: FARMER_USER, trader_profile: null } }))
      }

      if (method === 'GET' && path === '/api/v1/areas') {
        areaAttempts += 1
        if (areaAttempts === 1) {
          return Promise.resolve(jsonResponse({ message: 'Không thể tải danh mục khu vực.' }, 500))
        }
        return Promise.resolve(jsonResponse({ data: AREAS_FIXTURE }))
      }

      if (method === 'GET' && path === '/api/v1/farmer/rafts') {
        return Promise.resolve(
          jsonResponse({
            data: RAFTS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: RAFTS_FIXTURE.length },
          }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent(/không thể tải danh mục khu vực/i)
    })

    await user.click(screen.getByRole('button', { name: /tải lại khu vực/i }))

    await waitFor(() => {
      expect(screen.queryByRole('alert')).not.toBeInTheDocument()
    })

    const areaSelect = screen.getByLabelText(/lọc theo khu vực/i)
    expect(within(areaSelect).getByRole('option', { name: 'Phường Xuân Đài' })).toBeInTheDocument()
    expect(areaAttempts).toBe(2)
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

    renderRaftManagementRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
  })
})
