import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { AuthProvider } from '../../../auth'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import PublicSupplyDetailPage from '../PublicSupplyDetailPage'

const MOCK_DETAIL_LISTING = {
  id: 101,
  title: 'Tôm hùm xanh loại 1 vịnh Xuân Đài',
  description: 'Tôm khỏe, nuôi lồng bè nước sạch tại vịnh Xuân Đài.\nGiao sống tận nơi theo thỏa thuận.',
  reference_price: 1450000,
  expected_quantity_kg: '150.500',
  available_quantity_kg: '120.250',
  expected_harvest_date: '2026-12-25',
  status: 'open',
  published_at: '2026-12-11T09:00:00.000000Z',
  updated_at: '2026-12-11T09:30:00.000000Z',
  area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  species: {
    id: 2,
    code: 'TOM_HUM_XANH',
    name: 'Tôm hùm xanh',
    scientific_name: 'Panulirus homarus',
  },
  size_grade: {
    id: 3,
    code: 'G300_399',
    name: '300–399g/con',
    min_weight_g: 300,
    max_weight_g: 399,
  },
  farm: {
    id: 10,
    name: 'Hộ nuôi Tôm hùm Xuân Đài',
    description: 'Hộ nuôi gia đình hơn 15 năm tại Sông Cầu.',
    verification_status: 'verified',
    verified_at: '2026-12-01T08:00:00.000000Z',
    area: { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward' },
  },
  cover_image: {
    id: 1,
    url: 'http://localhost:8000/storage/supply-images/101/img-1.jpg',
  },
  images: [
    {
      id: 1,
      listing_id: 101,
      url: 'http://localhost:8000/storage/supply-images/101/img-1.jpg',
      sort_order: 0,
      is_cover: true,
      created_at: '2026-12-11T08:00:00.000000Z',
    },
    {
      id: 2,
      listing_id: 101,
      url: 'http://localhost:8000/storage/supply-images/101/img-2.jpg',
      sort_order: 1,
      is_cover: false,
      created_at: '2026-12-11T08:05:00.000000Z',
    },
    {
      id: 3,
      listing_id: 101,
      url: 'http://localhost:8000/storage/supply-images/101/img-3.jpg',
      sort_order: 2,
      is_cover: false,
      created_at: '2026-12-11T08:10:00.000000Z',
    },
  ],
}

function LoginStateProbe() {
  const location = useLocation()
  return (
    <div>
      <h1>Trang Đăng Nhập</h1>
      <output data-testid="login-return-from">{location.state?.from || ''}</output>
    </div>
  )
}

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function renderDetailPage(initialEntry = '/nguon-cung/101') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <AuthProvider>
        <Routes>
          <Route path="/nguon-cung/:id" element={<PublicSupplyDetailPage />} />
          <Route path="/dang-nhap" element={<LoginStateProbe />} />
          <Route path="/nguon-cung" element={<h1>Danh sách nguồn cung</h1>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

function mockAuthUser(roleCode, roleName) {
  setToken(`token-${roleCode}`)
  return {
    data: {
      user: {
        id: 50,
        full_name: `Người dùng ${roleCode}`,
        email: `${roleCode.toLowerCase()}@example.test`,
        role: { code: roleCode, name: roleName },
      },
      trader_profile: null,
    },
  }
}

describe('PublicSupplyDetailPage (S3-05)', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('shows loading skeleton then renders full public detail, gallery keyboard navigation, and guest CTA with return-to state', async () => {
    const user = userEvent.setup()
    let resolveDetail
    const pendingDetail = new Promise((resolve) => {
      resolveDetail = resolve
    })

    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/supply-listings/101')) {
        return pendingDetail
      }
      return Promise.resolve(jsonResponse({ message: 'Not mocked' }, 404))
    })

    renderDetailPage('/nguon-cung/101')

    expect(screen.getByRole('status', { name: /đang tải chi tiết nguồn cung/i })).toBeInTheDocument()

    resolveDetail(jsonResponse({ data: MOCK_DETAIL_LISTING }))

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Tôm hùm xanh loại 1 vịnh Xuân Đài' }),
      ).toBeInTheDocument()
    })

    // Thông số sản phẩm, giá tham khảo, thông tin hộ công khai và ghi chú riêng tư
    expect(screen.getByText(/Panulirus homarus/i)).toBeInTheDocument()
    expect(screen.getByText(/300–399g\/con/)).toBeInTheDocument()
    expect(screen.getByText(/120,25 kg/)).toBeInTheDocument()
    expect(screen.getByText(/150,5 kg/)).toBeInTheDocument()
    expect(screen.getByText(/1\.450\.000/)).toBeInTheDocument()
    expect(screen.getByText(/giá cuối cùng do hai bên thương lượng trực tiếp/i)).toBeInTheDocument()
    expect(screen.getByText('Hộ nuôi Tôm hùm Xuân Đài')).toBeInTheDocument()
    expect(screen.getByText('Hộ đã xác minh')).toBeInTheDocument()
    expect(screen.getByText('Hộ nuôi gia đình hơn 15 năm tại Sông Cầu.')).toBeInTheDocument()
    expect(screen.getByText(/chỉ hiển thị ở cấp phường\/xã/i)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /thanh toán|giỏ hàng/i })).not.toBeInTheDocument()

    // Gallery: kiểm tra ảnh chính loading=eager, điều hướng bằng nút và bàn phím ArrowRight / ArrowLeft
    const gallery = screen.getByRole('region', { name: /thư viện ảnh nguồn cung/i })
    const mainImage = within(gallery).getByRole('img', { name: /ảnh 1 \/ 3/i })
    expect(mainImage).toHaveAttribute('src', 'http://localhost:8000/storage/supply-images/101/img-1.jpg')
    expect(mainImage).toHaveAttribute('loading', 'eager')

    await user.click(within(gallery).getByRole('button', { name: /ảnh tiếp theo/i }))
    expect(within(gallery).getByRole('img', { name: /ảnh 2 \/ 3/i })).toHaveAttribute(
      'src',
      'http://localhost:8000/storage/supply-images/101/img-2.jpg',
    )

    gallery.focus()
    await user.keyboard('{ArrowRight}')
    expect(within(gallery).getByRole('img', { name: /ảnh 3 \/ 3/i })).toHaveAttribute(
      'src',
      'http://localhost:8000/storage/supply-images/101/img-3.jpg',
    )

    await user.keyboard('{ArrowLeft}')
    expect(within(gallery).getByRole('img', { name: /ảnh 2 \/ 3/i })).toHaveAttribute(
      'src',
      'http://localhost:8000/storage/supply-images/101/img-2.jpg',
    )

    // Guest CTA -> link tới /dang-nhap kèm state.from = /nguon-cung/101 và link phụ /dang-ky
    expect(screen.getByRole('link', { name: /đăng ký tài khoản/i })).toHaveAttribute('href', '/dang-ky')
    await user.click(screen.getByRole('link', { name: /đăng nhập để gửi yêu cầu/i }))

    await waitFor(() => {
      expect(screen.getByTestId('login-return-from')).toHaveTextContent('/nguon-cung/101')
    })
  })

  it('renders clean placeholder when listing has no images and shows Liên hệ báo giá when reference_price is null', async () => {
    const noImageListing = {
      ...MOCK_DETAIL_LISTING,
      reference_price: null,
      description: null,
      cover_image: null,
      images: [],
      farm: {
        ...MOCK_DETAIL_LISTING.farm,
        verification_status: 'unsubmitted',
        verified_at: null,
        description: null,
      },
    }

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(jsonResponse({ data: noImageListing }))

    renderDetailPage('/nguon-cung/101')

    await waitFor(() => {
      expect(screen.getByText('Liên hệ báo giá')).toBeInTheDocument()
    })
    expect(screen.getByText(/chưa có hình ảnh/i)).toBeInTheDocument()
    expect(screen.queryByText('Hộ đã xác minh')).not.toBeInTheDocument()
  })

  it('renders TRADER CTA (RFQ) and opens CreateRfqModal on click (S4-07)', async () => {
    const user = userEvent.setup()
    const authPayload = mockAuthUser('TRADER', 'Thương lái / Người mua sỉ')

    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(jsonResponse(authPayload))
      }
      if (url.includes('/api/v1/supply-listings/101')) {
        return Promise.resolve(jsonResponse({ data: MOCK_DETAIL_LISTING }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderDetailPage('/nguon-cung/101')

    const rfqButton = await screen.findByRole('button', { name: /gửi yêu cầu báo giá \(rfq\)/i })
    await user.click(rfqButton)

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText(/số lượng cần mua/i)).toBeInTheDocument()
  })

  it('renders CUSTOMER CTA (purchase request) and opens CreatePurchaseRequestModal on click (S6-08)', async () => {
    const user = userEvent.setup()
    const authPayload = mockAuthUser('CUSTOMER', 'Khách hàng cá nhân')

    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(jsonResponse(authPayload))
      }
      if (url.includes('/api/v1/supply-listings/101')) {
        return Promise.resolve(jsonResponse({ data: MOCK_DETAIL_LISTING }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderDetailPage('/nguon-cung/101')

    const buyButton = await screen.findByRole('button', { name: /gửi yêu cầu mua hàng/i })
    await user.click(buyButton)

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByLabelText(/số lượng dự kiến mua/i)).toBeInTheDocument()
  })

  it('shows edit link only for owner FARMER (matched via /farmer/farm) and read-only note for other FARMER or ADMIN', async () => {
    const farmerAuth = mockAuthUser('FARMER', 'Hộ nuôi tôm hùm')

    // 1) FARMER là chủ tin (owned farm id === 10 === listing.farm.id)
    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(jsonResponse(farmerAuth))
      }
      if (url.includes('/api/v1/farmer/farm')) {
        return Promise.resolve(jsonResponse({ data: { id: 10, name: 'Hộ nuôi Tôm hùm Xuân Đài' } }))
      }
      if (url.includes('/api/v1/supply-listings/101')) {
        return Promise.resolve(jsonResponse({ data: MOCK_DETAIL_LISTING }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    const { unmount } = renderDetailPage('/nguon-cung/101')

    const editLink = await screen.findByRole('link', { name: /chỉnh sửa tin đăng này/i })
    expect(editLink).toHaveAttribute('href', '/ho-nuoi/nguon-cung/101/chinh-sua')
    expect(screen.queryByRole('button', { name: /rfq|mua hàng/i })).not.toBeInTheDocument()

    unmount()
    vi.restoreAllMocks()

    // 2) FARMER khác (owned farm id === 99 !== 10) -> chỉ xem công khai, không hiện nút chỉnh sửa
    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(jsonResponse(farmerAuth))
      }
      if (url.includes('/api/v1/farmer/farm')) {
        return Promise.resolve(jsonResponse({ data: { id: 99, name: 'Hộ nuôi khác' } }))
      }
      if (url.includes('/api/v1/supply-listings/101')) {
        return Promise.resolve(jsonResponse({ data: MOCK_DETAIL_LISTING }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    renderDetailPage('/nguon-cung/101')

    await waitFor(() => {
      expect(screen.getByText(/chỉ xem thông tin công khai/i)).toBeInTheDocument()
    })
    expect(screen.queryByRole('link', { name: /chỉnh sửa tin đăng này/i })).not.toBeInTheDocument()
  })

  it('handles 404 not-found and 500 error with retry recovery cleanly', async () => {
    const user = userEvent.setup()
    let mode = '404'

    vi.spyOn(globalThis, 'fetch').mockImplementation(() => {
      if (mode === '404') {
        return Promise.resolve(jsonResponse({ message: 'Không tìm thấy dữ liệu yêu cầu.' }, 404))
      }
      if (mode === '500') {
        return Promise.resolve(jsonResponse({ message: 'Lỗi máy chủ tạm thời.' }, 500))
      }
      return Promise.resolve(jsonResponse({ data: MOCK_DETAIL_LISTING }))
    })

    const { unmount } = renderDetailPage('/nguon-cung/999999')

    await waitFor(() => {
      expect(screen.getByText(/tin đăng không tồn tại hoặc đã ngừng mở giao dịch/i)).toBeInTheDocument()
    })
    expect(screen.getByRole('link', { name: /quay về danh sách nguồn cung/i })).toHaveAttribute(
      'href',
      '/nguon-cung',
    )

    unmount()

    mode = '500'
    renderDetailPage('/nguon-cung/101')

    await waitFor(() => {
      expect(screen.getByRole('alert')).toBeInTheDocument()
    })

    mode = '200'
    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(
        screen.getByRole('heading', { level: 1, name: 'Tôm hùm xanh loại 1 vịnh Xuân Đài' }),
      ).toBeInTheDocument()
    })
  })
})
