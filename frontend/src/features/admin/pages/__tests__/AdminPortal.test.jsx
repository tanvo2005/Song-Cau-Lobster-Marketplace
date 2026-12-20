import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import ForbiddenPage from '../../../../pages/ForbiddenPage'
import {
  AdminCatalogPage,
  AdminDashboardPage,
  AdminTransactionsPage,
  AdminUsersPage,
} from '../../index'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

const ADMIN_ME = {
  data: {
    user: { id: 1, full_name: 'Admin SC-Lobster', role: { code: 'ADMIN', name: 'Quản trị viên' } },
    trader_profile: null,
  },
}

const MOCK_STATS = {
  users: { total: 42, locked: 2, by_role: { FARMER: 20, TRADER: 12, CUSTOMER: 9, ADMIN: 1 } },
  farms: { total: 18, verified: 10, pending_verification: 3, pending_requests: 3 },
  supply_listings: { total: 25, open: 15, pending_review: 4, sold_out: 2 },
  rfqs: { total: 30, active: 8, accepted: 12 },
  orders: { total: 11, active: 5, completed: 5, cancelled: 1, total_confirmed_payment_vnd: 45000000 },
  purchase_requests: { total: 7, new: 3 },
}

function renderAdminApp(initialEntry) {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
            <Route path="/admin" element={<AdminDashboardPage />} />
            <Route path="/admin/nguoi-dung" element={<AdminUsersPage />} />
            <Route path="/admin/danh-muc" element={<AdminCatalogPage />} />
            <Route path="/admin/giao-dich" element={<AdminTransactionsPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('Admin Portal UI (S6-07)', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('renders real KPI stats on /admin dashboard without CMS links', async () => {
    setToken('admin-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) return Promise.resolve(jsonResponse(ADMIN_ME))
      if (url.includes('/api/v1/admin/stats')) return Promise.resolve(jsonResponse({ data: MOCK_STATS }))
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderAdminApp('/admin')

    expect(await screen.findByRole('heading', { level: 1, name: /tổng quan quản trị/i })).toBeInTheDocument()
    await waitFor(() => {
      expect(screen.getByText('42')).toBeInTheDocument()
      expect(screen.getByText('15')).toBeInTheDocument()
      expect(screen.getByText('30')).toBeInTheDocument()
      expect(screen.getByText('11')).toBeInTheDocument()
    })
    expect(screen.queryByText(/quản lý bài viết|cms/i)).not.toBeInTheDocument()
  })

  it('manages users: hides self-lock button, requires reason to lock, and unlocks locked user', async () => {
    const user = userEvent.setup()
    setToken('admin-token')
    let users = [
      { id: 1, full_name: 'Admin SC-Lobster', email: 'admin@sclobster.local', phone: '0905000001', status: 'active', role: { code: 'ADMIN', name: 'Quản trị viên' } },
      { id: 2, full_name: 'Thương lái A', email: 'trader@test.local', phone: '0905000002', status: 'active', role: { code: 'TRADER', name: 'Thương lái' } },
      { id: 3, full_name: 'Khách bị khóa', email: 'locked@test.local', phone: '0905000003', status: 'locked', locked_reason: 'Vi phạm', role: { code: 'CUSTOMER', name: 'Khách hàng' } },
    ]

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) return Promise.resolve(jsonResponse(ADMIN_ME))
      if (url.includes('/api/v1/admin/users/2/lock') && init?.method === 'POST') {
        users = users.map((u) => (u.id === 2 ? { ...u, status: 'locked', locked_reason: 'Vi phạm quy định nền tảng' } : u))
        return Promise.resolve(jsonResponse({ message: 'Đã khóa tài khoản.', data: users[1] }))
      }
      if (url.includes('/api/v1/admin/users/3/unlock') && init?.method === 'POST') {
        users = users.map((u) => (u.id === 3 ? { ...u, status: 'active', locked_reason: null } : u))
        return Promise.resolve(jsonResponse({ message: 'Đã mở khóa tài khoản.', data: users[2] }))
      }
      if (url.includes('/api/v1/admin/users')) {
        return Promise.resolve(jsonResponse({ data: users, meta: { current_page: 1, last_page: 1, total: users.length } }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderAdminApp('/admin/nguoi-dung')

    await waitFor(() => {
      expect(screen.getAllByText('Thương lái A').length).toBeGreaterThan(0)
    })

    // Self-lock button is NOT rendered for admin id=1
    const lockButtons = screen.getAllByRole('button', { name: /khóa tài khoản/i })
    // 1 active non-self user -> desktop + mobile button (2), never for admin
    expect(lockButtons.length).toBe(2)

    await user.click(lockButtons[0])
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/thu hồi ngay lập tức/i)).toBeInTheDocument()

    // Reason too short -> client validation blocks submit
    await user.type(within(dialog).getByLabelText(/lý do khóa/i), 'abc')
    await user.click(within(dialog).getByRole('button', { name: /xác nhận khóa/i }))
    expect(within(dialog).getByText(/tối thiểu 5 ký tự/i)).toBeInTheDocument()

    await user.clear(within(dialog).getByLabelText(/lý do khóa/i))
    await user.type(within(dialog).getByLabelText(/lý do khóa/i), 'Vi phạm quy định nền tảng')
    await user.click(within(dialog).getByRole('button', { name: /xác nhận khóa/i }))

    await waitFor(() => {
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    })

    // Unlock locked user
    const unlockButtons = screen.getAllByRole('button', { name: /mở khóa/i })
    await user.click(unlockButtons[0])
    await waitFor(() => {
      expect(screen.getByText(/đã mở khóa tài khoản/i)).toBeInTheDocument()
    })
  })

  it('manages catalog 3 tabs and blocks max_weight_g < min_weight_g on size grades', async () => {
    const user = userEvent.setup()
    setToken('admin-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) return Promise.resolve(jsonResponse(ADMIN_ME))
      if (url.includes('/api/v1/admin/areas')) {
        return Promise.resolve(jsonResponse({ data: [{ id: 1, code: 'XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward', sort_order: 1, is_active: true }] }))
      }
      if (url.includes('/api/v1/admin/lobster-species')) {
        return Promise.resolve(jsonResponse({ data: [{ id: 1, code: 'BONG', name: 'Tôm hùm bông', scientific_name: 'Panulirus ornatus', sort_order: 1, is_active: true }] }))
      }
      if (url.includes('/api/v1/admin/size-grades')) {
        return Promise.resolve(jsonResponse({ data: [{ id: 1, code: 'SG_1', name: '500-699g', min_weight_g: 500, max_weight_g: 699, sort_order: 1, is_active: true }] }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderAdminApp('/admin/danh-muc')

    await waitFor(() => {
      expect(screen.getAllByText('Phường Xuân Đài').length).toBeGreaterThan(0)
    })

    await user.click(screen.getByRole('tab', { name: /phân hạng kích cỡ/i }))
    await waitFor(() => {
      expect(screen.getAllByText('500-699g').length).toBeGreaterThan(0)
    })

    await user.click(screen.getByRole('button', { name: /thêm mới/i }))
    const dialog = await screen.findByRole('dialog')
    await user.type(within(dialog).getByLabelText(/mã danh mục/i), 'SG_ERR')
    await user.type(within(dialog).getByLabelText(/tên hiển thị/i), 'Hạng lỗi')
    await user.type(within(dialog).getByLabelText(/khối lượng tối thiểu/i), '600')
    await user.type(within(dialog).getByLabelText(/khối lượng tối đa/i), '300')
    await user.click(within(dialog).getByRole('button', { name: /lưu danh mục/i }))

    expect(within(dialog).getByText(/lớn hơn hoặc bằng khối lượng tối thiểu/i)).toBeInTheDocument()
  })

  it('monitors read-only orders tab on /admin/giao-dich with zero write buttons', async () => {
    const user = userEvent.setup()
    setToken('admin-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) return Promise.resolve(jsonResponse(ADMIN_ME))
      if (url.includes('/api/v1/admin/rfqs')) {
        return Promise.resolve(jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }))
      }
      if (url.includes('/api/v1/admin/orders/88')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              id: 88,
              code: 'ORD-20261221-888888',
              rfq_code: 'RFQ-20261221-111111',
              order_status: 'in_progress',
              payment_status: 'partial',
              settlement_status: 'pending_confirmation',
              agreed_quantity_kg: '50.000',
              agreed_unit_price: 1500000,
              estimated_total_vnd: 75000000,
              buyer_display_name: 'Công ty Hải Sản X',
              seller_farm_name: 'Hộ nuôi Xuân Đài',
              settlement: null,
              payments: [],
              events: [],
            },
          }),
        )
      }
      if (url.includes('/api/v1/admin/orders')) {
        return Promise.resolve(
          jsonResponse({
            data: [
              {
                id: 88,
                code: 'ORD-20261221-888888',
                order_status: 'in_progress',
                payment_status: 'partial',
                settlement_status: 'pending_confirmation',
                agreed_quantity_kg: '50.000',
                agreed_unit_price: 1500000,
                estimated_total_vnd: 75000000,
                buyer_display_name: 'Công ty Hải Sản X',
                seller_farm_name: 'Hộ nuôi Xuân Đài',
              },
            ],
            meta: { current_page: 1, last_page: 1, total: 1 },
          }),
        )
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderAdminApp('/admin/giao-dich')

    await user.click(await screen.findByRole('tab', { name: /đơn hàng/i }))
    await waitFor(() => {
      expect(screen.getAllByText('ORD-20261221-888888').length).toBeGreaterThan(0)
    })

    await user.click(screen.getAllByRole('button', { name: /xem chi tiết/i })[0])
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/Công ty Hải Sản X/)).toBeInTheDocument()
    expect(within(dialog).queryByRole('button', { name: /sửa|xóa|hủy đơn|xác nhận đơn/i })).not.toBeInTheDocument()
  })
})
