import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import App from '../../App'

const HOMEPAGE_MOCK_SPECIES = [
  { id: 1, code: 'TOM_HUM_BONG', name: 'Tôm hùm bông', sort_order: 1 },
  { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh', sort_order: 2 },
]

const HOMEPAGE_MOCK_LISTING = {
  id: 201,
  title: 'Tôm hùm xanh Xuân Đài đang mở bán',
  reference_price: 1500000,
  expected_quantity_kg: '100.000',
  available_quantity_kg: '80.000',
  expected_harvest_date: '2026-12-28',
  status: 'open',
  published_at: '2026-12-11T09:00:00.000000Z',
  area: { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  species: { id: 2, code: 'TOM_HUM_XANH', name: 'Tôm hùm xanh' },
  size_grade: { id: 3, code: 'G300_399', name: '300–399g/con', min_weight_g: 300, max_weight_g: 399 },
  farm: {
    id: 1,
    name: 'Hộ nuôi Xuân Đài',
    verification_status: 'verified',
    verified_at: '2026-12-01T08:00:00.000000Z',
  },
  cover_image: {
    id: 1,
    url: 'http://localhost:8000/storage/supply-images/201/cover.jpg',
  },
}

describe('public homepage interactions', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/')
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('connects Section 4 to real S3-01 supply API, navigates to /nguon-cung with filters, and renders honest empty state', async () => {
    const user = userEvent.setup()
    let supplyItems = [HOMEPAGE_MOCK_LISTING]
    const requestedUrls = []

    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input)
      requestedUrls.push(url)

      if (url.includes('/api/v1/lobster-species')) {
        return new Response(JSON.stringify({ data: HOMEPAGE_MOCK_SPECIES, meta: { total: 2 } }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        })
      }

      if (url.includes('/api/v1/areas')) {
        return new Response(JSON.stringify({ data: [], meta: { total: 0 } }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        })
      }

      if (url.includes('/api/v1/size-grades')) {
        return new Response(JSON.stringify({ data: [], meta: { total: 0 } }), {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        })
      }

      if (url.includes('/api/v1/supply-listings')) {
        return new Response(
          JSON.stringify({
            data: supplyItems,
            meta: { current_page: 1, last_page: 1, per_page: 3, total: supplyItems.length },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        )
      }

      return new Response(JSON.stringify({ data: [] }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      })
    })

    const { unmount } = render(<App />)

    const supplySection = screen.getByRole('region', { name: 'Khám phá nguồn cung.' })
    await waitFor(() => {
      expect(within(supplySection).getByText('Tôm hùm xanh Xuân Đài đang mở bán')).toBeInTheDocument()
    })

    // Xác nhận gọi S3-01 với per_page=3 và bỏ hoàn toàn nhãn "Nguồn cung minh họa"
    expect(requestedUrls.some((url) => url.includes('/api/v1/supply-listings') && url.includes('per_page=3'))).toBe(true)
    expect(within(supplySection).queryByText('Nguồn cung minh họa')).not.toBeInTheDocument()
    expect(within(supplySection).getByRole('link', { name: /xem tất cả nguồn cung/i })).toHaveAttribute(
      'href',
      '/nguon-cung',
    )

    // Nhập từ khóa + chọn loại tôm và gửi tìm kiếm -> điều hướng sang /nguon-cung kèm query params
    await user.type(
      within(supplySection).getByRole('searchbox', {
        name: 'Tìm nguồn cung theo loại tôm, kích thước hoặc khu vực',
      }),
      'Xuân Đài',
    )
    await user.selectOptions(within(supplySection).getByRole('combobox', { name: 'Lọc theo chủng loại' }), '2')
    await user.click(within(supplySection).getByRole('button', { name: /tìm nguồn cung/i }))

    await waitFor(() => {
      expect(window.location.pathname).toBe('/nguon-cung')
      expect(window.location.search).toContain('species_id=2')
      expect(new URLSearchParams(window.location.search).get('q')).toBe('Xuân Đài')
    })

    unmount()

    // Kiểm tra Empty State trung thực khi API trả rỗng (không fallback dữ liệu minh họa)
    supplyItems = []
    window.history.replaceState({}, '', '/')
    render(<App />)

    const emptySection = screen.getByRole('region', { name: 'Khám phá nguồn cung.' })
    await waitFor(() => {
      expect(within(emptySection).getByRole('status')).toHaveTextContent(/chưa có nguồn cung/i)
    })
    expect(within(emptySection).queryByRole('article')).not.toBeInTheDocument()
    expect(within(emptySection).queryByText('Nguồn cung minh họa')).not.toBeInTheDocument()
  })

  it('opens and closes the mobile navigation with the keyboard', async () => {
    const user = userEvent.setup()
    render(<App />)

    const menuButton = screen.getByRole('button', { name: 'Mở menu' })
    menuButton.focus()
    await user.keyboard('{Enter}')
    expect(menuButton).toHaveAttribute('aria-expanded', 'true')
    expect(menuButton).toHaveAttribute('aria-controls', 'site-menu')

    await user.click(screen.getByRole('link', { name: 'Về chúng tôi' }))
    expect(menuButton).toHaveAttribute('aria-expanded', 'false')
  })

  it('closes the mobile navigation with Escape and restores focus', async () => {
    const user = userEvent.setup()
    render(<App />)

    const menuButton = screen.getByRole('button', { name: 'Mở menu' })
    menuButton.focus()
    await user.keyboard('{Enter}')
    await user.tab()

    expect(screen.getByRole('link', { name: 'Về chúng tôi' })).toHaveFocus()

    await user.keyboard('{Escape}')

    expect(menuButton).toHaveAttribute('aria-expanded', 'false')
    expect(menuButton).toHaveFocus()
  })
})
