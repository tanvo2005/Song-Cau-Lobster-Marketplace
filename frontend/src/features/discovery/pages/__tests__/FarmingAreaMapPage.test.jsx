import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const leafletSpies = vi.hoisted(() => {
  const removeSpy = vi.fn()
  const setViewSpy = vi.fn()
  const clearLayersSpy = vi.fn()
  const addLayerToMapSpy = vi.fn()
  const bindPopupSpy = vi.fn()
  const onMarkerClickSpy = vi.fn()
  const addMarkerToLayerSpy = vi.fn()
  const tileAddToSpy = vi.fn()

  const mapInstance = {
    setView: setViewSpy,
    remove: removeSpy,
  }
  const layerGroupInstance = {
    addTo: addLayerToMapSpy.mockReturnThis(),
    clearLayers: clearLayersSpy,
  }
  const circleMarkerInstance = {
    bindPopup: bindPopupSpy.mockReturnThis(),
    on: onMarkerClickSpy.mockReturnThis(),
    addTo: addMarkerToLayerSpy.mockReturnThis(),
  }
  const tileLayerInstance = {
    addTo: tileAddToSpy.mockReturnThis(),
  }

  return {
    map: vi.fn(() => mapInstance),
    tileLayer: vi.fn(() => tileLayerInstance),
    layerGroup: vi.fn(() => layerGroupInstance),
    circleMarker: vi.fn(() => circleMarkerInstance),
    setViewSpy,
    removeSpy,
    clearLayersSpy,
    tileAddToSpy,
    bindPopupSpy,
  }
})

vi.mock('leaflet', () => ({
  default: {
    map: leafletSpies.map,
    tileLayer: leafletSpies.tileLayer,
    layerGroup: leafletSpies.layerGroup,
    circleMarker: leafletSpies.circleMarker,
  },
}))

import FarmingMapSection from '../../../../components/homepage/FarmingMapSection'
import FarmingAreaMapPage from '../FarmingAreaMapPage'

const MOCK_MAP_AREAS_NULL_COORDS = [
  {
    id: 1,
    code: 'PHUONG_XUAN_DAI',
    name: 'Phường Xuân Đài',
    level: 'ward',
    sort_order: 1,
    latitude: null,
    longitude: null,
    open_listings_count: 5,
    total_available_quantity_kg: '450.500',
    verified_farms_count: 3,
  },
  {
    id: 2,
    code: 'PHUONG_SONG_CAU',
    name: 'Phường Sông Cầu',
    level: 'ward',
    sort_order: 2,
    latitude: null,
    longitude: null,
    open_listings_count: 2,
    total_available_quantity_kg: '180.000',
    verified_farms_count: 1,
  },
  {
    id: 3,
    code: 'XA_XUAN_THO',
    name: 'Xã Xuân Thọ',
    level: 'ward',
    sort_order: 3,
    latitude: null,
    longitude: null,
    open_listings_count: 0,
    total_available_quantity_kg: '0.000',
    verified_farms_count: 0,
  },
  {
    id: 4,
    code: 'XA_XUAN_CANH',
    name: 'Xã Xuân Cảnh',
    level: 'ward',
    sort_order: 4,
    latitude: null,
    longitude: null,
    open_listings_count: 1,
    total_available_quantity_kg: '95.250',
    verified_farms_count: 1,
  },
  {
    id: 5,
    code: 'XA_XUAN_LOC',
    name: 'Xã Xuân Lộc',
    level: 'ward',
    sort_order: 5,
    latitude: null,
    longitude: null,
    open_listings_count: 0,
    total_available_quantity_kg: '0.000',
    verified_farms_count: 0,
  },
]

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function renderMapPage(initialEntry = '/ban-do') {
  return render(
    <MemoryRouter initialEntries={[initialEntry]}>
      <Routes>
        <Route path="/ban-do" element={<FarmingAreaMapPage />} />
        <Route path="/nguon-cung" element={<h1>Trang nguồn cung</h1>} />
      </Routes>
    </MemoryRouter>,
  )
}

describe('FarmingAreaMapPage & FarmingMapSection (S3-06)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('shows loading state then renders all 5 areas in sort_order, OSM attribution, privacy notice, and creates zero markers when coordinates are null', async () => {
    const user = userEvent.setup()
    let resolveMap
    const pendingMap = new Promise((resolve) => {
      resolveMap = resolve
    })

    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      if (String(input).includes('/api/v1/map/areas')) {
        return pendingMap
      }
      return Promise.resolve(jsonResponse({ message: 'Not mocked' }, 404))
    })

    renderMapPage('/ban-do')

    expect(
      screen.getByRole('heading', { level: 1, name: /bản đồ vùng nuôi tôm hùm sông cầu/i }),
    ).toBeInTheDocument()
    expect(screen.getByRole('status', { name: /đang tải dữ liệu bản đồ vùng nuôi/i })).toBeInTheDocument()

    resolveMap(
      jsonResponse({
        data: MOCK_MAP_AREAS_NULL_COORDS,
        meta: {
          location_precision: 'area_only',
          total_areas: 5,
          total_open_listings: 8,
        },
      }),
    )

    await waitFor(() => {
      expect(screen.getByText('Phường Xuân Đài')).toBeInTheDocument()
    })

    // Đủ 5 khu vực đúng thứ tự sort_order với số liệu thật từ API S3-03
    const areaCards = screen.getAllByRole('listitem').filter((el) => el.closest('ul[aria-label="Danh sách khu vực nuôi trồng"]'))
    expect(areaCards).toHaveLength(5)
    expect(areaCards.map((item) => within(item).getByRole('heading', { level: 2 }).textContent)).toEqual([
      'Phường Xuân Đài',
      'Phường Sông Cầu',
      'Xã Xuân Thọ',
      'Xã Xuân Cảnh',
      'Xã Xuân Lộc',
    ])

    expect(within(areaCards[0]).getByText(/5 nguồn cung đang mở/i)).toBeInTheDocument()
    expect(within(areaCards[0]).getByText(/450\.500/)).toBeInTheDocument()
    expect(within(areaCards[0]).getByText(/3 hộ đã xác minh/i)).toBeInTheDocument()

    // Liên kết lọc theo khu vực trỏ đúng /nguon-cung?area_id=<id>
    expect(
      within(areaCards[0]).getByRole('link', { name: /xem nguồn cung tại phường xuân đài/i }),
    ).toHaveAttribute('href', '/nguon-cung?area_id=1')

    // Ghi chú quyền riêng tư vị trí bè nuôi & thông báo chưa có tọa độ xác thực
    expect(
      screen.getByText(/chỉ hiển thị thông tin theo khu vực hành chính nhằm bảo vệ quyền riêng tư vị trí bè nuôi/i),
    ).toBeInTheDocument()
    expect(screen.getByText(/chưa có tọa độ tâm xác thực/i)).toBeInTheDocument()

    // Leaflet + OpenStreetMap attribution bắt buộc, và KHÔNG tạo marker nào khi cả 5 khu vực đều null
    await waitFor(() => {
      expect(leafletSpies.map).toHaveBeenCalledTimes(1)
    })
    expect(leafletSpies.tileLayer).toHaveBeenCalledWith(
      expect.stringContaining('tile.openstreetmap.org'),
      expect.objectContaining({
        attribution: expect.stringContaining('OpenStreetMap'),
      }),
    )
    expect(leafletSpies.circleMarker).not.toHaveBeenCalled()
    expect(screen.getByText(/© OpenStreetMap contributors/i)).toBeInTheDocument()

    // Tương tác bàn phím chọn khu vực cập nhật aria-pressed
    const selectAreaBtn = within(areaCards[1]).getByRole('button', { name: /chọn khu vực phường sông cầu/i })
    expect(selectAreaBtn).toHaveAttribute('aria-pressed', 'false')
    await user.click(selectAreaBtn)
    expect(selectAreaBtn).toHaveAttribute('aria-pressed', 'true')
  })

  it('creates area-level markers ONLY for areas with valid verified coordinates and skips null-coordinate areas', async () => {
    const mixedAreas = MOCK_MAP_AREAS_NULL_COORDS.map((area) =>
      area.id === 1
        ? { ...area, latitude: 13.4555, longitude: 109.2222 }
        : area,
    )

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({
        data: mixedAreas,
        meta: {
          location_precision: 'area_only',
          total_areas: 5,
          total_open_listings: 8,
        },
      }),
    )

    renderMapPage('/ban-do')

    await waitFor(() => {
      expect(screen.getByText('Phường Xuân Đài')).toBeInTheDocument()
    })

    // Chỉ tạo đúng 1 marker cho area 1 có tọa độ hợp lệ, bỏ qua 4 khu vực null
    await waitFor(() => {
      expect(leafletSpies.circleMarker).toHaveBeenCalledTimes(1)
    })
    expect(leafletSpies.circleMarker).toHaveBeenCalledWith(
      [13.4555, 109.2222],
      expect.any(Object),
    )
  })

  it('renders honest empty state and error state with retry recovery cleanly', async () => {
    const user = userEvent.setup()
    let mode = 'error'

    vi.spyOn(globalThis, 'fetch').mockImplementation(() => {
      if (mode === 'error') {
        return Promise.resolve(jsonResponse({ message: 'Không thể tải dữ liệu bản đồ.' }, 500))
      }
      if (mode === 'empty') {
        return Promise.resolve(
          jsonResponse({
            data: [],
            meta: { location_precision: 'area_only', total_areas: 0, total_open_listings: 0 },
          }),
        )
      }
      return Promise.resolve(
        jsonResponse({
          data: MOCK_MAP_AREAS_NULL_COORDS,
          meta: { location_precision: 'area_only', total_areas: 5, total_open_listings: 8 },
        }),
      )
    })

    renderMapPage('/ban-do')

    await waitFor(() => {
      expect(screen.getByRole('alert')).toBeInTheDocument()
    })

    mode = 'empty'
    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getByText(/chưa có khu vực nuôi trồng nào đang hoạt động/i)).toBeInTheDocument()
    })

    // Tải lại từ nút thử lại hoặc xác nhận không render thẻ giả
    expect(screen.queryByText('Phường Xuân Đài')).not.toBeInTheDocument()
  })

  it('renders Homepage Section 9 (FarmingMapSection) with real S3-03 areas, privacy notice, and link to /ban-do', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      jsonResponse({
        data: MOCK_MAP_AREAS_NULL_COORDS,
        meta: {
          location_precision: 'area_only',
          total_areas: 5,
          total_open_listings: 8,
        },
      }),
    )

    render(
      <MemoryRouter>
        <FarmingMapSection />
      </MemoryRouter>,
    )

    expect(
      screen.getByRole('region', { name: /bản đồ vùng nuôi sông cầu/i }),
    ).toBeInTheDocument()

    await waitFor(() => {
      expect(screen.getByText('Phường Xuân Đài')).toBeInTheDocument()
    })

    expect(
      screen.getByRole('link', { name: /mở bản đồ vùng nuôi đầy đủ/i }),
    ).toHaveAttribute('href', '/ban-do')
    expect(
      screen.getByText(/bảo vệ quyền riêng tư vị trí bè nuôi/i),
    ).toBeInTheDocument()
  })
})
