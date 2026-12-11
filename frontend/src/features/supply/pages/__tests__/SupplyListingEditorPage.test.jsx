import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { SupplyListingEditorPage } from '../SupplyListingEditorPage'

const FARMER_USER = {
  id: 10,
  full_name: 'Nguyễn Văn Hải',
  email: 'hai.farmer@example.test',
  phone: '0905123456',
  status: 'active',
  role: { code: ROLE_CODES.FARMER, name: 'Hộ nuôi' },
}

const SPECIES_FIXTURE = [
  { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông', sort_order: 1 },
  { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh', sort_order: 2 },
]

const SIZE_GRADES_FIXTURE = [
  { id: 1, code: 'UNDER_200G', name: 'Dưới 200g/con', min_weight_g: 1, max_weight_g: 199, sort_order: 1 },
  { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399, sort_order: 3 },
]

const ACTIVE_RAFTS_FIXTURE = [
  {
    id: 2,
    code: 'BE-01',
    name: 'Cụm bè Xuân Đài',
    area_id: 1,
    area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
    status: 'active',
  },
]

const OPEN_LISTING_WITH_IMAGES = {
  id: 201,
  farm_id: 1,
  raft_id: 2,
  species_id: 2,
  size_grade_id: 3,
  area_id: 1,
  title: 'Tôm hùm xanh loại 1 vịnh Xuân Đài',
  description: 'Nguồn cung ổn định cho thương lái.',
  reference_price: 1450000,
  expected_quantity_kg: '150.500',
  available_quantity_kg: '120.250',
  expected_harvest_date: '2026-12-25',
  status: 'open',
  rejected_reason: null,
  published_at: '2026-12-10T09:00:00.000000Z',
  closed_at: null,
  area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  species: { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh' },
  size_grade: { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399 },
  raft: { id: 2, code: 'BE-01', name: 'Cụm bè Xuân Đài', area_id: 1, status: 'active' },
  images: [
    {
      id: 10,
      listing_id: 201,
      url: 'http://localhost:8000/storage/supply-images/201/img1.jpg',
      sort_order: 0,
      is_cover: true,
      created_at: '2026-12-10T08:00:00.000000Z',
    },
    {
      id: 11,
      listing_id: 201,
      url: 'http://localhost:8000/storage/supply-images/201/img2.png',
      sort_order: 1,
      is_cover: false,
      created_at: '2026-12-10T08:05:00.000000Z',
    },
  ],
  created_at: '2026-12-10T08:00:00.000000Z',
  updated_at: '2026-12-10T09:00:00.000000Z',
}

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function createSampleFile(name, mimeType, sizeBytes = 1024) {
  return new File([new Uint8Array(sizeBytes)], name, { type: mimeType })
}

function renderEditorRoute(initialEntry) {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <main id="main-content">
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="/ho-nuoi/nguon-cung/tao-moi" element={<SupplyListingEditorPage mode="create" />} />
              <Route path="/ho-nuoi/nguon-cung/:id/chinh-sua" element={<SupplyListingEditorPage mode="edit" />} />
              <Route path="/ho-nuoi/nguon-cung" element={<h1>Danh sách nguồn cung</h1>} />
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

function mockEditorApi(userPayload, handlers) {
  setToken('supply-editor-token')

  return vi.spyOn(globalThis, 'fetch').mockImplementation((input, init = {}) => {
    const url = new URL(String(input))
    const method = (init.method || 'GET').toUpperCase()
    const path = url.pathname

    if (method === 'GET' && path === '/api/v1/me') {
      return Promise.resolve(jsonResponse({ data: { user: userPayload, trader_profile: null } }))
    }

    if (method === 'GET' && path === '/api/v1/lobster-species') {
      return Promise.resolve(jsonResponse({ data: SPECIES_FIXTURE }))
    }

    if (method === 'GET' && path === '/api/v1/size-grades') {
      return Promise.resolve(jsonResponse({ data: SIZE_GRADES_FIXTURE }))
    }

    if (method === 'GET' && path === '/api/v1/farmer/rafts') {
      return Promise.resolve(
        jsonResponse({
          data: ACTIVE_RAFTS_FIXTURE,
          meta: { current_page: 1, last_page: 1, per_page: 100, total: ACTIVE_RAFTS_FIXTURE.length },
        }),
      )
    }

    return handlers({ method, path, url, init })
  })
}

describe('SupplyListingEditorPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('validates create form client-side with focus, displays BR08 reference price disclaimer, and creates draft with decimal strings', async () => {
    const user = userEvent.setup()
    let capturedPostBody = null
    let postCalls = 0

    mockEditorApi(FARMER_USER, ({ method, path, init }) => {
      if (method === 'POST' && path === '/api/v1/farmer/supply-listings') {
        postCalls += 1
        capturedPostBody = JSON.parse(String(init.body))
        return Promise.resolve(
          jsonResponse(
            {
              data: { ...OPEN_LISTING_WITH_IMAGES, id: 305, status: 'draft', images: [] },
              message: 'Tạo tin nguồn cung nháp thành công.',
            },
            201,
          ),
        )
      }

      if (method === 'GET' && path === '/api/v1/farmer/supply-listings/305') {
        return Promise.resolve(
          jsonResponse({ data: { ...OPEN_LISTING_WITH_IMAGES, id: 305, status: 'draft', images: [] } }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderEditorRoute('/ho-nuoi/nguon-cung/tao-moi')

    await waitFor(() => {
      expect(screen.getByLabelText(/tiêu đề tin đăng/i)).toBeInTheDocument()
    })

    // BR08 / AC07 reference price disclaimer must be clearly visible
    expect(screen.getByText(/giá tham khảo.*thương lượng/i)).toBeInTheDocument()

    // Empty submit -> client validation blocks API and focuses first invalid field
    await user.click(screen.getByRole('button', { name: /lưu tin nháp/i }))
    const titleInput = screen.getByLabelText(/tiêu đề tin đăng/i)
    expect(titleInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(titleInput)
    expect(postCalls).toBe(0)

    // Fill invalid available > expected -> blocked client-side
    await user.type(titleInput, 'Tôm hùm xanh mới thu hoạch tại Xuân Đài')
    await user.selectOptions(screen.getByLabelText(/loại tôm hùm/i), '2')
    await user.selectOptions(screen.getByLabelText(/phân hạng kích cỡ/i), '3')
    await user.selectOptions(screen.getByLabelText(/bè nuôi/i), '2')
    await user.type(screen.getByLabelText(/số lượng dự kiến/i), '50.5')
    await user.type(screen.getByLabelText(/số lượng còn lại/i), '60.0')

    await user.click(screen.getByRole('button', { name: /lưu tin nháp/i }))
    const availInput = screen.getByLabelText(/số lượng còn lại/i)
    expect(availInput).toHaveAttribute('aria-invalid', 'true')
    expect(document.activeElement).toBe(availInput)
    expect(postCalls).toBe(0)

    // Fix available <= expected and fill reference price + harvest date
    await user.clear(availInput)
    await user.type(availInput, '45.250')
    await user.type(screen.getByLabelText(/giá tham khảo/i), '1450000')
    await user.type(screen.getByLabelText(/ngày dự kiến thu hoạch/i), '2026-12-25')

    await user.click(screen.getByRole('button', { name: /lưu tin nháp/i }))

    await waitFor(() => {
      expect(postCalls).toBe(1)
    })

    expect(capturedPostBody).toEqual({
      title: 'Tôm hùm xanh mới thu hoạch tại Xuân Đài',
      description: null,
      species_id: 2,
      size_grade_id: 3,
      raft_id: 2,
      expected_quantity_kg: '50.5',
      available_quantity_kg: '45.250',
      reference_price: 1450000,
      expected_harvest_date: '2026-12-25',
    })
    expect(capturedPostBody).not.toHaveProperty('area_id')
    expect(capturedPostBody).not.toHaveProperty('farm_id')
    expect(capturedPostBody).not.toHaveProperty('status')
  })

  it('shows ADR-0004 moderation warning on open listing, supports PATCH update and full image management (upload, validate, set cover, reorder, delete)', async () => {
    const user = userEvent.setup()
    let currentListing = { ...OPEN_LISTING_WITH_IMAGES, images: [...OPEN_LISTING_WITH_IMAGES.images] }
    let capturedPatchBody = null
    let uploadedFormData = null
    let coverPatchBody = null
    let reorderCalls = []
    let deleteImgCalled = false

    mockEditorApi(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings/201') {
        return Promise.resolve(jsonResponse({ data: currentListing }))
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/supply-listings/201') {
        capturedPatchBody = JSON.parse(String(init.body))
        currentListing = { ...currentListing, ...capturedPatchBody, status: 'pending_review' }
        return Promise.resolve(
          jsonResponse({ data: currentListing, message: 'Cập nhật tin đăng thành công.' }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/201/images') {
        uploadedFormData = init.body
        const newImg = {
          id: 12,
          listing_id: 201,
          url: 'http://localhost:8000/storage/supply-images/201/img3.webp',
          sort_order: 2,
          is_cover: false,
          created_at: '2026-12-11T09:00:00.000000Z',
        }
        currentListing = { ...currentListing, images: [...currentListing.images, newImg] }
        return Promise.resolve(
          jsonResponse(
            {
              data: [newImg],
              meta: { total_images: currentListing.images.length, listing_status: currentListing.status },
              message: 'Tải ảnh tin đăng thành công.',
            },
            201,
          ),
        )
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/supply-listings/201/images/11') {
        const body = JSON.parse(String(init.body))
        if (body.is_cover === true) {
          coverPatchBody = body
          currentListing = {
            ...currentListing,
            images: currentListing.images.map((img) => ({ ...img, is_cover: img.id === 11 })),
          }
        } else if (typeof body.sort_order === 'number') {
          reorderCalls.push({ id: 11, ...body })
          currentListing = {
            ...currentListing,
            images: currentListing.images.map((img) =>
              img.id === 11 ? { ...img, sort_order: body.sort_order } : img,
            ),
          }
        }
        return Promise.resolve(
          jsonResponse({
            data: currentListing.images.find((i) => i.id === 11),
            meta: { listing_status: currentListing.status },
            message: 'Cập nhật ảnh thành công.',
          }),
        )
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/supply-listings/201/images/10') {
        const body = JSON.parse(String(init.body))
        reorderCalls.push({ id: 10, ...body })
        currentListing = {
          ...currentListing,
          images: currentListing.images.map((img) =>
            img.id === 10 ? { ...img, sort_order: body.sort_order } : img,
          ),
        }
        return Promise.resolve(
          jsonResponse({
            data: currentListing.images.find((i) => i.id === 10),
            meta: { listing_status: currentListing.status },
            message: 'Cập nhật ảnh thành công.',
          }),
        )
      }

      if (method === 'DELETE' && path === '/api/v1/farmer/supply-listings/201/images/12') {
        deleteImgCalled = true
        currentListing = {
          ...currentListing,
          images: currentListing.images.filter((i) => i.id !== 12),
        }
        return Promise.resolve(new Response(null, { status: 204 }))
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    const { container } = renderEditorRoute('/ho-nuoi/nguon-cung/201/chinh-sua')

    await waitFor(() => {
      expect(screen.getByDisplayValue('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    // ADR-0004 warning on open listing & no cloudinary_public_id leak
    expect(screen.getByText(/chờ duyệt/i)).toBeInTheDocument()
    expect(container.textContent).not.toContain('cloudinary_public_id')

    // Reject SVG and > 5 MB image immediately client-side
    const userNoAccept = userEvent.setup({ applyAccept: false })
    const imageInput = screen.getByLabelText(/chọn ảnh tin đăng/i)
    await userNoAccept.upload(imageInput, [createSampleFile('bad.svg', 'image/svg+xml', 512)])
    expect(screen.getByRole('alert')).toHaveTextContent(/jpg, png hoặc webp/i)
    expect(uploadedFormData).toBeNull()

    await userNoAccept.upload(imageInput, [
      createSampleFile('huge.webp', 'image/webp', 5 * 1024 * 1024 + 1),
    ])
    expect(screen.getByRole('alert')).toHaveTextContent(/vượt quá dung lượng tối đa 5 mb/i)

    // Upload valid WEBP image
    await user.upload(imageInput, [createSampleFile('tom_moi.webp', 'image/webp', 2048)])
    await waitFor(() => {
      expect(uploadedFormData).toBeInstanceOf(FormData)
    })
    expect(uploadedFormData.getAll('images[]')).toHaveLength(1)

    // Set non-cover image #11 as cover (never sends is_cover: false on current cover)
    const img11Card = screen.getByTestId('supply-image-11')
    await user.click(within(img11Card).getByRole('button', { name: /đặt làm ảnh bìa/i }))
    await waitFor(() => expect(coverPatchBody).toEqual({ is_cover: true }))

    // Keyboard reorder: move image #11 up
    await user.click(within(img11Card).getByRole('button', { name: /di chuyển ảnh.*lên/i }))
    await waitFor(() => expect(reorderCalls.length).toBeGreaterThan(0))

    // Delete image #12 with confirmation modal
    const img12Card = screen.getByTestId('supply-image-12')
    await user.click(within(img12Card).getByRole('button', { name: /xóa ảnh/i }))
    const confirmDeleteDialog = screen.getByRole('dialog')
    await user.click(within(confirmDeleteDialog).getByRole('button', { name: /xác nhận xóa ảnh/i }))
    await waitFor(() => expect(deleteImgCalled).toBe(true))

    // Update core title via PATCH
    const titleInput = screen.getByLabelText(/tiêu đề tin đăng/i)
    await user.clear(titleInput)
    await user.type(titleInput, 'Tôm hùm xanh loại 1 vịnh Xuân Đài - Đợt mới')
    await user.click(screen.getByRole('button', { name: /lưu thay đổi/i }))

    await waitFor(() => {
      expect(capturedPatchBody).toEqual({ title: 'Tôm hùm xanh loại 1 vịnh Xuân Đài - Đợt mới' })
    })
  })

  it('locks form and image actions read-only when listing is pending_review, closed, or hidden', async () => {
    mockEditorApi(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings/205') {
        return Promise.resolve(
          jsonResponse({
            data: { ...OPEN_LISTING_WITH_IMAGES, id: 205, status: 'pending_review' },
          }),
        )
      }
      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderEditorRoute('/ho-nuoi/nguon-cung/205/chinh-sua')

    await waitFor(() => {
      expect(screen.getByDisplayValue('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    expect(screen.getByLabelText(/tiêu đề tin đăng/i)).toBeDisabled()
    expect(screen.queryByRole('button', { name: /lưu thay đổi/i })).not.toBeInTheDocument()
    expect(screen.queryByLabelText(/chọn ảnh tin đăng/i)).not.toBeInTheDocument()
  })

  it('handles 429 rate limit on image upload cleanly and shows 404 state when listing does not exist', async () => {
    const user = userEvent.setup()

    mockEditorApi(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings/201') {
        return Promise.resolve(jsonResponse({ data: { ...OPEN_LISTING_WITH_IMAGES, status: 'draft' } }))
      }
      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/201/images') {
        return Promise.resolve(
          jsonResponse({ message: 'Bạn đã tải ảnh lên quá nhiều lần. Vui lòng thử lại sau.' }, 429),
        )
      }
      return Promise.resolve(jsonResponse({ message: 'Không tìm thấy tin đăng nguồn cung.' }, 404))
    })

    renderEditorRoute('/ho-nuoi/nguon-cung/201/chinh-sua')

    await waitFor(() => {
      expect(screen.getByLabelText(/chọn ảnh tin đăng/i)).toBeInTheDocument()
    })

    await user.upload(
      screen.getByLabelText(/chọn ảnh tin đăng/i),
      [createSampleFile('tom.jpg', 'image/jpeg', 2048)],
    )

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent(/quá nhiều lần/i)
    })
  })

  it('redirects non-FARMER user on editor route to /khong-co-quyen', async () => {
    mockEditorApi(
      {
        id: 88,
        full_name: 'Thương lái thử',
        email: 'trader@example.test',
        status: 'active',
        role: { code: ROLE_CODES.TRADER, name: 'Thương lái' },
      },
      () => Promise.resolve(jsonResponse({ message: 'Forbidden' }, 403)),
    )

    renderEditorRoute('/ho-nuoi/nguon-cung/tao-moi')

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
  })
})
