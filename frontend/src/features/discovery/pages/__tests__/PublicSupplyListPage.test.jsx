import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import PublicSupplyListPage from '../PublicSupplyListPage'

const MOCK_AREAS = [
  { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward', sort_order: 1 },
  { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward', sort_order: 2 },
  { id: 3, code: 'XA_XUAN_THO', name: 'Xã Xuân Thọ', level: 'ward', sort_order: 3 },
  { id: 4, code: 'XA_XUAN_CANH', name: 'Xã Xuân Cảnh', level: 'ward', sort_order: 4 },
  { id: 5, code: 'XA_XUAN_LOC', name: 'Xã Xuân Lộc', level: 'ward', sort_order: 5 },
]

const MOCK_SPECIES = [
  { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông', sort_order: 1 },
  { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh', sort_order: 2 },
]

const MOCK_SIZE_GRADES = [
  { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399, sort_order: 3 },
  { id: 5, code: 'G500_699', name: '500–699g/con', min_weight_g: 500, max_weight_g: 699, sort_order: 5 },
]

const VERIFIED_LISTING = {
  id: 101,
  title: 'Tôm hùm xanh loại 1 vịnh Xuân Đài',
  reference_price: 1450000,
  expected_quantity_kg: '150.500',
  available_quantity_kg: '120.250',
  expected_harvest_date: '2026-12-25',
  status: 'open',
  published_at: '2026-12-11T09:00:00.000000Z',
  area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  species: { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh' },
  size_grade: { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399 },
  farm: {
    id: 1,
    name: 'Hộ nuôi Tôm hùm Xuân Đài',
    verification_status: 'verified',
    verified_at: '2026-12-01T08:00:00.000000Z',
  },
  cover_image: {
    id: 10,
    url: 'http://localhost:8000/storage/supply-images/101/cover.jpg',
  },
}

const UNVERIFIED_NO_PRICE_LISTING = {
  id: 102,
  title: 'Tôm hùm bông tuyển chọn xã Xuân Lộc',
  reference_price: null,
  expected_quantity_kg: '60.000',
  available_quantity_kg: '45.000',
  expected_harvest_date: null,
  status: 'open',
  published_at: '2026-12-10T08:00:00.000000Z',
  area: { id: 5, code: 'XA_XUAN_LOC', name: 'Xã Xuân Lộc', level: 'ward' },
  species: { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông' },
  size_grade: { id: 5, code: 'G500_699', name: '500–699g/con', min_weight_g: 500, max_weight_g: 699 },
  farm: {
    id: 2,
    name: 'Hộ nuôi Xuân Lộc',
    verification_status: 'unsubmitted',
    verified_at: null,
  },
  cover_image: null,
}

function LocationProbe() {
  const location = useLocation()
  return <output data-testid="current-url">{`${location.pathname}${location.search}`}</output>
}

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function createCatalogAndSupplyFetchMock(supplyHandler) {
  return vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
    const url = String(input)

    if (url.includes('/api/v1/areas')) {
      return jsonResponse({ data: MOCK_AREAS, meta: { total: MOCK_AREAS.length } })
    }
    if (url.includes('/api/v1/lobster-species')) {
      return jsonResponse({ data: MOCK_SPECIES, meta: { total: MOCK_SPECIES.length } })
    }
    if (url.includes('/api/v1/size-grades')) {
      return jsonResponse({ data: MOCK_SIZE_GRADES, meta: { total: MOCK_SIZE_GRADES.length } })
    }
    if (url.includes('/api/v1/supply-listings')) {
      return supplyHandler(new URL(url), init)
    }

    return jsonResponse({ message: 'Not mocked' }, 404)
  })
}

function renderDiscoveryPage(initialEntry = '/nguon-cung') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <Routes>
        <Route
          path="/nguon-cung"
          element={
            <>
              <PublicSupplyListPage />
              <LocationProbe />
            </>
          }
        />
      </Routes>
    </MemoryRouter>,
  )
}

describe('PublicSupplyListPage (S3-04)', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('shows loading skeleton then renders public listings with verified badge, reference price disclaimer, and no dead links or private data', async () => {
    let resolveSupply
    const pendingSupply = new Promise((resolve) => {
      resolveSupply = resolve
    })

    createCatalogAndSupplyFetchMock(() => pendingSupply)

    renderDiscoveryPage('/nguon-cung')

    expect(screen.getByRole('heading', { level: 1, name: /khám phá nguồn cung tôm hùm sông cầu/i })).toBeInTheDocument()
    expect(screen.getByRole('status', { name: /đang tải nguồn cung/i })).toBeInTheDocument()

    resolveSupply(
      jsonResponse({
        data: [VERIFIED_LISTING, UNVERIFIED_NO_PRICE_LISTING],
        meta: { current_page: 1, last_page: 1, per_page: 12, total: 2 },
      }),
    )

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    const articles = screen.getAllByRole('article')
    expect(articles).toHaveLength(2)

    // Thẻ 1: hộ đã xác minh, có ảnh bìa, có giá tham khảo
    const card1 = articles[0]
    expect(within(card1).getByText('Hộ đã xác minh')).toBeInTheDocument()
    expect(within(card1).getByText('Phường Xuân Đài')).toBeInTheDocument()
    expect(within(card1).getByText('Tôm hùm xanh')).toBeInTheDocument()
    expect(within(card1).getByText('300–399g/con')).toBeInTheDocument()
    expect(within(card1).getByText(/120\.250/)).toBeInTheDocument()
    expect(within(card1).getByText(/1\.450\.000/)).toBeInTheDocument()
    expect(within(card1).getByText(/giá tham khảo/i)).toBeInTheDocument()
    expect(within(card1).getByRole('img', { name: /tôm hùm xanh loại 1 vịnh xuân đài/i })).toHaveAttribute(
      'src',
      'http://localhost:8000/storage/supply-images/101/cover.jpg',
    )

    // Thẻ 2: hộ chưa xác minh -> không hiện badge xác minh, giá null -> Liên hệ báo giá
    const card2 = articles[1]
    expect(within(card2).queryByText('Hộ đã xác minh')).not.toBeInTheDocument()
    expect(within(card2).getByText('Xã Xuân Lộc')).toBeInTheDocument()
    expect(within(card2).getByText('Liên hệ báo giá')).toBeInTheDocument()

    // Không có dữ liệu minh họa, không có nút thanh toán online, không tạo link chết sang S3-06;
    // Liên kết chi tiết /nguon-cung/:id đã kích hoạt cho S3-05
    expect(screen.queryByText(/nguồn cung minh họa/i)).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /thanh toán|giỏ hàng/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /bản đồ/i })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /xem bản đồ/i })).not.toBeInTheDocument()
    expect(document.querySelector('a[href="/nguon-cung/101"]')).not.toBeNull()
    expect(document.querySelector('a[href="/ban-do"]')).toBeNull()
  })

  it('restores filters from URL query string on initial load and displays filter chips', async () => {
    const requestedUrls = []
    createCatalogAndSupplyFetchMock((url) => {
      requestedUrls.push(url.toString())
      return Promise.resolve(
        jsonResponse({
          data: [VERIFIED_LISTING],
          meta: { current_page: 2, last_page: 3, per_page: 12, total: 25 },
        }),
      )
    })

    renderDiscoveryPage(
      '/nguon-cung?q=Xuan+Dai&species_id=2&size_grade_id=3&area_id=1&min_qty=50&max_qty=200&sort=price_asc&page=2',
    )

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    expect(requestedUrls.length).toBeGreaterThanOrEqual(1)
    const lastUrl = new URL(requestedUrls[requestedUrls.length - 1])
    expect(lastUrl.searchParams.get('q')).toBe('Xuan Dai')
    expect(lastUrl.searchParams.get('species_id')).toBe('2')
    expect(lastUrl.searchParams.get('size_grade_id')).toBe('3')
    expect(lastUrl.searchParams.get('area_id')).toBe('1')
    expect(lastUrl.searchParams.get('min_qty')).toBe('50')
    expect(lastUrl.searchParams.get('max_qty')).toBe('200')
    expect(lastUrl.searchParams.get('sort')).toBe('price_asc')
    expect(lastUrl.searchParams.get('page')).toBe('2')

    expect(screen.getByRole('searchbox', { name: /tìm kiếm nguồn cung/i })).toHaveValue('Xuan Dai')
    expect(screen.getByRole('combobox', { name: /loại tôm/i })).toHaveValue('2')
    expect(screen.getByRole('combobox', { name: /kích cỡ/i })).toHaveValue('3')
    expect(screen.getByRole('combobox', { name: /khu vực/i })).toHaveValue('1')
    expect(screen.getByRole('combobox', { name: /sắp xếp/i })).toHaveValue('price_asc')

    // Filter chips và nút xóa tất cả bộ lọc
    expect(screen.getByRole('button', { name: /bỏ lọc từ khóa/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /bỏ lọc loại tôm/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /bỏ lọc khu vực/i })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /xóa tất cả bộ lọc/i })).toBeInTheDocument()
  })

  it('syncs filter changes to URL, resets page to 1, removes single chip, and clears all filters', async () => {
    const user = userEvent.setup()
    const requestedUrls = []
    createCatalogAndSupplyFetchMock((url) => {
      requestedUrls.push(url.toString())
      return Promise.resolve(
        jsonResponse({
          data: [VERIFIED_LISTING],
          meta: { current_page: Number(url.searchParams.get('page') || 1), last_page: 2, per_page: 12, total: 15 },
        }),
      )
    })

    renderDiscoveryPage('/nguon-cung?species_id=2&area_id=1&page=2')

    await waitFor(() => {
      expect(screen.getByRole('button', { name: /bỏ lọc khu vực/i })).toBeInTheDocument()
    })

    // Xóa lẻ chip khu vực -> gọi lại API không còn area_id và reset page về 1
    await user.click(screen.getByRole('button', { name: /bỏ lọc khu vực/i }))

    await waitFor(() => {
      const current = screen.getByTestId('current-url').textContent
      expect(current).not.toContain('area_id=')
      expect(current).not.toContain('page=2')
      expect(current).toContain('species_id=2')
    })

    const afterChipUrl = new URL(requestedUrls[requestedUrls.length - 1])
    expect(afterChipUrl.searchParams.get('area_id')).toBeNull()
    expect(afterChipUrl.searchParams.get('species_id')).toBe('2')
    expect(afterChipUrl.searchParams.get('page')).toBe('1')

    // Đổi sắp xếp -> cập nhật URL
    await user.selectOptions(screen.getByRole('combobox', { name: /sắp xếp/i }), 'qty_desc')
    await waitFor(() => {
      expect(screen.getByTestId('current-url').textContent).toContain('sort=qty_desc')
    })

    // Xóa tất cả bộ lọc
    await user.click(screen.getByRole('button', { name: /xóa tất cả bộ lọc/i }))
    await waitFor(() => {
      expect(screen.getByTestId('current-url').textContent).toBe('/nguon-cung')
    })
  })

  it('validates min_qty and max_qty decimal range client-side before sending invalid API params', async () => {
    const user = userEvent.setup()
    const supplyCalls = []
    createCatalogAndSupplyFetchMock((url) => {
      supplyCalls.push(url.toString())
      return Promise.resolve(
        jsonResponse({
          data: [VERIFIED_LISTING],
          meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
        }),
      )
    })

    renderDiscoveryPage('/nguon-cung')

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    const initialCallCount = supplyCalls.length

    await user.type(screen.getByLabelText(/số lượng tối thiểu/i), '100')
    await user.type(screen.getByLabelText(/số lượng tối đa/i), '50')
    await user.click(screen.getByRole('button', { name: /tìm kiếm/i }))

    expect(screen.getByRole('alert')).toHaveTextContent(/lớn hơn hoặc bằng/i)
    expect(supplyCalls).toHaveLength(initialCallCount)
  })

  it('ignores stale older API responses so newer filter results are never overwritten', async () => {
    const user = userEvent.setup()
    let resolveFirst
    let callIndex = 0

    createCatalogAndSupplyFetchMock((url) => {
      callIndex += 1
      if (callIndex === 1) {
        return new Promise((resolve) => {
          resolveFirst = resolve
        })
      }

      if (url.searchParams.get('species_id') === '1') {
        return Promise.resolve(
          jsonResponse({
            data: [UNVERIFIED_NO_PRICE_LISTING],
            meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
          }),
        )
      }

      return Promise.resolve(
        jsonResponse({
          data: [VERIFIED_LISTING],
          meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
        }),
      )
    })

    renderDiscoveryPage('/nguon-cung')

    await waitFor(() => {
      expect(screen.getByRole('option', { name: 'Tôm hùm bông' })).toBeInTheDocument()
    })

    // Kích hoạt request #2 nhanh hơn trong khi request #1 vẫn đang treo
    await user.selectOptions(screen.getByRole('combobox', { name: /loại tôm/i }), '1')

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm bông tuyển chọn xã Xuân Lộc')).toBeInTheDocument()
    })

    // Request #1 cũ lúc này mới trả về -> tuyệt đối KHÔNG được ghi đè kết quả mới
    resolveFirst(
      jsonResponse({
        data: [VERIFIED_LISTING],
        meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
      }),
    )

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm bông tuyển chọn xã Xuân Lộc')).toBeInTheDocument()
    })
    expect(screen.queryByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).not.toBeInTheDocument()
  })

  it('opens mobile filter drawer with keyboard Escape support and restores focus', async () => {
    const user = userEvent.setup()
    createCatalogAndSupplyFetchMock(() =>
      Promise.resolve(
        jsonResponse({
          data: [VERIFIED_LISTING],
          meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
        }),
      ),
    )

    renderDiscoveryPage('/nguon-cung?area_id=1')

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    const drawerToggle = screen.getByRole('button', { name: /^bộ lọc/i })
    expect(drawerToggle).toHaveAttribute('aria-expanded', 'false')

    await user.click(drawerToggle)
    expect(drawerToggle).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByRole('dialog', { name: /bộ lọc nguồn cung/i })).toBeInTheDocument()

    await user.keyboard('{Escape}')
    expect(drawerToggle).toHaveAttribute('aria-expanded', 'false')
    expect(screen.queryByRole('dialog', { name: /bộ lọc nguồn cung/i })).not.toBeInTheDocument()
    expect(drawerToggle).toHaveFocus()
  })

  it('renders honest empty state, error state with retry recovery, and pagination controls', async () => {
    const user = userEvent.setup()
    let mode = 'error'

    createCatalogAndSupplyFetchMock((url) => {
      if (mode === 'error') {
        return Promise.resolve(jsonResponse({ message: 'Lỗi máy chủ tạm thời.' }, 500))
      }
      if (mode === 'empty') {
        return Promise.resolve(
          jsonResponse({
            data: [],
            meta: { current_page: 1, last_page: 1, per_page: 12, total: 0 },
          }),
        )
      }
      const page = Number(url.searchParams.get('page') || 1)
      return Promise.resolve(
        jsonResponse({
          data: [page === 2 ? UNVERIFIED_NO_PRICE_LISTING : VERIFIED_LISTING],
          meta: { current_page: page, last_page: 2, per_page: 12, total: 14 },
        }),
      )
    })

    renderDiscoveryPage('/nguon-cung?q=tom')

    // Error state -> Thử lại
    await waitFor(() => {
      expect(screen.getByRole('alert')).toBeInTheDocument()
    })
    expect(screen.getByRole('button', { name: /thử lại/i })).toBeInTheDocument()

    // Retry -> Empty state trung thực (không fallback dữ liệu giả) + nút Xóa bộ lọc
    mode = 'empty'
    await user.click(screen.getByRole('button', { name: /thử lại/i }))
    await waitFor(() => {
      expect(screen.getByText(/chưa tìm thấy nguồn cung phù hợp/i)).toBeInTheDocument()
    })
    expect(screen.queryByRole('article')).not.toBeInTheDocument()

    // Xóa bộ lọc -> Data state có phân trang
    mode = 'data'
    await user.click(screen.getByRole('button', { name: /xóa bộ lọc/i }))
    await waitFor(() => {
      expect(screen.getByText('Tôm hùm xanh loại 1 vịnh Xuân Đài')).toBeInTheDocument()
    })

    const nextPageButton = screen.getByRole('button', { name: /trang sau/i })
    await user.click(nextPageButton)

    await waitFor(() => {
      expect(screen.getByText('Tôm hùm bông tuyển chọn xã Xuân Lộc')).toBeInTheDocument()
    })
    expect(screen.getByTestId('current-url').textContent).toContain('page=2')
  })
})
