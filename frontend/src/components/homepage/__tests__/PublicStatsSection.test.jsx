import { act, render, screen, waitFor } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { formatQuantityKg } from '../../../lib/quantityFormat'
import { useCountUp } from '../../../lib/motion'
import PublicStatsSection from '../PublicStatsSection'
import * as discoveryApi from '../../../features/discovery/api/discoveryApi'

function CountUpProbe({ mode, target, active = true, immediate = false, duration = 1000 }) {
  const display = useCountUp({ mode, target, active, immediate, duration })
  return <output data-testid="count-output">{display}</output>
}

describe('useCountUp (Slice B2)', () => {
  let rafQueue = []
  let nowMs = 0

  beforeEach(() => {
    rafQueue = []
    nowMs = 0
    vi.spyOn(performance, 'now').mockImplementation(() => nowMs)
    vi.spyOn(window, 'requestAnimationFrame').mockImplementation((cb) => {
      const id = rafQueue.length + 1
      rafQueue.push({ id, cb, cancelled: false })
      return id
    })
    vi.spyOn(window, 'cancelAnimationFrame').mockImplementation((id) => {
      const item = rafQueue.find((entry) => entry.id === id)
      if (item) {
        item.cancelled = true
      }
    })
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  function flushFramesTo(timestampMs) {
    nowMs = timestampMs
    const pending = rafQueue.splice(0, rafQueue.length)
    for (const entry of pending) {
      if (!entry.cancelled) {
        entry.cb(timestampMs)
      }
    }
  }

  it.each([
    ['0', '0 kg'],
    ['0.000', '0 kg'],
    ['0.500', '0,5 kg'],
    ['52.000', '52 kg'],
    ['1250.500', '1.250,5 kg'],
    ['987654321.125', '987.654.321,125 kg'],
  ])(
    'animates only integer kg part and ends on exact formatQuantityKg(%s) === %s',
    (rawDecimal, expectedFinal) => {
      expect(formatQuantityKg(rawDecimal)).toBe(expectedFinal)

      render(<CountUpProbe mode="quantity_kg" target={rawDecimal} active duration={1000} />)

      // Mid-frame must never show fractional noise when counting integer part
      act(() => {
        flushFramesTo(0)
      })
      act(() => {
        flushFramesTo(500)
      })
      const midText = screen.getByTestId('count-output').textContent
      if (rawDecimal === '1250.500' || rawDecimal === '987654321.125') {
        expect(midText).not.toContain(',')
        expect(midText.endsWith(' kg')).toBe(true)
      }

      // Completion frame must equal formatQuantityKg(rawDecimal) verbatim
      act(() => {
        flushFramesTo(1000)
      })
      expect(screen.getByTestId('count-output')).toHaveTextContent(expectedFinal)
    },
  )

  it('renders exact final value immediately without rAF when immediate/reducedMotion is true', () => {
    render(<CountUpProbe mode="quantity_kg" target="1250.500" active={false} immediate />)
    expect(screen.getByTestId('count-output')).toHaveTextContent('1.250,5 kg')
    expect(window.requestAnimationFrame).not.toHaveBeenCalled()
  })

  it('formats integer counts with Vietnamese thousand grouping', () => {
    render(<CountUpProbe mode="integer" target={1250} active duration={800} />)
    act(() => {
      flushFramesTo(0)
    })
    act(() => {
      flushFramesTo(800)
    })
    expect(screen.getByTestId('count-output')).toHaveTextContent('1.250')
  })
})

describe('PublicStatsSection (Slice B2)', () => {
  const originalRequestIdleCallback = window.requestIdleCallback
  const originalCancelIdleCallback = window.cancelIdleCallback

  beforeEach(() => {
    vi.restoreAllMocks()
    window.requestIdleCallback = (cb) => {
      const id = window.setTimeout(() => cb({ didTimeout: false, timeRemaining: () => 50 }), 0)
      return id
    }
    window.cancelIdleCallback = (id) => window.clearTimeout(id)
  })

  afterEach(() => {
    window.requestIdleCallback = originalRequestIdleCallback
    window.cancelIdleCallback = originalCancelIdleCallback
    vi.restoreAllMocks()
  })

  it('defers fetch until idle, displays exact approved labels (never "lồng bè"), sr-only final values, aria-hidden counters, and no aria-live', async () => {
    const fetchSpy = vi.spyOn(discoveryApi, 'fetchPublicStats').mockResolvedValue({
      farms_count: 18,
      rafts_count: 42,
      open_supply_quantity_kg: '1250.500',
    })

    const { container } = render(<PublicStatsSection minFarmsOverride={0} />)

    // Deferred: must not fire synchronously during initial render
    expect(fetchSpy).not.toHaveBeenCalled()

    await waitFor(() => {
      expect(screen.getByText('Hộ nuôi tham gia')).toBeInTheDocument()
    })

    expect(fetchSpy).toHaveBeenCalledTimes(1)
    expect(screen.getByText('Bè nuôi đang hoạt động')).toBeInTheDocument()
    expect(screen.getByText('Nguồn cung đang mở')).toBeInTheDocument()
    expect(container.textContent).not.toContain('lồng bè')

    // Accessible final values in sr-only, animated counters aria-hidden, and zero aria-live on counters
    const srValues = Array.from(container.querySelectorAll('.sr-only')).map((el) => el.textContent)
    expect(srValues).toContain('18')
    expect(srValues).toContain('42')
    expect(srValues).toContain('1.250,5 kg')

    const visualValues = container.querySelectorAll('.public-stats__value')
    expect(visualValues).toHaveLength(3)
    visualValues.forEach((el) => {
      expect(el).toHaveAttribute('aria-hidden', 'true')
      expect(el).not.toHaveAttribute('aria-live')
    })
  })

  it('silently hides entire section when all three metrics are zero', async () => {
    vi.spyOn(discoveryApi, 'fetchPublicStats').mockResolvedValue({
      farms_count: 0,
      rafts_count: 0,
      open_supply_quantity_kg: '0.000',
    })

    const { container } = render(<PublicStatsSection minFarmsOverride={0} />)

    await waitFor(() => {
      expect(discoveryApi.fetchPublicStats).toHaveBeenCalledTimes(1)
    })

    expect(container.querySelector('.public-stats-section')).toBeNull()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('silently hides entire section when farms_count is below configurable minFarms threshold', async () => {
    vi.spyOn(discoveryApi, 'fetchPublicStats').mockResolvedValue({
      farms_count: 2,
      rafts_count: 5,
      open_supply_quantity_kg: '320.000',
    })

    const { container } = render(<PublicStatsSection minFarmsOverride={5} />)

    await waitFor(() => {
      expect(discoveryApi.fetchPublicStats).toHaveBeenCalledTimes(1)
    })

    expect(container.querySelector('.public-stats-section')).toBeNull()
  })

  it('silently hides section without retries or error alert when API returns 429 or fails', async () => {
    const rateLimitError = Object.assign(new Error('Too Many Requests'), { status: 429 })
    const fetchSpy = vi.spyOn(discoveryApi, 'fetchPublicStats').mockRejectedValue(rateLimitError)

    const { container } = render(<PublicStatsSection minFarmsOverride={0} />)

    await waitFor(() => {
      expect(fetchSpy).toHaveBeenCalledTimes(1)
    })

    expect(container.querySelector('.public-stats-section')).toBeNull()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
    expect(fetchSpy).toHaveBeenCalledTimes(1)
  })
})
