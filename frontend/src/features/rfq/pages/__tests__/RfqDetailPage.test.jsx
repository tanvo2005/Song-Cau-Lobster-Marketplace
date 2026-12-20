import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { RfqDetailPage } from '../RfqDetailPage'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function makeAuthValue(roleCode = ROLE_CODES.TRADER) {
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
    traderProfile: roleCode === ROLE_CODES.TRADER ? { business_name: 'Hải sản Miền Trung' } : null,
    logout: vi.fn(),
    refreshMe: vi.fn(),
  }
}

const MULTI_VERSION_RFQ_BUYER_TURN = {
  id: 901,
  code: 'RFQ-20261220-NEG001',
  status: 'quoted',
  display_status: 'quoted',
  is_expired: false,
  requested_quantity_kg: '50.000',
  target_unit_price: 1400000,
  needed_by_date: '2026-12-28',
  deadline_at: '2026-12-23T12:00:00.000000Z',
  close_reason: null,
  closed_at: null,
  closed_by_side: null,
  note: 'Cần giao sáng sớm',
  viewer_side: 'buyer',
  turn: 'buyer',
  can_view_contact: false,
  agreement: null,
  listing: {
    id: 101,
    title: 'Tôm hùm bông Xuân Đài',
    reference_price: 1500000,
    available_quantity_kg: '80.000',
    status: 'open',
    area: { id: 1, name: 'Phường Xuân Đài' },
  },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 2, name: '500–699g/con' },
  counterparty: { type: 'seller_farm', id: 10, name: 'Hộ nuôi Xuân Đài 1', verification_status: 'verified' },
  quotations: [
    {
      id: 1,
      rfq_id: 901,
      version_no: 1,
      proposer_side: 'seller',
      unit_price: 1500000,
      quantity_kg: '50.000',
      delivery_terms: 'Giao tại bến',
      payment_terms: 'Chuyển khoản ngoại tuyến',
      delivery_date: '2026-12-28',
      note: 'Giá đầu V1',
      status: 'countered',
      proposed_by: { id: 20, full_name: 'Nguyễn Hộ Nuôi' },
      created_at: '2026-12-20T08:00:00.000000Z',
    },
    {
      id: 2,
      rfq_id: 901,
      version_no: 2,
      proposer_side: 'buyer',
      unit_price: 1420000,
      quantity_kg: '50.000',
      delivery_terms: 'Giao tại bến',
      payment_terms: 'Chuyển khoản ngoại tuyến',
      delivery_date: '2026-12-28',
      note: 'Đề xuất lại V2',
      status: 'countered',
      proposed_by: { id: 30, full_name: 'Trần Thương Lái' },
      created_at: '2026-12-20T09:00:00.000000Z',
    },
    {
      id: 3,
      rfq_id: 901,
      version_no: 3,
      proposer_side: 'seller',
      unit_price: 1460000,
      quantity_kg: '50.000',
      delivery_terms: 'Giao sáng sớm 5h',
      payment_terms: 'Chuyển khoản ngoại tuyến sau cân',
      delivery_date: '2026-12-28',
      note: 'Chốt giá V3',
      status: 'sent',
      proposed_by: { id: 20, full_name: 'Nguyễn Hộ Nuôi' },
      created_at: '2026-12-20T10:00:00.000000Z',
    },
  ],
}

const ACCEPTED_RFQ = {
  ...MULTI_VERSION_RFQ_BUYER_TURN,
  status: 'accepted',
  display_status: 'accepted',
  turn: null,
  can_view_contact: true,
  agreement: {
    quotation_id: 3,
    version_no: 3,
    unit_price: 1460000,
    quantity_kg: '50.000',
    estimated_total_vnd: '73000000',
    delivery_terms: 'Giao sáng sớm 5h',
    payment_terms: 'Chuyển khoản ngoại tuyến sau cân',
    delivery_date: '2026-12-28',
    proposed_by_side: 'seller',
    confirmed_by_side: 'buyer',
    confirmed_at: '2026-12-20T11:00:00.000000Z',
  },
  quotations: MULTI_VERSION_RFQ_BUYER_TURN.quotations.map((q) =>
    q.id === 3 ? { ...q, status: 'accepted' } : q,
  ),
}

describe('S4-09 RfqDetailPage (Negotiation, Confirm, Contact, Concurrency 409, Terminal)', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('renders immutable V1..V3 timeline with ZERO edit/delete buttons, allows receiver to confirm via irreversible modal, and reveals partner contact after agreement', async () => {
    const user = userEvent.setup()
    let currentRfq = MULTI_VERSION_RFQ_BUYER_TURN

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/quotations/3/confirm') && init?.method === 'POST') {
        currentRfq = ACCEPTED_RFQ
        return Promise.resolve(jsonResponse({ message: 'Đã chốt thỏa thuận.', data: ACCEPTED_RFQ }))
      }
      if (url.includes('/api/v1/rfqs/901/contact')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              rfq_id: 901,
              rfq_code: 'RFQ-20261220-NEG001',
              viewer_side: 'buyer',
              partner_side: 'seller',
              full_name: 'Nguyễn Hộ Nuôi',
              farm_name: 'Hộ nuôi Xuân Đài 1',
              phone: '0905888999',
            },
          }),
        )
      }
      if (url.includes('/api/v1/rfqs/901')) {
        return Promise.resolve(jsonResponse({ data: currentRfq }))
      }
      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.TRADER)}>
        <MemoryRouter initialEntries={['/thuong-lai/rfq/901']}>
          <Routes>
            <Route path="/thuong-lai/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.TRADER} />} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /RFQ-20261220-NEG001/i })).toBeInTheDocument()
    expect(screen.getByText(/V1 · Hộ nuôi/i)).toBeInTheDocument()
    expect(screen.getByText(/V2 · Thương lái/i)).toBeInTheDocument()
    expect(screen.getByText(/V3 · Hộ nuôi/i)).toBeInTheDocument()

    // Immutable versions: NO edit or delete buttons on versions
    expect(screen.queryByRole('button', { name: /sửa phiên bản|xóa phiên bản/i })).not.toBeInTheDocument()

    // Receiver sees all 3 actions
    const confirmBtn = screen.getByRole('button', { name: /chấp nhận thỏa thuận/i })
    expect(screen.getByRole('button', { name: /đề xuất điều chỉnh/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /từ chối đề xuất/i })).toBeInTheDocument()

    // Click confirm -> irreversible commitment modal with full summary
    await user.click(confirmBtn)
    const modal = await screen.findByRole('dialog')
    expect(within(modal).getByText(/không thể hoàn tác/i)).toBeInTheDocument()
    expect(within(modal).getByText(/73\.000\.000/)).toBeInTheDocument()

    await user.click(within(modal).getByRole('button', { name: /xác nhận chốt thỏa thuận/i }))

    // Agreement banner + View Partner Contact (Q-S4-7)
    expect(await screen.findByText(/thỏa thuận đã được chốt/i)).toBeInTheDocument()
    const contactBtn = screen.getByRole('button', { name: /xem thông tin liên hệ đối tác/i })
    await user.click(contactBtn)

    expect(await screen.findByText('0905888999')).toBeInTheDocument()
    expect(fetchSpy.mock.calls.some(([u]) => String(u).includes('/api/v1/rfqs/901/contact'))).toBe(true)
  })

  it('hides accept button for the sender of the latest version (no self-acceptance)', async () => {
    const sellerWaitingRfq = {
      ...MULTI_VERSION_RFQ_BUYER_TURN,
      viewer_side: 'seller',
      turn: 'buyer',
    }

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(jsonResponse({ data: sellerWaitingRfq }))

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.FARMER)}>
        <MemoryRouter initialEntries={['/ho-nuoi/rfq/901']}>
          <Routes>
            <Route path="/ho-nuoi/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.FARMER} />} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByText(/đã gửi đề xuất phiên bản V3/i)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /chấp nhận thỏa thuận/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /đề xuất điều chỉnh/i })).not.toBeInTheDocument()
  })

  it('reloads latest state on 409 concurrency conflict and locks actions on terminal or 404 states', async () => {
    const user = userEvent.setup()
    let getCount = 0
    const cancelledRfq = {
      ...MULTI_VERSION_RFQ_BUYER_TURN,
      status: 'cancelled',
      display_status: 'cancelled',
      turn: null,
      close_reason: 'Thay đổi kế hoạch thu mua',
    }

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/quotations/3/confirm') && init?.method === 'POST') {
        return Promise.resolve(jsonResponse({ message: 'Đề xuất đã được cập nhật bởi đối tác.' }, 409))
      }
      if (url.includes('/api/v1/rfqs/901')) {
        getCount += 1
        return Promise.resolve(jsonResponse({ data: getCount === 1 ? MULTI_VERSION_RFQ_BUYER_TURN : cancelledRfq }))
      }
      return Promise.resolve(jsonResponse({ message: 'Không tìm thấy dữ liệu yêu cầu.' }, 404))
    })

    const { unmount } = render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.TRADER)}>
        <MemoryRouter initialEntries={['/thuong-lai/rfq/901']}>
          <Routes>
            <Route path="/thuong-lai/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.TRADER} />} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    await user.click(await screen.findByRole('button', { name: /chấp nhận thỏa thuận/i }))
    const modal = await screen.findByRole('dialog')
    await user.click(within(modal).getByRole('button', { name: /xác nhận chốt thỏa thuận/i }))

    expect(await screen.findByRole('alert')).toHaveTextContent(/đề xuất đã được cập nhật/i)
    await waitFor(() => {
      expect(screen.getByText(/Thay đổi kế hoạch thu mua/i)).toBeInTheDocument()
    })
    expect(screen.queryByRole('button', { name: /chấp nhận thỏa thuận/i })).not.toBeInTheDocument()

    unmount()

    // 404 IDOR check
    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.TRADER)}>
        <MemoryRouter initialEntries={['/thuong-lai/rfq/99999']}>
          <Routes>
            <Route path="/thuong-lai/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.TRADER} />} />
          </Routes>
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByText(/không tìm thấy yêu cầu báo giá/i)).toBeInTheDocument()
  })
})
