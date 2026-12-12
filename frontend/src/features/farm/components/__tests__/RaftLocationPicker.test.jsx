import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const adapterSpies = vi.hoisted(() => {
  const state = {
    onCoordinateChange: null,
    center: { latitude: 13.455, longitude: 109.223 },
  }
  const setPin = vi.fn()
  const clearPin = vi.fn()
  const invalidateSize = vi.fn()
  const destroy = vi.fn()
  const getCenter = vi.fn(() => state.center)
  const mount = vi.fn(async (_container, options) => {
    state.onCoordinateChange = options?.onCoordinateChange ?? null
    return {
      setPin,
      clearPin,
      invalidateSize,
      getCenter,
      destroy,
    }
  })

  return {
    state,
    mount,
    setPin,
    clearPin,
    invalidateSize,
    getCenter,
    destroy,
  }
})

vi.mock('../../lib/raftMapAdapter', () => ({
  mountRaftMapPicker: adapterSpies.mount,
}))

import { RaftFormModal } from '../RaftFormModal'

const AREAS_FIXTURE = [
  { id: 1, code: 'PHUONG_XUAN_DAI', name: 'Phường Xuân Đài', level: 'ward' },
  { id: 2, code: 'PHUONG_SONG_CAU', name: 'Phường Sông Cầu', level: 'ward' },
]

function setGeoEnvironment({ geolocation, isSecureContext = true }) {
  Object.defineProperty(window, 'isSecureContext', {
    configurable: true,
    value: isSecureContext,
  })
  Object.defineProperty(navigator, 'geolocation', {
    configurable: true,
    value: geolocation,
  })
}

function renderRaftModal(props = {}) {
  const onClose = props.onClose ?? vi.fn()
  const onSubmit = props.onSubmit ?? vi.fn().mockResolvedValue(undefined)
  render(
    <RaftFormModal
      isOpen
      raft={props.raft ?? null}
      areas={AREAS_FIXTURE}
      onClose={onClose}
      onSubmit={onSubmit}
    />,
  )
  return { onClose, onSubmit }
}

describe('RaftFormModal + RaftLocationPicker', () => {
  const originalGeoDescriptor = Object.getOwnPropertyDescriptor(navigator, 'geolocation')
  const originalSecureDescriptor = Object.getOwnPropertyDescriptor(window, 'isSecureContext')

  beforeEach(() => {
    vi.clearAllMocks()
    adapterSpies.state.onCoordinateChange = null
    adapterSpies.state.center = { latitude: 13.455, longitude: 109.223 }
    adapterSpies.mount.mockImplementation(async (_container, options) => {
      adapterSpies.state.onCoordinateChange = options?.onCoordinateChange ?? null
      return {
        setPin: adapterSpies.setPin,
        clearPin: adapterSpies.clearPin,
        invalidateSize: adapterSpies.invalidateSize,
        getCenter: adapterSpies.getCenter,
        destroy: adapterSpies.destroy,
      }
    })
    setGeoEnvironment({
      isSecureContext: true,
      geolocation: { getCurrentPosition: vi.fn() },
    })
  })

  afterEach(() => {
    vi.restoreAllMocks()
    if (originalGeoDescriptor) {
      Object.defineProperty(navigator, 'geolocation', originalGeoDescriptor)
    } else {
      delete navigator.geolocation
    }
    if (originalSecureDescriptor) {
      Object.defineProperty(window, 'isSecureContext', originalSecureDescriptor)
    }
  })

  it('does NOT auto-invoke Geolocation or mount Leaflet on open, keeps map collapsed, and disables clear button when empty', () => {
    const getCurrentPosition = vi.fn()
    setGeoEnvironment({ geolocation: { getCurrentPosition }, isSecureContext: true })

    renderRaftModal()
    const dialog = screen.getByRole('dialog')

    expect(getCurrentPosition).not.toHaveBeenCalled()
    expect(adapterSpies.mount).not.toHaveBeenCalled()

    const mapToggle = within(dialog).getByRole('button', { name: /chọn trên bản đồ/i })
    expect(mapToggle).toHaveAttribute('aria-expanded', 'false')
    expect(within(dialog).getByRole('button', { name: /xóa vị trí/i })).toBeDisabled()
  })

  it('syncs map pin and coordinate inputs two-way, supports keyboard center pin, clears location, and destroys map on hide', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const { onSubmit } = renderRaftModal()
    const dialog = screen.getByRole('dialog')

    // Mở bản đồ
    const mapToggle = within(dialog).getByRole('button', { name: /chọn trên bản đồ/i })
    await user.click(mapToggle)

    await waitFor(() => {
      expect(adapterSpies.mount).toHaveBeenCalledTimes(1)
    })
    expect(mapToggle).toHaveAttribute('aria-expanded', 'true')
    expect(within(dialog).getByText(/© OpenStreetMap contributors/i)).toBeInTheDocument()

    // Bấm bản đồ / kéo ghim cập nhật 2 ô tọa độ làm tròn tối đa 7 số lẻ
    adapterSpies.state.onCoordinateChange(13.45123456789, 109.22345678912)
    await waitFor(() => {
      expect(within(dialog).getByLabelText(/vĩ độ/i)).toHaveValue('13.4512346')
      expect(within(dialog).getByLabelText(/kinh độ/i)).toHaveValue('109.2234568')
    })

    // Gõ tay dấu phẩy thập phân kiểu Việt -> di chuyển ghim
    const latInput = within(dialog).getByLabelText(/vĩ độ/i)
    const lngInput = within(dialog).getByLabelText(/kinh độ/i)
    await user.clear(latInput)
    await user.type(latInput, '13,46111')
    await user.clear(lngInput)
    await user.type(lngInput, '109,23111')

    await waitFor(() => {
      expect(adapterSpies.setPin).toHaveBeenLastCalledWith(13.46111, 109.23111, { pan: true })
    })

    // Đặt ghim ở tâm bản đồ bằng bàn phím
    adapterSpies.state.center = { latitude: 13.47000012, longitude: 109.24000089 }
    await user.click(within(dialog).getByRole('button', { name: /đặt ghim ở tâm bản đồ/i }))
    await waitFor(() => {
      expect(latInput).toHaveValue('13.4700001')
      expect(lngInput).toHaveValue('109.2400009')
    })

    // Xóa vị trí
    const clearBtn = within(dialog).getByRole('button', { name: /xóa vị trí/i })
    expect(clearBtn).toBeEnabled()
    await user.click(clearBtn)

    expect(latInput).toHaveValue('')
    expect(lngInput).toHaveValue('')
    expect(adapterSpies.clearPin).toHaveBeenCalled()
    expect(clearBtn).toBeDisabled()

    // Ẩn bản đồ -> gọi destroy()
    await user.click(within(dialog).getByRole('button', { name: /ẩn bản đồ/i }))
    expect(adapterSpies.destroy).toHaveBeenCalledTimes(1)

    // Nhập lại với dấu phẩy và submit -> POST payload gửi số làm tròn 7 số lẻ, không gửi location_visibility
    await user.type(within(dialog).getByLabelText(/mã bè/i), 'BE-MAP')
    await user.selectOptions(within(dialog).getByLabelText(/khu vực nuôi/i), '1')
    await user.type(latInput, '13,451234567')
    await user.type(lngInput, '109,223456789')
    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledTimes(1)
    })
    expect(onSubmit).toHaveBeenCalledWith({
      code: 'BE-MAP',
      name: null,
      area_id: 1,
      latitude: 13.4512346,
      longitude: 109.2234568,
      note: null,
    })
    expect(onSubmit.mock.calls[0][0]).not.toHaveProperty('location_visibility')
    // Không gọi bất kỳ dịch vụ bên ngoài nào (Nominatim / geocoding / analytics)
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('locates current device position on click, shows loading, accuracy, reminder, soft distance warning (non-blocking), and auto-opens map', async () => {
    const user = userEvent.setup()
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    let pendingSuccess = null
    const getCurrentPosition = vi.fn((onSuccess) => {
      pendingSuccess = onSuccess
    })
    setGeoEnvironment({ geolocation: { getCurrentPosition }, isSecureContext: true })

    const { onSubmit } = renderRaftModal()
    const dialog = screen.getByRole('dialog')

    const locateBtn = within(dialog).getByRole('button', { name: /dùng vị trí hiện tại của tôi/i })
    await user.click(locateBtn)

    // Trạng thái đang định vị + đúng tùy chọn Geolocation
    expect(getCurrentPosition).toHaveBeenCalledWith(
      expect.any(Function),
      expect.any(Function),
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
    )
    expect(within(dialog).getByRole('button', { name: /đang xác định vị trí/i })).toBeDisabled()

    // Giả lập định vị thành công ở xa Sông Cầu (> 30 km) và sai số lớn (> 100 m)
    pendingSuccess({
      coords: {
        latitude: 10.77691234,
        longitude: 106.70091234,
        accuracy: 185.4,
      },
    })

    await waitFor(() => {
      expect(within(dialog).getByLabelText(/vĩ độ/i)).toHaveValue('10.7769123')
      expect(within(dialog).getByLabelText(/kinh độ/i)).toHaveValue('106.7009123')
    })

    // Tự mở bản đồ + đặt ghim
    await waitFor(() => {
      expect(adapterSpies.mount).toHaveBeenCalledTimes(1)
    })

    // Lời nhắc kéo ghim + sai số ±185 m + cảnh báo độ chính xác + cảnh báo mềm khoảng cách
    expect(
      within(dialog).getByText(/đây là vị trí thiết bị của bạn\. nếu bạn không đang ở bè, hãy kéo ghim tới đúng vị trí/i),
    ).toBeInTheDocument()
    expect(within(dialog).getByText(/±185 m/i)).toBeInTheDocument()
    expect(within(dialog).getByText(/chưa cao/i)).toBeInTheDocument()
    expect(within(dialog).getByText(/cách khu vực sông cầu khoảng/i)).toBeInTheDocument()

    // Cảnh báo khoảng cách là cảnh báo mềm -> vẫn cho lưu
    await user.type(within(dialog).getByLabelText(/mã bè/i), 'BE-GEO')
    await user.selectOptions(within(dialog).getByLabelText(/khu vực nuôi/i), '1')
    await user.click(within(dialog).getByRole('button', { name: /thêm bè nuôi/i }))

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledWith(
        expect.objectContaining({
          code: 'BE-GEO',
          latitude: 10.7769123,
          longitude: 106.7009123,
        }),
      )
    })
    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it.each([
    {
      label: 'unsupported browser',
      setup: () => setGeoEnvironment({ geolocation: undefined, isSecureContext: true }),
      expectedPattern: /không hỗ trợ tự định vị/i,
    },
    {
      label: 'insecure context',
      setup: () =>
        setGeoEnvironment({
          geolocation: { getCurrentPosition: vi.fn() },
          isSecureContext: false,
        }),
      expectedPattern: /https hoặc localhost/i,
    },
    {
      label: 'permission denied',
      setup: () =>
        setGeoEnvironment({
          isSecureContext: true,
          geolocation: {
            getCurrentPosition: (_ok, onErr) => onErr({ code: 1 }),
          },
        }),
      expectedPattern: /chưa cấp quyền truy cập vị trí/i,
    },
    {
      label: 'position unavailable',
      setup: () =>
        setGeoEnvironment({
          isSecureContext: true,
          geolocation: {
            getCurrentPosition: (_ok, onErr) => onErr({ code: 2 }),
          },
        }),
      expectedPattern: /chưa xác định được vị trí thiết bị/i,
    },
    {
      label: 'timeout',
      setup: () =>
        setGeoEnvironment({
          isSecureContext: true,
          geolocation: {
            getCurrentPosition: (_ok, onErr) => onErr({ code: 3 }),
          },
        }),
      expectedPattern: /quá thời gian xác định vị trí/i,
    },
  ])('handles Geolocation error gracefully: $label', async ({ setup, expectedPattern }) => {
    const user = userEvent.setup()
    setup()
    renderRaftModal()
    const dialog = screen.getByRole('dialog')

    await user.click(within(dialog).getByRole('button', { name: /dùng vị trí hiện tại của tôi/i }))

    await waitFor(() => {
      expect(within(dialog).getByText(expectedPattern)).toBeInTheDocument()
    })

    // Nhập tay vẫn dùng được bình thường sau khi lỗi định vị
    const latInput = within(dialog).getByLabelText(/vĩ độ/i)
    await user.type(latInput, '13.45')
    expect(latInput).toHaveValue('13.45')
  })

  it('pre-populates saved pin on edit mode and submits cleared coordinates as null via PATCH', async () => {
    const user = userEvent.setup()
    const { onSubmit } = renderRaftModal({
      raft: {
        id: 10,
        code: 'BE-01',
        name: 'Bè số 1',
        area_id: 1,
        latitude: 13.4512345,
        longitude: 109.2234567,
        note: 'Bè cũ',
      },
    })
    const dialog = screen.getByRole('dialog')

    expect(within(dialog).getByLabelText(/vĩ độ/i)).toHaveValue('13.4512345')
    expect(within(dialog).getByLabelText(/kinh độ/i)).toHaveValue('109.2234567')
    expect(within(dialog).getByRole('button', { name: /xóa vị trí/i })).toBeEnabled()

    await user.click(within(dialog).getByRole('button', { name: /chọn trên bản đồ/i }))
    await waitFor(() => {
      expect(adapterSpies.mount).toHaveBeenCalledWith(
        expect.any(HTMLElement),
        expect.objectContaining({
          initialPin: { latitude: 13.4512345, longitude: 109.2234567 },
        }),
      )
    })

    await user.click(within(dialog).getByRole('button', { name: /xóa vị trí/i }))
    await user.click(within(dialog).getByRole('button', { name: /lưu thay đổi/i }))

    await waitFor(() => {
      expect(onSubmit).toHaveBeenCalledWith(
        expect.objectContaining({
          code: 'BE-01',
          latitude: null,
          longitude: null,
        }),
      )
    })
  })

  it('shows map loading state and error state with retry when Leaflet fails to mount', async () => {
    const user = userEvent.setup()
    adapterSpies.mount.mockRejectedValueOnce(new Error('Leaflet chunk failed'))

    renderRaftModal()
    const dialog = screen.getByRole('dialog')

    await user.click(within(dialog).getByRole('button', { name: /chọn trên bản đồ/i }))

    await waitFor(() => {
      expect(within(dialog).getByText(/không thể tải bản đồ lúc này/i)).toBeInTheDocument()
    })

    await user.click(within(dialog).getByRole('button', { name: /thử tải lại bản đồ/i }))

    await waitFor(() => {
      expect(adapterSpies.mount).toHaveBeenCalledTimes(2)
      expect(within(dialog).queryByText(/không thể tải bản đồ lúc này/i)).not.toBeInTheDocument()
    })
  })
})
