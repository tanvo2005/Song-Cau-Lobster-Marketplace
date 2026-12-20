import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import { SupplyRoleActionBox } from '../../../discovery/components/SupplyRoleActionBox'
import { TraderRfqListPage } from '../TraderRfqListPage'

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
      id: 30,
      full_name: 'Trần Thương Lái',
      email: 'trader@sclobster.test',
      role: { code: roleCode, name: roleCode },
    },
    traderProfile: { business_name: 'Hải sản Miền Trung' },
    logout: vi.fn(),
    refreshMe: vi.fn(),
  }
}

const SAMPLE_LISTING = {
  id: 101,
  title: 'Tôm hùm bông Xuân Đài loại 1',
  reference_price: 1500000,
  available_quantity_kg: '50.000',
  status: 'open',
  area: { id: 1, name: 'Phường Xuân Đài' },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 2, name: '500–699g/con' },
  farm: { id: 10, name: 'Hộ nuôi Xuân Đài 1', verification_status: 'verified' },
}

const SAMPLE_RFQ = {
  id: 501,
  code: 'RFQ-20261220-TRD001',
  status: 'quoted',
  display_status: 'quoted',
  is_expired: false,
  requested_quantity_kg: '40.000',
  target_unit_price: 1450000,
  needed_by_date: '2026-12-28',
  deadline_at: '2026-12-23T12:00:00.000000Z',
  viewer_side: 'buyer',
  turn: 'buyer',
  latest_quotation: {
    id: 701,
    version_no: 1,
    unit_price: 1480000,
    quantity_kg: '40.000',
    status: 'sent',
  },
  listing: { id: 101, title: 'Tôm hùm bông Xuân Đài loại 1', area: { id: 1, name: 'Phường Xuân Đài' } },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 2, name: '500–699g/con' },
  counterparty: { type: 'seller_farm', id: 10, name: 'Hộ nuôi Xuân Đài 1', verification_status: 'verified' },
}

describe('S4-07 Trader RFQ Create Modal & TraderRfqListPage', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('blocks CUSTOMER and FARMER from /thuong-lai/rfq via ProtectedRoute', async () => {
    for (const blockedRole of [ROLE_CODES.CUSTOMER, ROLE_CODES.FARMER]) {
      const { unmount } = render(
        <AuthContext.Provider value={makeAuthValue(blockedRole)}>
          <MemoryRouter initialEntries={['/thuong-lai/rfq']}>
            <Routes>
              <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.TRADER]} />}>
                <Route path="/thuong-lai/rfq" element={<TraderRfqListPage />} />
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

  it('opens CreateRfqModal from SupplyRoleActionBox, validates client-side & 422 with focus, shows transparency notice & soft over-stock warning, and creates RFQ', async () => {
    const user = userEvent.setup()
    let postAttempt = 0
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/rfqs') && init?.method === 'POST') {
        postAttempt += 1
        if (postAttempt === 1) {
          return Promise.resolve(
            jsonResponse(
              {
                message: 'Dữ liệu không hợp lệ.',
                errors: {
                  requested_quantity_kg: ['Số lượng cần mua phải lớn hơn 0.'],
                },
              },
              422,
            ),
          )
        }
        return Promise.resolve(
          jsonResponse(
            {
              message: 'Đã gửi yêu cầu báo giá thành công.',
              data: { id: 501, code: 'RFQ-20261220-TRD001', status: 'sent' },
            },
            201,
          ),
        )
      }
      return Promise.resolve(jsonResponse({ data: [] }))
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.TRADER)}>
        <MemoryRouter initialEntries={['/nguon-cung/101']}>
          <SupplyRoleActionBox listing={SAMPLE_LISTING} />
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    await user.click(screen.getByRole('button', { name: /gửi yêu cầu báo giá \(rfq\)/i }))
    const dialog = await screen.findByRole('dialog')

    // Mandatory Q-S4-13 transparency notice under note field
    expect(
      within(dialog).getByText(
        /Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp\. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại\./i,
      ),
    ).toBeInTheDocument()

    // Client validation with focus on empty quantity
    await user.click(within(dialog).getByRole('button', { name: /^gửi yêu cầu báo giá$/i }))
    const qtyInput = within(dialog).getByLabelText(/số lượng cần mua/i)
    expect(qtyInput).toHaveFocus()
    expect(fetchSpy).not.toHaveBeenCalled()

    // Over-stock soft warning (does NOT block submission)
    await user.type(qtyInput, '80')
    expect(within(dialog).getByText(/vượt lượng còn lại/i)).toBeInTheDocument()

    // First submit gets 422 and moves focus back to rejected field
    await user.click(within(dialog).getByRole('button', { name: /^gửi yêu cầu báo giá$/i }))
    expect(await within(dialog).findByText(/số lượng cần mua phải lớn hơn 0/i)).toBeInTheDocument()
    await waitFor(() => {
      expect(qtyInput).toHaveFocus()
    })

    // Fill optional fields and succeed 201
    await user.clear(qtyInput)
    await user.type(qtyInput, '40.5')
    await user.type(within(dialog).getByLabelText(/đơn giá mong muốn/i), '1450000')
    await user.type(within(dialog).getByLabelText(/ghi chú/i), 'Cần giao sáng sớm tại bến Xuân Đài')
    await user.click(within(dialog).getByRole('button', { name: /^gửi yêu cầu báo giá$/i }))

    expect(await within(dialog).findByText(/RFQ-20261220-TRD001/i)).toBeInTheDocument()
    const sentBody = JSON.parse(fetchSpy.mock.calls[1][1].body)
    expect(sentBody.listing_id).toBe(101)
    expect(sentBody.requested_quantity_kg).toBe('40.5')
    expect(sentBody.target_unit_price).toBe(1450000)
  })

  it('renders TraderRfqListPage with loading, data, status filter tabs, empty state, and error retry', async () => {
    const user = userEvent.setup()
    let mode = 'data'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (mode === 'error') {
        return Promise.resolve(jsonResponse({ message: 'Lỗi máy chủ' }, 500))
      }
      if (url.includes('status=accepted')) {
        return Promise.resolve(
          jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 } }),
        )
      }
      return Promise.resolve(
        jsonResponse({
          data: [SAMPLE_RFQ],
          meta: { current_page: 1, last_page: 2, per_page: 20, total: 21 },
        }),
      )
    })

    render(
      <AuthContext.Provider value={makeAuthValue(ROLE_CODES.TRADER)}>
        <MemoryRouter initialEntries={['/thuong-lai/rfq']}>
          <TraderRfqListPage />
        </MemoryRouter>
      </AuthContext.Provider>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: /yêu cầu báo giá của tôi/i })).toBeInTheDocument()
    expect(screen.getAllByText('RFQ-20261220-TRD001').length).toBeGreaterThan(0)
    expect(screen.getAllByText(/1\.480\.000/).length).toBeGreaterThan(0)

    // Switch to accepted tab -> honest empty state with link to /nguon-cung
    await user.click(screen.getByRole('tab', { name: /đã chấp nhận/i }))
    expect(await screen.findByText(/chưa có yêu cầu báo giá/i)).toBeInTheDocument()
    const discoverLinks = screen.getAllByRole('link', { name: /khám phá nguồn cung/i })
    expect(discoverLinks.some((el) => el.getAttribute('href') === '/nguon-cung')).toBe(true)

    // Error state & retry
    mode = 'error'
    await user.click(screen.getByRole('tab', { name: /đến lượt bạn/i }))
    expect(await screen.findByRole('alert')).toBeInTheDocument()

    mode = 'data'
    await user.click(screen.getByRole('button', { name: /thử lại/i }))
    await waitFor(() => {
      expect(screen.getAllByText('RFQ-20261220-TRD001').length).toBeGreaterThan(0)
    })
    expect(fetchSpy.mock.calls.some(([u]) => String(u).includes('status=quoted'))).toBe(true)
  })
})
