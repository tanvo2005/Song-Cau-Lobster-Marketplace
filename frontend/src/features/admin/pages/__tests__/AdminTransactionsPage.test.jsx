import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import ForbiddenPage from '../../../../pages/ForbiddenPage'
import { httpClient } from '../../../../lib/httpClient'
import { AdminTransactionsPage } from '../AdminTransactionsPage'

vi.mock('../../../../lib/httpClient', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    httpClient: {
      ...actual.httpClient,
      get: vi.fn(),
      post: vi.fn(),
      patch: vi.fn(),
      delete: vi.fn(),
    },
  }
})

function renderTransactionsPage({ roleCode = ROLE_CODES.ADMIN } = {}) {
  const authValue = {
    user: { id: 99, full_name: 'Admin Sông Cầu', role: { code: roleCode }, status: 'active' },
    status: AUTH_STATUS.AUTHENTICATED,
    isAuthenticated: true,
    isBootstrapping: false,
    login: vi.fn(),
    logout: vi.fn(),
    refreshUser: vi.fn(),
  }

  return render(
    <AuthContext.Provider value={authValue}>
      <MemoryRouter initialEntries={['/admin/giao-dich']}>
        <Routes>
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
            <Route path="/admin/giao-dich" element={<AdminTransactionsPage />} />
          </Route>
        </Routes>
      </MemoryRouter>
    </AuthContext.Provider>,
  )
}

const SAMPLE_ADMIN_RFQ = {
  id: 55,
  code: 'RFQ-20261220-ADM055',
  status: 'accepted',
  display_status: 'accepted',
  is_expired: false,
  requested_quantity_kg: '40.000',
  target_unit_price: 1450000,
  deadline_at: null,
  note: 'Giao sáng sớm tại cảng Xuân Đài',
  close_reason: null,
  closed_at: null,
  closed_by_side: null,
  seller_farm: { id: 7, name: 'Hộ nuôi Xuân Đài 1', area: { id: 1, name: 'Phường Xuân Đài' } },
  buyer: { display_name: 'Trần Thương Lái', business_name: 'Vựa Biển Đông' },
  listing: { id: 31, title: 'Tôm hùm bông loại 1', status: 'open' },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 1, name: 'Loại 1' },
  quotations: [
    {
      id: 101,
      version_no: 1,
      proposer_side: 'seller',
      proposer_display_name: 'Nguyễn Hộ Nuôi',
      unit_price: 1500000,
      quantity_kg: '40.000',
      delivery_terms: 'Giao tại bến Xuân Đài',
      payment_terms: 'Chuyển khoản sau cân',
      delivery_date: '2026-12-25',
      note: 'Báo giá đầu V1',
      status: 'countered',
      created_at: '2026-12-19T08:00:00.000000Z',
    },
    {
      id: 102,
      version_no: 2,
      proposer_side: 'buyer',
      proposer_display_name: 'Trần Thương Lái',
      unit_price: 1460000,
      quantity_kg: '40.000',
      delivery_terms: 'Giao sáng sớm 5h',
      payment_terms: 'Chuyển khoản sau cân',
      delivery_date: '2026-12-25',
      note: 'Chốt giá V2',
      status: 'accepted',
      created_at: '2026-12-19T10:00:00.000000Z',
    },
  ],
  agreement: {
    quotation_id: 102,
    version_no: 2,
    unit_price: 1460000,
    quantity_kg: '40.000',
    estimated_total_vnd: 58400000,
    delivery_terms: 'Giao sáng sớm 5h',
    payment_terms: 'Chuyển khoản sau cân',
    delivery_date: '2026-12-25',
    proposed_by_side: 'buyer',
    confirmed_by_side: 'seller',
    confirmed_at: '2026-12-19T11:00:00.000000Z',
  },
  timeline: [
    { event: 'rfq.created', occurred_at: '2026-12-19T07:00:00.000000Z', actor_side: 'buyer', summary: 'Thương lái gửi yêu cầu báo giá RFQ-20261220-ADM055.' },
    { event: 'quotation.confirm', occurred_at: '2026-12-19T11:00:00.000000Z', actor_side: 'seller', summary: 'Hai bên chốt thỏa thuận thương lượng.' },
  ],
  updated_at: '2026-12-19T11:00:00.000000Z',
}

describe('AdminTransactionsPage (S4-A2 — Read-Only RFQ Monitoring)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('blocks non-admin users to /khong-co-quyen', async () => {
    renderTransactionsPage({ roleCode: ROLE_CODES.CUSTOMER })
    expect(await screen.findByRole('heading', { name: /Không có quyền truy cập/i })).toBeInTheDocument()
    expect(httpClient.get).not.toHaveBeenCalled()
  })

  it('displays read-only banner, filters by code/status, opens full version timeline with ZERO write buttons', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockResolvedValueOnce({
        data: [SAMPLE_ADMIN_RFQ],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({
        data: [SAMPLE_ADMIN_RFQ],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: SAMPLE_ADMIN_RFQ })

    renderTransactionsPage()

    expect(await screen.findByRole('heading', { level: 1, name: /Giám sát giao dịch/i })).toBeInTheDocument()
    expect(screen.getAllByText(/Chỉ xem/i).length).toBeGreaterThan(0)
    expect(await screen.findAllByText('RFQ-20261220-ADM055')).not.toHaveLength(0)

    // Lọc theo mã RFQ
    const codeInput = screen.getByLabelText(/Tìm mã RFQ/i)
    await user.type(codeInput, 'ADM055')
    await user.click(screen.getByRole('button', { name: /Áp dụng lọc/i }))

    await waitFor(() => {
      expect(httpClient.get).toHaveBeenLastCalledWith(expect.stringContaining('code=ADM055'))
    })

    // Mở chi tiết dòng thời gian các phiên bản
    const viewBtns = screen.getAllByRole('button', { name: /Xem chi tiết/i })
    await user.click(viewBtns[0])

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/V1 · Hộ nuôi/i)).toBeInTheDocument()
    expect(within(dialog).getByText(/V2 · Thương lái/i)).toBeInTheDocument()
    expect(within(dialog).getByText(/Giao sáng sớm 5h/i)).toBeInTheDocument()
    expect(within(dialog).getByText(/58\.400\.000/)).toBeInTheDocument()

    // Tuyệt đối KHÔNG có nút ghi nào
    expect(within(dialog).queryByRole('button', { name: /Chấp nhận|Từ chối|Hủy|Xóa|Sửa|Đề xuất/i })).not.toBeInTheDocument()
    expect(httpClient.post).not.toHaveBeenCalled()
    expect(httpClient.patch).not.toHaveBeenCalled()
    expect(httpClient.delete).not.toHaveBeenCalled()
  })

  it('handles error recovery and honest empty state', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockRejectedValueOnce(new Error('Lỗi tải dữ liệu giao dịch.'))
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    renderTransactionsPage()
    expect(await screen.findByText(/Lỗi tải dữ liệu giao dịch/i)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /Thử lại/i }))
    expect(await screen.findByText(/Chưa có yêu cầu báo giá nào/i)).toBeInTheDocument()
  })
})
