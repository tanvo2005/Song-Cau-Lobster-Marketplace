import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import { FarmerRfqListPage } from '../FarmerRfqListPage'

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
      id: 20,
      full_name: 'Nguyễn Văn Hộ Nuôi',
      email: 'farmer@sclobster.test',
      role: { code: roleCode, name: roleCode },
    },
    traderProfile: null,
    logout: vi.fn(),
    refreshMe: vi.fn(),
  }
}

const SAMPLE_SENT_RFQ = {
  id: 601,
  code: 'RFQ-20261220-FRM001',
  status: 'sent',
  display_status: 'sent',
  is_expired: false,
  requested_quantity_kg: '35.500',
  target_unit_price: 1450000,
  needed_by_date: '2026-12-28',
  deadline_at: '2026-12-27T10:00:00.000000Z',
  viewer_side: 'seller',
  turn: 'seller',
  latest_quotation: null,
  listing: { id: 101, title: 'Tôm hùm bông Xuân Đài', status: 'open' },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 2, name: '500–699g/con' },
  counterparty: {
    type: 'buyer',
    id: 30,
    full_name: 'Trần Thương Lái',
    business_name: 'Hải sản Miền Trung',
  },
}

describe('S4-08 FarmerRfqListPage & QuotationFormModal', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('blocks TRADER and CUSTOMER from /ho-nuoi/rfq via ProtectedRoute', async () => {
    for (const blockedRole of [ROLE_CODES.TRADER, ROLE_CODES.CUSTOMER]) {
      const { unmount } = render(
        <AuthContext.Provider value={makeAuthValue(blockedRole)}>
          <MemoryRouter initialEntries={['/ho-nuoi/rfq']}>
            <Routes>
              <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
                <Route path="/ho-nuoi/rfq" element={<FarmerRfqListPage />} />
              </Route>
              <Route path="/khong-co-quyen" element={<h1>Không có quyền truy cập</h1>} />
            </Routes>
          </MemoryRouter>
        </AuthContext.Provider>,
      )

      expect(await screen.findByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
      unmount()
    }
  })

  it('renders farmer inbox, opens QuotationFormModal, calculates live provisional total, validates, and submits V1 quotation', async () => {
    const user = userEvent.setup()
    let submitted = false

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/rfqs/601/quotations') && init?.method === 'POST') {
        submitted = true
        return Promise.resolve(
          jsonResponse(
            {
              message: 'Đã gửi báo giá thành công.',
              data: { id: 801, rfq_id: 601, version_no: 1, unit_price: 1500000, quantity_kg: '35.500', status: 'sent' },
            },
            201,
          ),
        )
      }
      if (url.includes('/api/v1/rfqs')) {
        return Promise.resolve(
          jsonResponse({
            data: submitted ? [] : [SAMPLE_SENT_RFQ],
            meta: { current_page: 1, last_page: 1, per_page: 20, total: submitted ? 0 : 1 },
          }),
        )
      }
      return Promise.resolve(jsonResponse({ data: [] }))
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.FARMER)}>
        <MemoryRouter initialEntries={['/ho-nuoi/rfq']}>
          <FarmerRfqListPage />
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /hộp yêu cầu báo giá/i })).toBeInTheDocument()
    expect(screen.getAllByText('RFQ-20261220-FRM001').length).toBeGreaterThan(0)
    expect(screen.getAllByText(/Hải sản Miền Trung/i).length).toBeGreaterThan(0)

    const quoteButtons = screen.getAllByRole('button', { name: /^gửi báo giá$/i })
    await user.click(quoteButtons[0])

    const dialog = await screen.findByRole('dialog')

    // Read-only 3-day validity & Q-S4-13 transparency notice
    expect(within(dialog).getByText(/3 ngày kể từ lúc gửi/i)).toBeInTheDocument()
    expect(
      within(dialog).getByText(
        /Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp\. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại\./i,
      ),
    ).toBeInTheDocument()

    // Empty unit_price fails validation and focuses unit_price
    await user.click(within(dialog).getByRole('button', { name: /^gửi báo giá$/i }))
    const priceInput = within(dialog).getByLabelText(/đơn giá đề xuất/i)
    expect(priceInput).toHaveFocus()

    // Fill unit_price & verify live BigInt provisional total: 35.500 * 1,500,000 = 53,250,000 đ
    await user.type(priceInput, '1500000')
    expect(within(dialog).getByText(/53\.250\.000/)).toBeInTheDocument()
    expect(within(dialog).getByText(/khối lượng cân thực tế/i)).toBeInTheDocument()

    await user.type(within(dialog).getByLabelText(/điều kiện giao nhận/i), 'Giao tại bến Xuân Đài')
    await user.type(within(dialog).getByLabelText(/điều kiện thanh toán/i), 'Chuyển khoản ngoại tuyến sau cân')
    await user.type(within(dialog).getByLabelText(/ghi chú/i), 'Tôm khỏe đủ kích cỡ')

    await user.click(within(dialog).getByRole('button', { name: /^gửi báo giá$/i }))

    await waitFor(() => {
      expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    })

    const postCall = fetchSpy.mock.calls.find(
      ([u, opts]) => String(u).includes('/api/v1/rfqs/601/quotations') && opts?.method === 'POST',
    )
    expect(postCall).toBeTruthy()
    const payload = JSON.parse(postCall[1].body)
    expect(payload.unit_price).toBe(1500000)
    expect(payload.quantity_kg).toBe('35.500')
  })

  it('handles error recovery and empty state across status tabs', async () => {
    const user = userEvent.setup()
    let shouldFail = true

    vi.spyOn(globalThis, 'fetch').mockImplementation(() => {
      if (shouldFail) {
        return Promise.resolve(jsonResponse({ message: 'Không thể kết nối máy chủ' }, 500))
      }
      return Promise.resolve(
        jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }),
      )
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.FARMER)}>
        <MemoryRouter initialEntries={['/ho-nuoi/rfq']}>
          <FarmerRfqListPage />
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('alert')).toBeInTheDocument()

    shouldFail = false
    await user.click(screen.getByRole('button', { name: /thử lại/i }))
    expect(await screen.findByText(/chưa có yêu cầu báo giá/i)).toBeInTheDocument()
  })
})
