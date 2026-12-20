import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { PublicSupplyDetailPage } from '../../../discovery'
import ForbiddenPage from '../../../../pages/ForbiddenPage'
import { CustomerPurchaseRequestsPage, FarmerPurchaseRequestsPage } from '../../index'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

const MOCK_LISTING = {
  id: 101,
  title: 'Tôm hùm bông Sông Cầu tươi sống',
  description: 'Tôm bắt tại bè Xuân Đài.',
  reference_price: 1650000,
  expected_quantity_kg: '120.000',
  available_quantity_kg: '80.000',
  status: 'open',
  species: { id: 1, name: 'Tôm hùm bông', scientific_name: 'Panulirus ornatus' },
  size_grade: { id: 1, name: '500-699g/con', min_weight_g: 500, max_weight_g: 699 },
  area: { id: 1, name: 'Phường Xuân Đài' },
  farm: { id: 10, name: 'Hộ nuôi Xuân Đài', verification_status: 'verified', area: { id: 1, name: 'Phường Xuân Đài' } },
  cover_image: null,
  images: [],
}

const MOCK_PR = {
  id: 501,
  code: 'PRQ-20261222-ABC123',
  listing_id: 101,
  quantity_kg: '2.500',
  contact_name: 'Nguyễn Khách Lẻ',
  contact_phone: '0905123456',
  note: 'Giao sáng thứ Bảy',
  status: 'new',
  response_note: null,
  responded_at: null,
  created_at: '2026-12-22T08:00:00Z',
  listing: { id: 101, title: 'Tôm hùm bông Sông Cầu tươi sống', reference_price: 1650000 },
  seller_farm: { id: 10, name: 'Hộ nuôi Xuân Đài', verification_status: 'verified' },
}

function renderApp(initialEntry) {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="/nguon-cung/:id" element={<PublicSupplyDetailPage />} />
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.CUSTOMER]} />}>
            <Route path="/khach-hang/yeu-cau-mua" element={<CustomerPurchaseRequestsPage />} />
          </Route>
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
            <Route path="/ho-nuoi/yeu-cau-mua" element={<FarmerPurchaseRequestsPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('B2C Purchase Requests UI (S6-08)', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('allows CUSTOMER to submit B2C purchase request from listing detail without B2B RFQ CTA', async () => {
    const user = userEvent.setup()
    setToken('customer-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              user: {
                id: 50,
                full_name: 'Nguyễn Khách Lẻ',
                phone: '0905123456',
                role: { code: 'CUSTOMER', name: 'Khách hàng cá nhân' },
              },
              trader_profile: null,
            },
          }),
        )
      }
      if (url.includes('/api/v1/supply-listings/101')) {
        return Promise.resolve(jsonResponse({ data: MOCK_LISTING }))
      }
      if (url.includes('/api/v1/purchase-requests') && init?.method === 'POST') {
        return Promise.resolve(jsonResponse({ message: 'Đã gửi yêu cầu mua hàng tới hộ nuôi.', data: MOCK_PR }, 201))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderApp('/nguon-cung/101')

    const cta = await screen.findByRole('button', { name: /gửi yêu cầu mua hàng/i })
    expect(screen.queryByRole('button', { name: /yêu cầu báo giá/i })).not.toBeInTheDocument()
    await user.click(cta)

    const dialog = await screen.findByRole('dialog')
    const qtyInput = within(dialog).getByLabelText(/số lượng dự kiến mua/i)
    await user.clear(qtyInput)
    await user.type(qtyInput, '2.5')
    await user.click(within(dialog).getByRole('button', { name: /gửi yêu cầu mua hàng/i }))

    await waitFor(() => {
      expect(within(dialog).getByText(/PRQ-20261222-ABC123/)).toBeInTheDocument()
    })
    expect(within(dialog).getByRole('link', { name: /xem yêu cầu mua của tôi/i })).toHaveAttribute(
      'href',
      '/khach-hang/yeu-cau-mua',
    )
  })

  it('allows CUSTOMER to view/cancel B2C requests and blocks CUSTOMER from farmer B2C page', async () => {
    const user = userEvent.setup()
    setToken('customer-token')
    let currentPr = { ...MOCK_PR }
    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              user: { id: 50, full_name: 'Nguyễn Khách Lẻ', role: { code: 'CUSTOMER', name: 'Khách hàng cá nhân' } },
              trader_profile: null,
            },
          }),
        )
      }
      if (url.includes('/api/v1/purchase-requests/501/cancel') && init?.method === 'POST') {
        currentPr = { ...currentPr, status: 'cancelled' }
        return Promise.resolve(jsonResponse({ message: 'Đã hủy yêu cầu mua hàng.', data: currentPr }))
      }
      if (url.includes('/api/v1/purchase-requests')) {
        return Promise.resolve(jsonResponse({ data: [currentPr], meta: { current_page: 1, last_page: 1, total: 1 } }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    const { unmount } = renderApp('/khach-hang/yeu-cau-mua')

    await waitFor(() => {
      expect(screen.getAllByText('PRQ-20261222-ABC123').length).toBeGreaterThan(0)
    })

    await user.click(screen.getAllByRole('button', { name: /hủy yêu cầu/i })[0])
    const dialog = await screen.findByRole('dialog')
    await user.click(within(dialog).getByRole('button', { name: /xác nhận hủy/i }))

    await waitFor(() => {
      expect(screen.getAllByText('Đã hủy').length).toBeGreaterThan(0)
    })

    unmount()
    renderApp('/ho-nuoi/yeu-cau-mua')
    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền/i })).toBeInTheDocument()
    })
  })

  it('allows FARMER to respond to incoming B2C purchase requests with validation', async () => {
    const user = userEvent.setup()
    setToken('farmer-token')
    let currentPr = { ...MOCK_PR }
    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              user: { id: 10, full_name: 'Chủ Hộ Xuân Đài', role: { code: 'FARMER', name: 'Hộ nuôi tôm hùm' } },
              trader_profile: null,
            },
          }),
        )
      }
      if (url.includes('/api/v1/purchase-requests/501/respond') && init?.method === 'POST') {
        currentPr = { ...currentPr, status: 'responded', response_note: 'Tôm còn tươi sống, giao sáng mai.' }
        return Promise.resolve(jsonResponse({ message: 'Đã gửi phản hồi tới khách hàng.', data: currentPr }))
      }
      if (url.includes('/api/v1/purchase-requests')) {
        return Promise.resolve(jsonResponse({ data: [currentPr], meta: { current_page: 1, last_page: 1, total: 1 } }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderApp('/ho-nuoi/yeu-cau-mua')

    await waitFor(() => {
      expect(screen.getAllByText('PRQ-20261222-ABC123').length).toBeGreaterThan(0)
    })

    await user.click(screen.getAllByRole('button', { name: /phản hồi/i })[0])
    const dialog = await screen.findByRole('dialog')

    // Too short -> client validation error
    await user.type(within(dialog).getByLabelText(/nội dung phản hồi/i), 'Ok')
    await user.click(within(dialog).getByRole('button', { name: /gửi phản hồi/i }))
    expect(within(dialog).getByText(/tối thiểu 5 ký tự/i)).toBeInTheDocument()

    await user.clear(within(dialog).getByLabelText(/nội dung phản hồi/i))
    await user.type(within(dialog).getByLabelText(/nội dung phản hồi/i), 'Tôm còn tươi sống, giao sáng mai.')
    await user.click(within(dialog).getByRole('button', { name: /gửi phản hồi/i }))

    await waitFor(() => {
      expect(screen.getAllByText('Đã phản hồi').length).toBeGreaterThan(0)
    })
  })
})
