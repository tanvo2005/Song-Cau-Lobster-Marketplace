import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { VerificationPage } from '../VerificationPage'

const FARMER_USER = {
  id: 10,
  full_name: 'Nguyễn Văn Hải',
  email: 'hai.farmer@example.test',
  phone: '0905123456',
  status: 'active',
  role: { code: ROLE_CODES.FARMER, name: 'Hộ nuôi' },
}

const UNSUBMITTED_OVERVIEW = {
  verification_status: 'unsubmitted',
  verified_at: null,
  latest_request: null,
  history: {
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 0 },
  },
}

const PENDING_REQUEST = {
  id: 3,
  farm_id: 1,
  status: 'pending',
  submitted_at: '2026-12-11T08:30:00.000000Z',
  reviewed_at: null,
  review_note: null,
  documents: [
    {
      id: 5,
      doc_type: 'id_card',
      original_name: 'cccd_mat_truoc_nguyen_van_hai_ban_chup_ro_net.png',
      mime_type: 'image/png',
      size_bytes: 204800,
      download_url: '/api/v1/verification-documents/5/download',
      created_at: '2026-12-11T08:30:00.000000Z',
    },
    {
      id: 6,
      doc_type: 'license',
      original_name: 'giay_phep_nuoi_trong_song_cau.pdf',
      mime_type: 'application/pdf',
      size_bytes: 512000,
      download_url: '/api/v1/verification-documents/6/download',
      created_at: '2026-12-11T08:30:00.000000Z',
    },
  ],
  created_at: '2026-12-11T08:30:00.000000Z',
  updated_at: '2026-12-11T08:30:00.000000Z',
}

const PENDING_OVERVIEW = {
  verification_status: 'pending',
  verified_at: null,
  latest_request: PENDING_REQUEST,
  history: {
    data: [PENDING_REQUEST],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
  },
}

const VERIFIED_REQUEST = {
  id: 4,
  farm_id: 1,
  status: 'approved',
  submitted_at: '2026-12-01T07:15:00.000000Z',
  reviewed_at: '2026-12-02T09:00:00.000000Z',
  review_note: 'Hồ sơ đầy đủ và khớp thông tin hộ nuôi.',
  documents: [
    {
      id: 8,
      doc_type: 'id_card',
      original_name: 'cccd_xac_minh.jpg',
      mime_type: 'image/jpeg',
      size_bytes: 153600,
      download_url: '/api/v1/verification-documents/8/download',
      created_at: '2026-12-01T07:15:00.000000Z',
    },
  ],
  created_at: '2026-12-01T07:15:00.000000Z',
  updated_at: '2026-12-02T09:00:00.000000Z',
}

const VERIFIED_OVERVIEW = {
  verification_status: 'verified',
  verified_at: '2026-12-02T09:00:00.000000Z',
  latest_request: VERIFIED_REQUEST,
  history: {
    data: [VERIFIED_REQUEST],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
  },
}

const REJECTED_XSS_NOTE = '<img src=x onerror="alert(1)"> Ảnh CCCD bị mờ góc phải, vui lòng chụp rõ hơn.'

const REJECTED_REQUEST = {
  id: 2,
  farm_id: 1,
  status: 'rejected',
  submitted_at: '2026-11-28T06:00:00.000000Z',
  reviewed_at: '2026-11-29T10:15:00.000000Z',
  review_note: REJECTED_XSS_NOTE,
  documents: [
    {
      id: 4,
      doc_type: 'id_card',
      original_name: 'cccd_mo.png',
      mime_type: 'image/png',
      size_bytes: 102400,
      download_url: '/api/v1/verification-documents/4/download',
      created_at: '2026-11-28T06:00:00.000000Z',
    },
  ],
  created_at: '2026-11-28T06:00:00.000000Z',
  updated_at: '2026-11-29T10:15:00.000000Z',
}

const REJECTED_OVERVIEW = {
  verification_status: 'rejected',
  verified_at: null,
  latest_request: REJECTED_REQUEST,
  history: {
    data: [REJECTED_REQUEST],
    meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
  },
}

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function createSampleFile(name, mimeType, sizeBytes = 1024) {
  const content = new Uint8Array(sizeBytes)
  return new File([content], name, { type: mimeType })
}

function renderVerificationRoute() {
  return render(
    <MemoryRouter initialEntries={['/ho-nuoi/xac-minh']}>
      <AuthProvider>
        <main id="main-content">
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="/ho-nuoi/xac-minh" element={<VerificationPage />} />
            </Route>
            <Route path="/ho-nuoi/ho-so-ho-nuoi" element={<h1>Hồ sơ hộ nuôi</h1>} />
            <Route path="/khong-co-quyen" element={<h1>Không có quyền truy cập</h1>} />
            <Route path="/dang-nhap" element={<h1>Đăng nhập</h1>} />
          </Routes>
        </main>
      </AuthProvider>
    </MemoryRouter>,
  )
}

function mockAuthenticatedUser(userPayload, handlers) {
  setToken('verification-test-token')

  return vi.spyOn(globalThis, 'fetch').mockImplementation((input, init = {}) => {
    const url = new URL(String(input))
    const method = (init.method || 'GET').toUpperCase()
    const path = url.pathname

    if (method === 'GET' && path === '/api/v1/me') {
      return Promise.resolve(jsonResponse({ data: { user: userPayload, trader_profile: null } }))
    }

    return handlers({ method, path, url, init })
  })
}

describe('VerificationPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows loading skeleton then 409 blocker requiring farm profile with link to /ho-nuoi/ho-so-ho-nuoi', async () => {
    let resolveVerification
    const verificationPromise = new Promise((resolve) => {
      resolveVerification = resolve
    })

    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return verificationPromise
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByLabelText(/đang tải thông tin xác minh hộ nuôi/i)).toBeInTheDocument()
    })

    resolveVerification(
      jsonResponse({ message: 'Vui lòng khai báo hồ sơ hộ nuôi trước khi gửi xác minh.' }, 409),
    )

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 2, name: /cần khai báo hồ sơ hộ nuôi trước/i }),
      ).toBeInTheDocument()
    })

    const link = screen.getByRole('link', { name: /khai báo hồ sơ hộ nuôi ngay/i })
    expect(link).toHaveAttribute('href', '/ho-nuoi/ho-so-ho-nuoi')
    expect(screen.queryByRole('button', { name: /gửi hồ sơ xác minh/i })).not.toBeInTheDocument()
  })

  it('renders unsubmitted state, uploads FormData with documents[] and doc_types[], prevents double submit, and locks form after 201', async () => {
    const user = userEvent.setup()
    let submittedFormData = null
    let submitCount = 0
    let currentOverview = UNSUBMITTED_OVERVIEW
    let resolveSubmit
    const submitPromise = new Promise((resolve) => {
      resolveSubmit = resolve
    })

    mockAuthenticatedUser(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return Promise.resolve(jsonResponse({ data: currentOverview }))
      }

      if (method === 'POST' && path === '/api/v1/farmer/verification-requests') {
        submitCount += 1
        submittedFormData = init.body
        return submitPromise
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    const { container } = renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByText('Chưa gửi xác minh')).toBeInTheDocument()
    })

    expect(container.querySelectorAll('main')).toHaveLength(1)
    expect(screen.getByRole('heading', { level: 1, name: /xác minh hộ nuôi/i })).toBeInTheDocument()
    expect(screen.getByText(/bạn chưa gửi hồ sơ xác minh nào/i)).toBeInTheDocument()
    expect(screen.getByText(/lưu trữ riêng tư/i)).toBeInTheDocument()

    const sidebarNav = screen.getByRole('navigation', { name: /điều hướng hộ nuôi/i })
    const activeVerificationLink = within(sidebarNav).getByRole('link', { name: /xác minh hộ nuôi/i })
    expect(activeVerificationLink).toHaveAttribute('aria-current', 'page')
    expect(activeVerificationLink).toHaveAttribute('href', '/ho-nuoi/xac-minh')

    const fileInput = screen.getByLabelText(/chọn tệp từ thiết bị/i)
    expect(fileInput).toHaveAttribute('type', 'file')
    expect(fileInput).toHaveAttribute('multiple')

    const pngFile = createSampleFile('cccd_truoc.png', 'image/png', 2048)
    const pdfFile = createSampleFile('giay_phep.pdf', 'application/pdf', 4096)
    await user.upload(fileInput, [pngFile, pdfFile])

    expect(screen.getByText(/đã chọn 2 \/ 5 tệp/i)).toBeInTheDocument()
    expect(screen.getByText('cccd_truoc.png')).toBeInTheDocument()
    expect(screen.getByText('giay_phep.pdf')).toBeInTheDocument()

    await user.selectOptions(
      screen.getByLabelText(/loại tài liệu cho cccd_truoc\.png/i),
      'id_card',
    )
    await user.selectOptions(
      screen.getByLabelText(/loại tài liệu cho giay_phep\.pdf/i),
      'license',
    )

    const submitBtn = screen.getByRole('button', { name: /gửi hồ sơ xác minh/i })
    await user.click(submitBtn)
    await user.click(submitBtn)

    expect(submitBtn).toBeDisabled()
    expect(submitBtn).toHaveTextContent(/đang tải lên/i)
    expect(submitCount).toBe(1)
    expect(submittedFormData).toBeInstanceOf(FormData)
    expect(submittedFormData.getAll('documents[]')).toHaveLength(2)
    expect(submittedFormData.getAll('doc_types[]')).toEqual(['id_card', 'license'])

    currentOverview = PENDING_OVERVIEW
    resolveSubmit(
      jsonResponse({ data: PENDING_REQUEST, message: 'Gửi hồ sơ xác minh thành công.' }, 201),
    )

    await waitFor(() => {
      expect(screen.getAllByText('Đang chờ duyệt').length).toBeGreaterThan(0)
    })

    expect(screen.getByRole('status')).toHaveTextContent(/gửi hồ sơ xác minh thành công/i)
    expect(screen.queryByRole('button', { name: /gửi hồ sơ xác minh/i })).not.toBeInTheDocument()
  })

  it('validates file MIME, 5 MB limit, 1..5 file count, missing doc_type immediately, supports removing files, and focuses first invalid control', async () => {
    const user = userEvent.setup()
    let postCalls = 0

    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return Promise.resolve(jsonResponse({ data: UNSUBMITTED_OVERVIEW }))
      }

      if (method === 'POST' && path === '/api/v1/farmer/verification-requests') {
        postCalls += 1
        return Promise.resolve(jsonResponse({ data: PENDING_REQUEST }, 201))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByText('Chưa gửi xác minh')).toBeInTheDocument()
    })

    const fileInput = screen.getByLabelText(/chọn tệp từ thiết bị/i)

    // 1. Submit with 0 files -> error & focus file input
    await user.click(screen.getByRole('button', { name: /gửi hồ sơ xác minh/i }))
    expect(screen.getByRole('alert')).toHaveTextContent(/ít nhất 1 tài liệu/i)
    expect(document.activeElement).toBe(fileInput)
    expect(postCalls).toBe(0)

    // 2. Reject SVG & TXT immediately (bypass accept filter using fireEvent.change)
    const svgFile = createSampleFile('malicious.svg', 'image/svg+xml', 512)
    const txtFile = createSampleFile('notes.txt', 'text/plain', 512)
    fireEvent.change(fileInput, { target: { files: [svgFile, txtFile] } })
    expect(screen.getByRole('alert')).toHaveTextContent(/chỉ chấp nhận jpg, png hoặc pdf/i)
    expect(screen.queryByText('malicious.svg')).not.toBeInTheDocument()
    expect(screen.queryByText('notes.txt')).not.toBeInTheDocument()

    // 3. Reject > 5 MB file immediately
    const oversizedFile = createSampleFile('huge_photo.jpg', 'image/jpeg', 5 * 1024 * 1024 + 1)
    fireEvent.change(fileInput, { target: { files: [oversizedFile] } })
    expect(screen.getByRole('alert')).toHaveTextContent(/vượt quá dung lượng tối đa 5 mb/i)
    expect(screen.queryByText('huge_photo.jpg')).not.toBeInTheDocument()

    // 4. Reject > 5 files total
    const sixFiles = Array.from({ length: 6 }, (_, index) =>
      createSampleFile(`file_${index + 1}.png`, 'image/png', 1024),
    )
    fireEvent.change(fileInput, { target: { files: sixFiles } })
    expect(screen.getByRole('alert')).toHaveTextContent(/tối đa 5 tài liệu/i)

    // 5. Add 2 valid files, remove 1 file individually, then submit without selecting doc_type -> focus invalid select
    const valid1 = createSampleFile('anh_be_1.jpg', 'image/jpeg', 1500)
    const valid2 = createSampleFile('anh_be_2.png', 'image/png', 2500)
    await user.upload(fileInput, [valid1, valid2])
    expect(screen.getByText(/đã chọn 2 \/ 5 tệp/i)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /xóa tệp anh_be_2\.png/i }))
    expect(screen.queryByText('anh_be_2.png')).not.toBeInTheDocument()
    expect(screen.getByText(/đã chọn 1 \/ 5 tệp/i)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /gửi hồ sơ xác minh/i }))
    const docTypeSelect = screen.getByLabelText(/loại tài liệu cho anh_be_1\.jpg/i)
    expect(docTypeSelect).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(docTypeSelect)
    expect(postCalls).toBe(0)
  })

  it.each([
    ['pending', PENDING_OVERVIEW, 'Đang chờ duyệt', /chưa thể gửi hồ sơ mới/i],
    ['verified', VERIFIED_OVERVIEW, 'Đã xác minh', /đã được xác minh ngày 02\/12\/2026/i],
  ])('locks upload form when farm verification status is %s', async (_status, overview, badgeLabel, expectedCopy) => {
    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return Promise.resolve(jsonResponse({ data: overview }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getAllByText(badgeLabel).length).toBeGreaterThan(0)
    })

    expect(screen.getByText(expectedCopy)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /gửi hồ sơ xác minh/i })).not.toBeInTheDocument()
    expect(screen.queryByLabelText(/chọn tệp từ thiết bị/i)).not.toBeInTheDocument()
  })

  it('renders rejected review_note safely as plain text without executing HTML and unlocks resubmission form', async () => {
    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return Promise.resolve(jsonResponse({ data: REJECTED_OVERVIEW }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    const { container } = renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getAllByText('Bị từ chối').length).toBeGreaterThan(0)
    })

    expect(screen.getByText(/lý do từ chối từ quản trị viên/i)).toBeInTheDocument()
    expect(screen.getAllByText(REJECTED_XSS_NOTE).length).toBeGreaterThan(0)
    expect(container.querySelectorAll('img')).toHaveLength(0)

    expect(screen.getByRole('heading', { level: 2, name: /gửi lại hồ sơ xác minh/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /gửi hồ sơ xác minh/i })).toBeInTheDocument()
  })

  it.each([
    [
      422,
      {
        message: 'Dữ liệu hồ sơ xác minh không hợp lệ.',
        errors: { 'documents.0': ['Tệp không đúng định dạng thực tế.'] },
      },
      /tệp không đúng định dạng thực tế/i,
    ],
    [
      429,
      {
        message: 'Bạn đã gửi hồ sơ xác minh quá nhiều lần. Vui lòng thử lại sau.',
      },
      /quá nhiều lần/i,
    ],
  ])('preserves selected files and doc_types when server returns %i', async (status, errorBody, expectedText) => {
    const user = userEvent.setup()

    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        return Promise.resolve(jsonResponse({ data: UNSUBMITTED_OVERVIEW }))
      }

      if (method === 'POST' && path === '/api/v1/farmer/verification-requests') {
        return Promise.resolve(jsonResponse(errorBody, status))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByText('Chưa gửi xác minh')).toBeInTheDocument()
    })

    const fileInput = screen.getByLabelText(/chọn tệp từ thiết bị/i)
    await user.upload(fileInput, [createSampleFile('cccd_truoc.png', 'image/png', 2048)])
    const select = screen.getByLabelText(/loại tài liệu cho cccd_truoc\.png/i)
    await user.selectOptions(select, 'id_card')

    const submitBtn = screen.getByRole('button', { name: /gửi hồ sơ xác minh/i })
    await user.click(submitBtn)

    await waitFor(() => {
      expect(screen.getByText(expectedText)).toBeInTheDocument()
    })

    // Files and chosen doc_type must remain intact and submit button re-enabled
    expect(screen.getByText('cccd_truoc.png')).toBeInTheDocument()
    expect(screen.getByLabelText(/loại tài liệu cho cccd_truoc\.png/i)).toHaveValue('id_card')
    expect(submitBtn).not.toBeDisabled()
  })

  it('downloads private documents via Blob URL with local per-button loading, handles local 403 error, never exposes storage_path, and paginates history', async () => {
    const user = userEvent.setup()
    const capturedUrls = []
    let resolveDoc5Download
    const doc5Promise = new Promise((resolve) => {
      resolveDoc5Download = resolve
    })

    const originalCreateObjectURL = URL.createObjectURL
    const originalRevokeObjectURL = URL.revokeObjectURL
    const createObjectUrlSpy = vi.fn().mockReturnValue('blob:sc-lobster-doc-5')
    const revokeObjectUrlSpy = vi.fn()
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, writable: true, value: createObjectUrlSpy })
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, writable: true, value: revokeObjectUrlSpy })
    const anchorClickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {})

    const page1Overview = {
      ...PENDING_OVERVIEW,
      history: {
        data: [PENDING_REQUEST],
        meta: { current_page: 1, last_page: 2, per_page: 1, total: 2 },
      },
    }
    const page2Overview = {
      ...PENDING_OVERVIEW,
      history: {
        data: [REJECTED_REQUEST],
        meta: { current_page: 2, last_page: 2, per_page: 1, total: 2 },
      },
    }

    mockAuthenticatedUser(FARMER_USER, ({ method, path, url, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        capturedUrls.push(url.toString())
        const page = url.searchParams.get('page') || '1'
        return Promise.resolve(jsonResponse({ data: page === '2' ? page2Overview : page1Overview }))
      }

      if (method === 'GET' && path === '/api/v1/verification-documents/5/download') {
        expect(init.headers.Authorization).toBe('Bearer verification-test-token')
        return doc5Promise
      }

      if (method === 'GET' && path === '/api/v1/verification-documents/6/download') {
        return Promise.resolve(
          jsonResponse({ message: 'Bạn không có quyền tải tài liệu này.' }, 403),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    const { container } = renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByText('cccd_mat_truoc_nguyen_van_hai_ban_chup_ro_net.png')).toBeInTheDocument()
    })

    // Never expose storage_path/storage_disk and never render direct <a href="/api/v1/verification-documents/...">
    expect(container.textContent).not.toContain('storage_path')
    expect(container.textContent).not.toContain('storage_disk')
    expect(container.querySelector('a[href*="verification-documents"]')).toBeNull()

    const downloadDoc5Btn = screen.getByRole('button', {
      name: /tải xuống cccd_mat_truoc_nguyen_van_hai_ban_chup_ro_net\.png/i,
    })
    const downloadDoc6Btn = screen.getByRole('button', {
      name: /tải xuống giay_phep_nuoi_trong_song_cau\.pdf/i,
    })

    // Local loading only on clicked document button
    await user.click(downloadDoc5Btn)
    expect(downloadDoc5Btn).toBeDisabled()
    expect(downloadDoc5Btn).toHaveTextContent(/đang tải/i)
    expect(downloadDoc6Btn).not.toBeDisabled()

    resolveDoc5Download(
      new Response(new Blob(['png-binary'], { type: 'image/png' }), {
        status: 200,
        headers: { 'Content-Type': 'image/png' },
      }),
    )

    await waitFor(() => {
      expect(createObjectUrlSpy).toHaveBeenCalledTimes(1)
    })
    expect(anchorClickSpy).toHaveBeenCalledTimes(1)
    expect(revokeObjectUrlSpy).toHaveBeenCalledWith('blob:sc-lobster-doc-5')
    expect(downloadDoc5Btn).not.toBeDisabled()

    // Document #6 fails with 403 -> localized error inline, no redirect to /khong-co-quyen
    await user.click(downloadDoc6Btn)
    await waitFor(() => {
      expect(screen.getByText('Bạn không có quyền tải tài liệu này.')).toBeInTheDocument()
    })
    expect(screen.queryByRole('heading', { level: 1, name: /không có quyền truy cập/i })).not.toBeInTheDocument()

    // History pagination (data.history.meta)
    expect(screen.getByText(/trang 1 \/ 2/i)).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: /^sau$/i }))

    await waitFor(() => {
      expect(screen.getByText('cccd_mo.png')).toBeInTheDocument()
    })
    expect(capturedUrls.some((item) => item.includes('page=2'))).toBe(true)

    Object.defineProperty(URL, 'createObjectURL', { configurable: true, writable: true, value: originalCreateObjectURL })
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, writable: true, value: originalRevokeObjectURL })
  })

  it('shows error state on 500 and recovers when clicking retry', async () => {
    const user = userEvent.setup()
    let attempt = 0

    mockAuthenticatedUser(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/verification') {
        attempt += 1
        if (attempt === 1) {
          return Promise.resolve(jsonResponse({ message: 'Không thể kết nối máy chủ xác minh.' }, 500))
        }
        return Promise.resolve(jsonResponse({ data: UNSUBMITTED_OVERVIEW }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Không thể kết nối máy chủ xác minh.')
    })

    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getByText('Chưa gửi xác minh')).toBeInTheDocument()
    })
    expect(attempt).toBe(2)
  })

  it.each([
    [ROLE_CODES.TRADER, 'Thương lái'],
    [ROLE_CODES.CUSTOMER, 'Khách hàng cá nhân'],
  ])('redirects non-FARMER role %s to /khong-co-quyen', async (roleCode, roleName) => {
    mockAuthenticatedUser(
      {
        id: 99,
        full_name: 'Người dùng khác',
        email: 'other@example.test',
        status: 'active',
        role: { code: roleCode, name: roleName },
      },
      () => Promise.resolve(jsonResponse({ message: 'Forbidden' }, 403)),
    )

    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
  })

  it('redirects unauthenticated guest to /dang-nhap', async () => {
    renderVerificationRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /đăng nhập/i })).toBeInTheDocument()
    })
  })
})
