import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const { loadLeafletMock } = vi.hoisted(() => ({
  loadLeafletMock: vi.fn(),
}))

vi.mock('../../../../lib/leafletLoader', () => ({
  loadLeaflet: loadLeafletMock,
}))

import { AreaMapPanel } from '../AreaMapPanel'

function buildMockLeaflet() {
  const removeSpy = vi.fn()
  const setViewSpy = vi.fn()
  const clearLayersSpy = vi.fn()
  const layerGroupInstance = {
    addTo: vi.fn().mockReturnThis(),
    clearLayers: clearLayersSpy,
  }
  const tileLayerInstance = {
    addTo: vi.fn().mockReturnThis(),
  }
  const mapInstance = {
    setView: setViewSpy,
    remove: removeSpy,
  }

  return {
    L: {
      map: vi.fn(() => mapInstance),
      tileLayer: vi.fn(() => tileLayerInstance),
      layerGroup: vi.fn(() => layerGroupInstance),
      circleMarker: vi.fn(() => ({
        bindPopup: vi.fn().mockReturnThis(),
        on: vi.fn().mockReturnThis(),
        addTo: vi.fn().mockReturnThis(),
      })),
    },
    removeSpy,
  }
}

describe('AreaMapPanel lazy loading', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('shows loading state while Leaflet loads, renders map when resolved, and cleans up on unmount', async () => {
    let resolveLeaflet
    loadLeafletMock.mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveLeaflet = resolve
        }),
    )
    const { L, removeSpy } = buildMockLeaflet()

    const { unmount } = render(<AreaMapPanel areas={[]} />)

    expect(screen.getByText(/đang tải bản đồ/i)).toBeInTheDocument()

    resolveLeaflet(L)

    await waitFor(() => {
      expect(screen.queryByText(/đang tải bản đồ/i)).not.toBeInTheDocument()
    })
    expect(L.map).toHaveBeenCalledTimes(1)

    unmount()
    expect(removeSpy).toHaveBeenCalledTimes(1)
  })

  it('shows error state with retry button when Leaflet fails to load and recovers on retry', async () => {
    const user = userEvent.setup()
    const { L } = buildMockLeaflet()

    loadLeafletMock.mockRejectedValueOnce(new Error('Chunk load failed'))
    loadLeafletMock.mockResolvedValueOnce(L)

    render(<AreaMapPanel areas={[]} />)

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent(/không thể tải bản đồ/i)
    })

    await user.click(screen.getByRole('button', { name: /thử tải lại bản đồ/i }))

    await waitFor(() => {
      expect(L.map).toHaveBeenCalledTimes(1)
      expect(screen.queryByRole('alert')).not.toBeInTheDocument()
    })
  })
})
