import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ROLE_CODES } from '../../../../constants/auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { SupplyListingListPage } from '../SupplyListingListPage'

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

const REJECTED_XSS_REASON = '<img src=x onerror="alert(1)"> Tiêu đề chưa rõ loại tôm hùm.'

const LISTINGS_FIXTURE = [
  {
    id: 101,
    farm_id: 1,
    raft_id: 2,
    species_id: 2,
    size_grade_id: 3,
    area_id: 1,
    title: 'Tôm hùm xanh loại 1 vịnh Xuân Đài',
    description: 'Tôm khỏe, nuôi lồng sâu.',
    reference_price: 1450000,
    expected_quantity_kg: '150.500',
    available_quantity_kg: '120.250',
    expected_harvest_date: '2026-12-25',
    status: 'draft',
    rejected_reason: null,
    published_at: null,
    closed_at: null,
    area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
    species: { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh' },
    size_grade: { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399 },
    raft: { id: 2, code: 'BE-01', name: 'Cụm bè 1', area_id: 1, status: 'active' },
    images: [],
    created_at: '2026-12-11T08:00:00.000000Z',
    updated_at: '2026-12-11T08:00:00.000000Z',
  },
  {
    id: 102,
    farm_id: 1,
    raft_id: 2,
    species_id: 1,
    size_grade_id: 7,
    area_id: 1,
    title: 'Tôm hùm bông xuất bán cuối năm',
    description: 'Hàng đẹp chọn lọc.',
    reference_price: 2100000,
    expected_quantity_kg: '80.000',
    available_quantity_kg: '45.000',
    expected_harvest_date: '2026-12-28',
    status: 'open',
    rejected_reason: null,
    published_at: '2026-12-10T09:00:00.000000Z',
    closed_at: null,
    area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
    species: { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông' },
    size_grade: { id: 7, code: 'G1000_1999', name: '1.000–1.999g/con', min_weight_g: 1000, max_weight_g: 1999 },
    raft: { id: 2, code: 'BE-01', name: 'Cụm bè 1', area_id: 1, status: 'active' },
    images: [
      {
        id: 10,
        listing_id: 102,
        url: 'http://localhost:8000/storage/supply-images/102/cover.jpg',
        sort_order: 0,
        is_cover: true,
        created_at: '2026-12-10T08:30:00.000000Z',
      },
    ],
    created_at: '2026-12-10T08:00:00.000000Z',
    updated_at: '2026-12-10T09:00:00.000000Z',
  },
  {
    id: 103,
    farm_id: 1,
    raft_id: null,
    species_id: 2,
    size_grade_id: 2,
    area_id: 2,
    title: 'Tôm hùm xanh tạm hết đợt 1',
    description: null,
    reference_price: null,
    expected_quantity_kg: '60.000',
    available_quantity_kg: '0.000',
    expected_harvest_date: null,
    status: 'sold_out',
    rejected_reason: null,
    published_at: '2026-12-09T09:00:00.000000Z',
    closed_at: null,
    area: { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward' },
    species: { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh' },
    size_grade: { id: 2, code: 'G200_299', name: '200–299g/con', min_weight_g: 200, max_weight_g: 299 },
    raft: null,
    images: [],
    created_at: '2026-12-09T08:00:00.000000Z',
    updated_at: '2026-12-09T10:00:00.000000Z',
  },
  {
    id: 104,
    farm_id: 1,
    raft_id: null,
    species_id: 1,
    size_grade_id: 6,
    area_id: 1,
    title: 'Lô tôm cần bổ sung thông tin',
    description: null,
    reference_price: 1900000,
    expected_quantity_kg: '40.000',
    available_quantity_kg: '40.000',
    expected_harvest_date: null,
    status: 'rejected',
    rejected_reason: REJECTED_XSS_REASON,
    published_at: null,
    closed_at: null,
    area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
    species: { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông' },
    size_grade: { id: 6, code: 'G700_999', name: '700–999g/con', min_weight_g: 700, max_weight_g: 999 },
    raft: null,
    images: [],
    created_at: '2026-12-08T08:00:00.000000Z',
    updated_at: '2026-12-08T11:00:00.000000Z',
  },
]

function jsonResponse(body, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function renderSupplyListRoute() {
  return render(
    <MemoryRouter initialEntries={['/ho-nuoi/nguon-cung']}>
      <AuthProvider>
        <main id="main-content">
          <Routes>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="/ho-nuoi/nguon-cung" element={<SupplyListingListPage />} />
              <Route path="/ho-nuoi/nguon-cung/tao-moi" element={<h1>Tạo tin nguồn cung mới</h1>} />
              <Route path="/ho-nuoi/nguon-cung/:id/chinh-sua" element={<h1>Chỉnh sửa tin nguồn cung</h1>} />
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

function mockAuthAndCatalog(userPayload, handlers) {
  setToken('supply-list-token')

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

    return handlers({ method, path, url, init })
  })
}

describe('SupplyListingListPage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows loading skeleton then 409 blocker requiring farm profile with link to /ho-nuoi/ho-so-ho-nuoi', async () => {
    let resolveList
    const listPromise = new Promise((resolve) => {
      resolveList = resolve
    })

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings') {
        return listPromise
      }
      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getByLabelText(/đang tải danh sách tin đăng nguồn cung/i)).toBeInTheDocument()
    })

    resolveList(
      jsonResponse({ message: 'Vui lòng khai báo hồ sơ hộ nuôi trước khi quản lý tin đăng.' }, 409),
    )

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 2, name: /cần khai báo hồ sơ hộ nuôi trước/i }),
      ).toBeInTheDocument()
    })

    expect(screen.getByRole('link', { name: /khai báo hồ sơ hộ nuôi ngay/i })).toHaveAttribute(
      'href',
      '/ho-nuoi/ho-so-ho-nuoi',
    )
  })

  it('renders listings with reference price label, safe plain-text rejected_reason, active sidebar link, filters, and pagination', async () => {
    const user = userEvent.setup()
    const capturedUrls = []

    mockAuthAndCatalog(FARMER_USER, ({ method, path, url }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings') {
        capturedUrls.push(url.toString())
        const page = Number(url.searchParams.get('page') || '1')
        const status = url.searchParams.get('status') || ''
        const filtered = status
          ? LISTINGS_FIXTURE.filter((item) => item.status === status)
          : LISTINGS_FIXTURE

        return Promise.resolve(
          jsonResponse({
            data: filtered,
            meta: {
              current_page: page,
              last_page: status ? 1 : 2,
              per_page: 10,
              total: status ? filtered.length : 12,
            },
          }),
        )
      }
      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    const { container } = renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getAllByText('Tôm hùm xanh loại 1 vịnh Xuân Đài').length).toBeGreaterThan(0)
    })

    expect(container.querySelectorAll('main')).toHaveLength(1)
    expect(screen.getByRole('heading', { level: 1, name: /tin đăng nguồn cung/i })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /tạo tin nguồn cung/i })).toHaveAttribute(
      'href',
      '/ho-nuoi/nguon-cung/tao-moi',
    )

    const sidebarNav = screen.getByRole('navigation', { name: /điều hướng hộ nuôi/i })
    const activeLink = within(sidebarNav).getByRole('link', { name: /tin đăng nguồn cung/i })
    expect(activeLink).toHaveAttribute('aria-current', 'page')
    expect(within(sidebarNav).queryByText(/sắp mở/i)).not.toBeInTheDocument()

    // Reference price disclaimer (BR08 / AC07) & XSS-safe rejected_reason
    expect(screen.getByText(/giá tham khảo — giá cuối cùng do hai bên thương lượng/i)).toBeInTheDocument()
    expect(screen.getAllByText(REJECTED_XSS_REASON).length).toBeGreaterThan(0)
    expect(container.querySelectorAll('img[src="x"]')).toHaveLength(0)

    // Filter by status & reset page=1
    await user.selectOptions(screen.getByLabelText(/lọc theo trạng thái/i), 'open')
    await waitFor(() => {
      expect(capturedUrls.some((u) => u.includes('status=open') && u.includes('page=1'))).toBe(true)
    })

    await user.click(screen.getByRole('button', { name: /xóa bộ lọc/i }))
    await waitFor(() => {
      expect(screen.getByText(/trang 1 \/ 2/i)).toBeInTheDocument()
    })

    await user.click(screen.getByRole('button', { name: /^sau$/i }))
    await waitFor(() => {
      expect(capturedUrls.some((u) => u.includes('page=2'))).toBe(true)
    })
  })

  it('executes state transitions (submit draft, delete draft, quick update quantity, mark sold out, reopen, close) with confirmation modals', async () => {
    const user = userEvent.setup()
    let submitCalled = false
    let deleteCalled = false
    let quantityBody = null
    let markSoldOutCalled = false
    let reopenBody = null
    let closeCalled = false

    mockAuthAndCatalog(FARMER_USER, ({ method, path, init }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings') {
        return Promise.resolve(
          jsonResponse({
            data: LISTINGS_FIXTURE,
            meta: { current_page: 1, last_page: 1, per_page: 10, total: LISTINGS_FIXTURE.length },
          }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/101/submit') {
        submitCalled = true
        return Promise.resolve(
          jsonResponse({ data: { ...LISTINGS_FIXTURE[0], status: 'pending_review' }, message: 'Đã gửi duyệt tin đăng.' }),
        )
      }

      if (method === 'DELETE' && path === '/api/v1/farmer/supply-listings/101') {
        deleteCalled = true
        return Promise.resolve(new Response(null, { status: 204 }))
      }

      if (method === 'PATCH' && path === '/api/v1/farmer/supply-listings/102/quantity') {
        quantityBody = JSON.parse(String(init.body))
        return Promise.resolve(
          jsonResponse({ data: { ...LISTINGS_FIXTURE[1], ...quantityBody }, message: 'Cập nhật số lượng thành công.' }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/102/mark-sold-out') {
        markSoldOutCalled = true
        return Promise.resolve(
          jsonResponse({ data: { ...LISTINGS_FIXTURE[1], status: 'sold_out' }, message: 'Đã đánh dấu tạm hết.' }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/103/reopen') {
        reopenBody = JSON.parse(String(init.body))
        return Promise.resolve(
          jsonResponse({ data: { ...LISTINGS_FIXTURE[2], status: 'open', ...reopenBody }, message: 'Đã mở bán lại tin đăng.' }),
        )
      }

      if (method === 'POST' && path === '/api/v1/farmer/supply-listings/102/close') {
        closeCalled = true
        return Promise.resolve(
          jsonResponse({ data: { ...LISTINGS_FIXTURE[1], status: 'closed' }, message: 'Đã kết thúc tin đăng.' }),
        )
      }

      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getAllByText('Tôm hùm xanh loại 1 vịnh Xuân Đài').length).toBeGreaterThan(0)
    })

    // 1. Draft listing (#101): Submit for review
    const draftCard = screen.getByTestId('supply-item-101')
    await user.click(within(draftCard).getByRole('button', { name: /gửi duyệt/i }))
    const submitDialog = screen.getByRole('dialog')
    await user.click(within(submitDialog).getByRole('button', { name: /xác nhận gửi duyệt/i }))
    await waitFor(() => expect(submitCalled).toBe(true))

    // 2. Draft listing (#101): Delete draft with confirm modal
    await user.click(within(draftCard).getByRole('button', { name: /xóa bản nháp/i }))
    const deleteDialog = screen.getByRole('dialog')
    await user.click(within(deleteDialog).getByRole('button', { name: /xác nhận xóa/i }))
    await waitFor(() => expect(deleteCalled).toBe(true))

    // 3. Open listing (#102): Quick update quantity (decimal string, never float)
    const openCard = screen.getByTestId('supply-item-102')
    await user.click(within(openCard).getByRole('button', { name: /cập nhật số lượng/i }))
    const qtyDialog = screen.getByRole('dialog')
    const availInput = within(qtyDialog).getByLabelText(/số lượng còn lại/i)
    await user.clear(availInput)
    await user.type(availInput, '30.500')
    await user.click(within(qtyDialog).getByRole('button', { name: /lưu số lượng/i }))
    await waitFor(() => expect(quantityBody).toEqual({ available_quantity_kg: '30.500' }))

    // 4. Open listing (#102): Mark sold out
    await user.click(within(openCard).getByRole('button', { name: /đánh dấu tạm hết/i }))
    const soldOutDialog = screen.getByRole('dialog')
    await user.click(within(soldOutDialog).getByRole('button', { name: /xác nhận tạm hết/i }))
    await waitFor(() => expect(markSoldOutCalled).toBe(true))

    // 5. Sold out listing (#103): Reopen with positive available_quantity_kg
    const soldOutCard = screen.getByTestId('supply-item-103')
    await user.click(within(soldOutCard).getByRole('button', { name: /mở bán lại/i }))
    const reopenDialog = screen.getByRole('dialog')
    const reopenAvailInput = within(reopenDialog).getByLabelText(/số lượng còn lại/i)
    await user.clear(reopenAvailInput)
    await user.type(reopenAvailInput, '25.000')
    await user.click(within(reopenDialog).getByRole('button', { name: /xác nhận mở bán lại/i }))
    await waitFor(() => expect(reopenBody).toEqual({ available_quantity_kg: '25.000' }))

    // 6. Open listing (#102): Close listing
    await user.click(within(openCard).getByRole('button', { name: /kết thúc tin/i }))
    const closeDialog = screen.getByRole('dialog')
    await user.click(within(closeDialog).getByRole('button', { name: /xác nhận kết thúc/i }))
    await waitFor(() => expect(closeCalled).toBe(true))
  })

  it('shows error state on 500 and recovers on retry', async () => {
    const user = userEvent.setup()
    let attempt = 0

    mockAuthAndCatalog(FARMER_USER, ({ method, path }) => {
      if (method === 'GET' && path === '/api/v1/farmer/supply-listings') {
        attempt += 1
        if (attempt === 1) {
          return Promise.resolve(jsonResponse({ message: 'Lỗi tải danh sách tin đăng.' }, 500))
        }
        return Promise.resolve(
          jsonResponse({ data: [], meta: { current_page: 1, last_page: 1, per_page: 10, total: 0 } }),
        )
      }
      return Promise.resolve(jsonResponse({ message: 'Not found' }, 404))
    })

    renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Lỗi tải danh sách tin đăng.')
    })

    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getByText(/chưa có tin đăng nguồn cung nào/i)).toBeInTheDocument()
    })
    expect(attempt).toBe(2)
  })

  it.each([
    [ROLE_CODES.TRADER, 'Thương lái'],
    [ROLE_CODES.CUSTOMER, 'Khách hàng cá nhân'],
  ])('redirects non-FARMER role %s to /khong-co-quyen', async (roleCode, roleName) => {
    mockAuthAndCatalog(
      {
        id: 99,
        full_name: 'Người dùng khác',
        email: 'other@example.test',
        status: 'active',
        role: { code: roleCode, name: roleName },
      },
      () => Promise.resolve(jsonResponse({ message: 'Forbidden' }, 403)),
    )

    renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /không có quyền truy cập/i })).toBeInTheDocument()
    })
  })

  it('redirects unauthenticated guest to /dang-nhap', async () => {
    renderSupplyListRoute()

    await waitFor(() => {
      expect(screen.getByRole('heading', { level: 1, name: /đăng nhập/i })).toBeInTheDocument()
    })
  })
})
