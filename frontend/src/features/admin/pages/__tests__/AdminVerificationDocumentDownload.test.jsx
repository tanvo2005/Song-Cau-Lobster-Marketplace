import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { AdminVerificationQueuePage } from '../AdminVerificationQueuePage'

const BASE = 'http://localhost:8000/api/v1'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

const ADMIN_ME = {
  data: {
    user: { id: 99, full_name: 'Admin Sông Cầu', role: { code: 'ADMIN', name: 'Quản trị viên' }, status: 'active' },
    trader_profile: null,
  },
}

const SAMPLE_REQUEST = {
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

describe('AdminVerificationQueuePage real Blob download contract (real httpClient + fetch mock)', () => {
  beforeEach(() => {
    setToken('admin-doc-download-token')
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:admin-doc-41')
    globalThis.URL.revokeObjectURL = vi.fn()
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('calls exact single-/api/v1 download URL, passes real Blob to createObjectURL, revokes URL, and allows retry after error', async () => {
    const user = userEvent.setup()
    let downloadAttempt = 0
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((url) => {
      const urlStr = String(url)
      if (urlStr === `${BASE}/me`) {
        return Promise.resolve(jsonResponse(ADMIN_ME))
      }
      if (urlStr === `${BASE}/admin/verification-requests?status=pending&page=1&per_page=20`) {
        return Promise.resolve(jsonResponse({ data: [SAMPLE_REQUEST], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } }))
      }
      if (urlStr === `${BASE}/admin/verification-requests/15`) {
        return Promise.resolve(jsonResponse({ data: SAMPLE_REQUEST }))
      }
      if (urlStr === `${BASE}/verification-documents/41/download`) {
        downloadAttempt += 1
        if (downloadAttempt === 1) {
          return Promise.resolve(jsonResponse({ message: 'Tạm thời không thể tải tệp.' }, 500))
        }
        return Promise.resolve(
          new Response(new Blob(['png-bytes'], { type: 'image/png' }), {
            status: 200,
            headers: { 'Content-Type': 'image/png' },
          }),
        )
      }
      return Promise.resolve(jsonResponse({ message: `Unexpected URL: ${urlStr}` }, 404))
    })

    const { unmount } = render(
      <MemoryRouter initialEntries={['/admin/xac-minh']}>
        <AuthProvider>
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
              <Route path="/admin/xac-minh" element={<AdminVerificationQueuePage />} />
            </Route>
          </Routes>
        </AuthProvider>
      </MemoryRouter>,
    )

    const openButtons = await screen.findAllByRole('button', { name: /Xem & xét duyệt/i })
    await user.click(openButtons[0])

    const dialog = await screen.findByRole('dialog')
    const downloadBtn = within(dialog).getByRole('button', { name: /Tải tài liệu/i })

    // Attempt 1 -> server 500 -> shows error message and allows retry
    await user.click(downloadBtn)
    expect(await within(dialog).findByText('Tạm thời không thể tải tệp.')).toBeInTheDocument()

    // Attempt 2 -> succeeds with real Blob -> createObjectURL receives Blob, revokeObjectURL called
    await user.click(downloadBtn)
    await waitFor(() => {
      expect(globalThis.URL.createObjectURL).toHaveBeenCalledTimes(1)
    })
    const passedBlob = globalThis.URL.createObjectURL.mock.calls[0][0]
    expect(passedBlob).toBeInstanceOf(Blob)
    await waitFor(() => {
      expect(globalThis.URL.revokeObjectURL).toHaveBeenCalledWith('blob:admin-doc-41')
    })
    expect(fetchSpy).toHaveBeenCalledWith(
      `${BASE}/verification-documents/41/download`,
      expect.objectContaining({ method: 'GET' }),
    )

    unmount()
  })

  it('revokes active Blob URL immediately on unmount before deferred cleanup timer fires', async () => {
    const user = userEvent.setup()
    vi.spyOn(globalThis, 'fetch').mockImplementation((url) => {
      const urlStr = String(url)
      if (urlStr === `${BASE}/me`) {
        return Promise.resolve(jsonResponse(ADMIN_ME))
      }
      if (urlStr === `${BASE}/admin/verification-requests?status=pending&page=1&per_page=20`) {
        return Promise.resolve(jsonResponse({ data: [SAMPLE_REQUEST], meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 } }))
      }
      if (urlStr === `${BASE}/admin/verification-requests/15`) {
        return Promise.resolve(jsonResponse({ data: SAMPLE_REQUEST }))
      }
      if (urlStr === `${BASE}/verification-documents/41/download`) {
        return Promise.resolve(
          new Response(new Blob(['png-bytes'], { type: 'image/png' }), {
            status: 200,
            headers: { 'Content-Type': 'image/png' },
          }),
        )
      }
      return Promise.resolve(jsonResponse({ message: `Unexpected URL: ${urlStr}` }, 404))
    })

    const { unmount } = render(
      <MemoryRouter initialEntries={['/admin/xac-minh']}>
        <AuthProvider>
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
              <Route path="/admin/xac-minh" element={<AdminVerificationQueuePage />} />
            </Route>
          </Routes>
        </AuthProvider>
      </MemoryRouter>,
    )

    const openButtons = await screen.findAllByRole('button', { name: /Xem & xét duyệt/i })
    await user.click(openButtons[0])

    const dialog = await screen.findByRole('dialog')
    const downloadBtn = within(dialog).getByRole('button', { name: /Tải tài liệu/i })

    await user.click(downloadBtn)
    await waitFor(() => {
      expect(globalThis.URL.createObjectURL).toHaveBeenCalledTimes(1)
    })
    expect(globalThis.URL.revokeObjectURL).not.toHaveBeenCalled()

    unmount()
    expect(globalThis.URL.revokeObjectURL).toHaveBeenCalledTimes(1)
    expect(globalThis.URL.revokeObjectURL).toHaveBeenCalledWith('blob:admin-doc-41')
  })
})
