import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import { OrderListPage } from '../OrderListPage'
import { OrderDetailPage } from '../OrderDetailPage'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function makeAuthValue(roleCode = ROLE_CODES.FARMER) {
  return {
    status: AUTH_STATUS.AUTHENTICATED,
    isAuthenticated: true,
    isLoading: false,
    user: {
      id: roleCode === ROLE_CODES.TRADER ? 30 : 20,
      full_name: roleCode === ROLE_CODES.TRADER ? 'Trần Thương Lái' : 'Nguyễn Hộ Nuôi',
      email: `${roleCode.toLowerCase()}@sclobster.test`,
      role: { code: roleCode, name: roleCode },
    },
    traderProfile: null,
    logout: vi.fn(),
    refreshMe: vi.fn(),
  }
}

const SAMPLE_ORDER = {
  id: 301,
  code: 'ORD-20261221-AAA111',
  rfq_id: 901,
  rfq_code: 'RFQ-20261220-NEG001',
  quotation_id: 3,
  listing_id: 101,
  viewer_side: 'seller',
  agreed_quantity_kg: '40.000',
  agreed_unit_price: 1500000,
  estimated_total_vnd: 60000000,
  delivery_terms: 'Giao sống tại bến Xuân Đài',
  payment_terms: 'Chuyển khoản ngoại tuyến sau cân',
  expected_delivery_date: '2026-12-28',
  order_status: 'pending_confirmation',
  payment_status: 'unpaid',
  settlement_status: 'not_started',
  cancel_reason: null,
  cancelled_at: null,
  completed_at: null,
  row_version: 1,
  created_at: '2026-12-21T08:00:00.000000Z',
  updated_at: '2026-12-21T08:00:00.000000Z',
  listing: { id: 101, title: 'Tôm hùm bông Xuân Đài', status: 'open', area: { id: 1, name: 'Phường Xuân Đài' } },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 2, name: '500–699g/con' },
  counterparty: { type: 'buyer', id: 30, full_name: 'Trần Thương Lái', business_name: 'Hải sản Miền Trung' },
  settlement: null,
}

describe('S5-07 OrderListPage & OrderDetailPage', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('blocks CUSTOMER from B2B order pages via ProtectedRoute', async () => {
    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.CUSTOMER)}>
        <MemoryRouter initialEntries={['/thuong-lai/don-hang']}>
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.TRADER]} />}>
              <Route path="/thuong-lai/don-hang" element={<OrderListPage roleContext={ROLE_CODES.TRADER} />} />
            </Route>
            <Route path="/khong-co-quyen" element={<h1>Không có quyền truy cập</h1>} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
  })

  it('renders OrderListPage with 3 independent status badges, independent filters, empty state, and error retry', async () => {
    const user = userEvent.setup()
    let mode = 'data'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (mode === 'error') {
        return Promise.resolve(jsonResponse({ message: 'Lỗi máy chủ' }, 500))
      }
      if (url.includes('payment_status=paid')) {
        return Promise.resolve(jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }))
      }
      return Promise.resolve(jsonResponse({ data: [SAMPLE_ORDER], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } }))
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.FARMER)}>
        <MemoryRouter initialEntries={['/ho-nuoi/don-hang']}>
          <OrderListPage roleContext={ROLE_CODES.FARMER} />
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /quản lý đơn hàng/i })).toBeInTheDocument()
    expect(screen.getAllByText('ORD-20261221-AAA111').length).toBeGreaterThan(0)
    // 3 independent status labels
    expect(screen.getAllByText('Chờ xác nhận').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Chưa thanh toán').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Chưa bắt đầu').length).toBeGreaterThan(0)

    // Filter independently by payment_status = paid -> honest empty state
    await user.selectOptions(screen.getByLabelText(/trạng thái thanh toán/i), 'paid')
    expect(await screen.findByText(/chưa có đơn hàng nào/i)).toBeInTheDocument()
    expect(fetchSpy.mock.calls.some(([u]) => String(u).includes('payment_status=paid'))).toBe(true)

    // Clear filters + error retry
    mode = 'error'
    await user.click(screen.getByRole('button', { name: /xóa bộ lọc/i }))
    expect(await screen.findByRole('alert')).toBeInTheDocument()

    mode = 'data'
    await user.click(screen.getByRole('button', { name: /thử lại/i }))
    await waitFor(() => {
      expect(screen.getAllByText('ORD-20261221-AAA111').length).toBeGreaterThan(0)
    })
  })

  it('renders OrderDetailPage with OrderThreeStatusBar, OrderStepper, agreed snapshot, and confirms transition via modal', async () => {
    const user = userEvent.setup()
    let currentOrder = SAMPLE_ORDER

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/orders/301/confirm') && init?.method === 'POST') {
        currentOrder = { ...SAMPLE_ORDER, order_status: 'confirmed', row_version: 2 }
        return Promise.resolve(jsonResponse({ message: 'Đã xác nhận đơn hàng.', data: currentOrder }))
      }
      if (url.includes('/api/v1/orders/301')) {
        return Promise.resolve(jsonResponse({ data: currentOrder }))
      }
      return Promise.resolve(jsonResponse({ data: [] }))
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.FARMER)}>
        <MemoryRouter initialEntries={['/ho-nuoi/don-hang/301']}>
          <Routes>
            <Route path="/ho-nuoi/don-hang/:id" element={<OrderDetailPage roleContext={ROLE_CODES.FARMER} />} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /ORD-20261221-AAA111/i })).toBeInTheDocument()
    expect(screen.getByText(/giao sống tại bến xuân đài/i)).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: /tổng quan/i })).toHaveAttribute('aria-selected', 'true')

    // Click confirm order -> modal -> confirm
    await user.click(screen.getByRole('button', { name: /xác nhận đơn hàng/i }))
    const modal = await screen.findByRole('dialog')
    await user.click(within(modal).getByRole('button', { name: /xác nhận tiếp tục/i }))

    expect(await screen.findByText(/đã xác nhận đơn hàng/i)).toBeInTheDocument()
    expect(screen.getAllByText('Đã xác nhận').length).toBeGreaterThan(0)
  })
})
