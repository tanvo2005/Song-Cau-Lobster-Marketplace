import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchPublicStats } from '../discoveryApi'

describe('fetchPublicStats API contract (real httpClient + fetch spy)', () => {
  const originalFetch = globalThis.fetch

  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    globalThis.fetch = originalFetch
    vi.restoreAllMocks()
  })

  it('calls exact GET /api/v1/public/stats without Authorization header and returns normalized metrics', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            farms_count: 14,
            rafts_count: 32,
            open_supply_quantity_kg: '1250.500',
          },
        }),
        {
          status: 200,
          headers: { 'Content-Type': 'application/json' },
        },
      ),
    )
    globalThis.fetch = fetchMock

    const result = await fetchPublicStats()

    expect(fetchMock).toHaveBeenCalledTimes(1)
    const [url, init] = fetchMock.mock.calls[0]
    expect(url).toBe('http://localhost:8000/api/v1/public/stats')
    expect(init.method).toBe('GET')
    expect(init.headers?.Authorization).toBeUndefined()
    expect(result).toEqual({
      farms_count: 14,
      rafts_count: 32,
      open_supply_quantity_kg: '1250.500',
    })
  })

  it('returns null when response payload is not a valid stats object', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ data: [] }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )

    const result = await fetchPublicStats()
    expect(result).toBeNull()
  })
})
