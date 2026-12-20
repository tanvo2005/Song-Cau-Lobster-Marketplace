import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STATUS, ROLE_CODES } from '../../../../constants/auth'
import { AuthContext } from '../../../auth/context/authContextStore'
import { ProtectedRoute } from '../../../auth'
import ForbiddenPage from '../../../../pages/ForbiddenPage'
import { httpClient } from '../../../../lib/httpClient'
import { AdminVerificationQueuePage } from '../AdminVerificationQueuePage'

vi.mock('../../../../lib/httpClient', async (importOriginal) => {
  const actual = await importOriginal()
  return {
    ...actual,
    httpClient: {
      ...actual.httpClient,
      get: vi.fn(),
      post: vi.fn(),
      getBlob: vi.fn(),
    },
  }
})

function renderAdminPage({ roleCode = ROLE_CODES.ADMIN, initialPath = '/admin/xac-minh' } = {}) {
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
      <MemoryRouter initialEntries={[initialPath]}>
        <Routes>
          <Route path="/khong-co-quyen" element={<ForbiddenPage />} />
          <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
            <Route path="/admin/xac-minh" element={<AdminVerificationQueuePage />} />
          </Route>
        </Routes>
      </MemoryRouter>
    </AuthContext.Provider>,
  )
}

const SAMPLE_PENDING_REQUEST = {
  id: 15,
  farm_id: 7,
  status: 'pending',
  submitted_at: '2026-12-19T08:00:00.000000Z',
  reviewed_at: null,
  review_note: null,
  farm: {
    id: 7,
    name: 'Hộ nuôi Xuân Đài',
    representative_name: 'Nguyễn Văn Nuôi',
    verification_status: 'pending',
    area: { id: 1, name: 'Phường Xuân Đài' },
  },
  documents: [
    {
      id: 41,
      doc_type: 'id_card',
      original_name: 'cccd_mat_truoc.png',
      mime_type: 'image/png',
      size_bytes: 120400,
      download_url: '/api/v1/verification-documents/41/download',
    },
  ],
}

describe('AdminVerificationQueuePage (S2-14a)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:mock-doc-url')
    globalThis.URL.revokeObjectURL = vi.fn()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('redirects non-admin roles to /khong-co-quyen', async () => {
    renderAdminPage({ roleCode: ROLE_CODES.FARMER })
    expect(await screen.findByRole('heading', { name: /Không có quyền truy cập/i })).toBeInTheDocument()
    expect(httpClient.get).not.toHaveBeenCalled()
  })

  it('shows loading state, renders pending queue, downloads private doc via Blob URL, and approves request', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockResolvedValueOnce({
        data: [SAMPLE_PENDING_REQUEST],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: SAMPLE_PENDING_REQUEST })
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    httpClient.getBlob.mockResolvedValueOnce({
      blob: new Blob(['png-bytes'], { type: 'image/png' }),
      contentType: 'image/png',
      filename: 'cccd_mat_truoc.png',
    })
    httpClient.post.mockResolvedValueOnce({
      data: { ...SAMPLE_PENDING_REQUEST, status: 'approved' },
      message: 'Phê duyệt hồ sơ xác minh thành công.',
    })

    renderAdminPage()

    expect(await screen.findByRole('heading', { level: 1, name: /Duyệt hồ sơ xác minh/i })).toBeInTheDocument()
    expect(await screen.findAllByText('Hộ nuôi Xuân Đài')).not.toHaveLength(0)

    // Mở chi tiết hồ sơ
    const viewButtons = screen.getAllByRole('button', { name: /Xem & xét duyệt/i })
    await user.click(viewButtons[0])

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByText(/nhật ký kiểm toán/i)).toBeInTheDocument()
    expect(dialog.textContent).not.toContain('storage/app/private')

    // Tải tài liệu riêng tư qua Blob URL và thu hồi object URL
    const dlBtn = within(dialog).getByRole('button', { name: /Tải tài liệu/i })
    await user.click(dlBtn)
    await waitFor(() => {
      expect(httpClient.getBlob).toHaveBeenCalledWith(
        '/api/v1/verification-documents/41/download',
        expect.any(Object),
      )
      expect(globalThis.URL.createObjectURL).toHaveBeenCalledTimes(1)
      expect(globalThis.URL.revokeObjectURL).toHaveBeenCalledWith('blob:mock-doc-url')
    })

    // Phê duyệt hồ sơ
    const approveBtn = within(dialog).getByRole('button', { name: /Phê duyệt hộ nuôi/i })
    await user.click(approveBtn)

    await waitFor(() => {
      expect(httpClient.post).toHaveBeenCalledWith('/api/v1/admin/verification-requests/15/approve', {
        review_note: null,
      })
    })
    expect(await screen.findByText(/Phê duyệt hồ sơ xác minh thành công/i)).toBeInTheDocument()
  })

  it('validates mandatory reject reason (5..500 chars), focuses invalid field, and submits reject', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockResolvedValueOnce({
        data: [SAMPLE_PENDING_REQUEST],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
      })
      .mockResolvedValueOnce({ data: SAMPLE_PENDING_REQUEST })
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    httpClient.post.mockResolvedValueOnce({
      data: { ...SAMPLE_PENDING_REQUEST, status: 'rejected', review_note: 'Ảnh CCCD bị mờ góc phải' },
      message: 'Đã từ chối hồ sơ xác minh.',
    })

    renderAdminPage()
    const viewButtons = await screen.findAllByRole('button', { name: /Xem & xét duyệt/i })
    await user.click(viewButtons[0])

    const dialog = await screen.findByRole('dialog')
    const noteInput = within(dialog).getByLabelText(/Ghi chú xét duyệt/i)
    await user.type(noteInput, 'Mờ')

    const rejectBtn = within(dialog).getByRole('button', { name: /Từ chối hồ sơ/i })
    await user.click(rejectBtn)

    expect(await within(dialog).findByText(/tối thiểu 5 ký tự/i)).toBeInTheDocument()
    expect(document.activeElement).toBe(noteInput)
    expect(httpClient.post).not.toHaveBeenCalled()

    await user.clear(noteInput)
    await user.type(noteInput, 'Ảnh CCCD bị mờ góc phải')
    await user.click(rejectBtn)

    await waitFor(() => {
      expect(httpClient.post).toHaveBeenCalledWith('/api/v1/admin/verification-requests/15/reject', {
        review_note: 'Ảnh CCCD bị mờ góc phải',
      })
    })
  })

  it('renders error state with retry recovery and honest empty state', async () => {
    const user = userEvent.setup()
    httpClient.get
      .mockRejectedValueOnce(new Error('Không thể kết nối máy chủ.'))
      .mockResolvedValueOnce({
        data: [],
        meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
      })

    renderAdminPage()
    expect(await screen.findByText(/Không thể kết nối máy chủ/i)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /Thử lại/i }))
    expect(await screen.findByText(/Chưa có hồ sơ xác minh nào/i)).toBeInTheDocument()
  })
})
