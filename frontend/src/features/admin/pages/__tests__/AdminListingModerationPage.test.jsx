import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import ForbiddenPage from '../../../../pages/ForbiddenPage'
import { httpClient } from '../../../../lib/httpClient'
import { AdminListingModerationPage } from '../AdminListingModerationPage'

vi.mock('../../../../lib/httpClient', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    httpClient: {
      ...actual.httpClient,
      get: vi.fn(),
      post: vi.fn(),
    },
  }
})

function renderModerationPage({ roleCode = ROLE_CODES.ADMIN } = {}) {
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
      <MemoryRouter initialEntries={['/admin/kiem-duyet-tin']}>
        <Routes>
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
            <Route path="/admin/kiem-duyet-tin" element={<AdminListingModerationPage />} />
          </Route>
        </Routes>
      </MemoryRouter>
    </AuthContext.Provider>,
  )
}

const SAMPLE_LISTING = {
  id: 31,
  title: 'Tôm hùm bông loại 1 Xuân Đài',
  description: 'Tôm khỏe, nuôi lồng bè sạch.',
  status: 'pending_review',
  reference_price: 1550000,
  expected_quantity_kg: '60.000',
  available_quantity_kg: '50.000',
  farm: { id: 7, name: 'Hộ nuôi Xuân Đài', verification_status: 'verified' },
  area: { id: 1, name: 'Phường Xuân Đài' },
  species: { id: 1, name: 'Tôm hùm bông' },
  size_grade: { id: 1, name: 'Loại 1 (700g - 1kg)' },
  images: [{ id: 101, url: 'http://localhost:8000/storage/supply-images/31/cover.jpg', is_cover: true }],
  reviews: [
    {
      id: 5,
      action: 'reject',
      reason: 'Thiếu ảnh thực tế rõ nét',
      admin: { id: 99, full_name: 'Admin Sông Cầu' },
      created_at: '2026-12-18T10:00:00.000000Z',
    },
  ],
  updated_at: '2026-12-19T09:00:00.000000Z',
}

describe('AdminListingModerationPage (S2-14b)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('blocks non-admin users to /khong-co-quyen', async () => {
    renderModerationPage({ roleCode: ROLE_CODES.TRADER })
    expect(await screen.findByRole('heading', { name: /Không có quyền truy cập/i })).toBeInTheDocument()
    expect(httpClient.get).not.toHaveBeenCalled()
  })

  it('renders pending_review queue, shows detail with reviews history, and approves listing', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockResolvedValueOnce({
        data: [SAMPLE_LISTING],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: SAMPLE_LISTING })
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    httpClient.post.mockResolvedValueOnce({
      data: { ...SAMPLE_LISTING, status: 'open' },
      message: 'Đã duyệt tin đăng nguồn cung.',
    })

    renderModerationPage()
    expect(await screen.findByRole('heading', { level: 1, name: /Kiểm duyệt tin đăng nguồn cung/i })).toBeInTheDocument()
    expect(await screen.findAllByText('Tôm hùm bông loại 1 Xuân Đài')).not.toHaveLength(0)

    const viewBtns = screen.getAllByRole('button', { name: /Xem & kiểm duyệt/i })
    await user.click(viewBtns[0])

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/Thiếu ảnh thực tế rõ nét/i)).toBeInTheDocument()

    await user.click(within(dialog).getByRole('button', { name: /Duyệt tin/i }))

    await waitFor(() => {
      expect(httpClient.post).toHaveBeenCalledWith('/api/v1/admin/supply-listings/31/approve', {
        reason: null,
      })
    })
    expect(await screen.findByText(/Đã duyệt tin đăng nguồn cung/i)).toBeInTheDocument()
  })

  it('validates mandatory reason on reject and supports hide/unhide actions by listing status', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockResolvedValueOnce({
        data: [{ ...SAMPLE_LISTING, status: 'hidden' }],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: { ...SAMPLE_LISTING, status: 'hidden' } })
      .mockResolvedValueOnce({
        data: [{ ...SAMPLE_LISTING, status: 'open' }],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: { ...SAMPLE_LISTING, status: 'open' } })
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    httpClient.post
      .mockResolvedValueOnce({ data: { ...SAMPLE_LISTING, status: 'open' }, message: 'Đã gỡ ẩn tin đăng.' })
      .mockResolvedValueOnce({ data: { ...SAMPLE_LISTING, status: 'hidden' }, message: 'Đã ẩn tin đăng.' })

    renderModerationPage()
    const btns1 = await screen.findAllByRole('button', { name: /Xem chi tiết/i })
    await user.click(btns1[0])

    const dialog1 = await screen.findByRole('dialog')
    await user.click(within(dialog1).getByRole('button', { name: /Gỡ ẩn tin/i }))

    await waitFor(() => {
      expect(httpClient.post).toHaveBeenCalledWith('/api/v1/admin/supply-listings/31/unhide', {
        reason: null,
      })
    })

    const btns2 = await screen.findAllByRole('button', { name: /Xem chi tiết/i })
    await user.click(btns2[0])

    const dialog2 = await screen.findByRole('dialog')
    const reasonInput = within(dialog2).getByLabelText(/Lý do kiểm duyệt/i)
    await user.type(reasonInput, '123')
    await user.click(within(dialog2).getByRole('button', { name: /Ẩn tin đăng/i }))

    expect(await within(dialog2).findByText(/tối thiểu 5 ký tự/i)).toBeInTheDocument()
    expect(document.activeElement).toBe(reasonInput)

    await user.clear(reasonInput)
    await user.type(reasonInput, 'Tin vi phạm quy định đăng tải')
    await user.click(within(dialog2).getByRole('button', { name: /Ẩn tin đăng/i }))

    await waitFor(() => {
      expect(httpClient.post).toHaveBeenCalledWith('/api/v1/admin/supply-listings/31/hide', {
        reason: 'Tin vi phạm quy định đăng tải',
      })
    })
  })
})
