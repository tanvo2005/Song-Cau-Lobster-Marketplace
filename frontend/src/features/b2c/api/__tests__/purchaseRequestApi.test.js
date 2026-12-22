import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import {
  cancelPurchaseRequest,
  closePurchaseRequest,
  createPurchaseRequest,
  fetchPurchaseRequests,
  markPurchaseRequestViewed,
  respondPurchaseRequest,
} from '../purchaseRequestApi'

const BASE = 'http://localhost:8000/api/v1'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

describe('purchaseRequestApi URL & contract tests (real httpClient + fetch mock, all 6 functions)', () => {
  let fetchSpy

  beforeEach(() => {
    setToken('b2c-contract-token')
    fetchSpy = vi.spyOn(globalThis, 'fetch')
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('calls exact single-/api/v1 URLs with expected method, query, body, and response shape', async () => {
    fetchSpy
      .mockResolvedValueOnce(jsonResponse({ data: { id: 501, status: 'new' } }, 201))
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 501 }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 501, status: 'cancelled' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 501, status: 'viewed' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 501, status: 'responded' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 501, status: 'closed' } }))

    const created = await createPurchaseRequest({
      listing_id: 101,
      quantity_kg: '2.5',
      contact_name: 'Khách A',
      contact_phone: '0905123456',
      note: 'Giao sáng',
    })
    expect(created.data.id).toBe(501)
    expect(fetchSpy.mock.calls[0][0]).toBe(`${BASE}/purchase-requests`)
    expect(fetchSpy.mock.calls[0][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[0][1].body)).toEqual({
      listing_id: 101,
      quantity_kg: '2.5',
      contact_name: 'Khách A',
      contact_phone: '0905123456',
      note: 'Giao sáng',
    })

    const listed = await fetchPurchaseRequests({ status: 'new', page: 2, perPage: 15 })
    expect(listed.data).toEqual([{ id: 501 }])
    expect(fetchSpy.mock.calls[1][0]).toBe(`${BASE}/purchase-requests?status=new&page=2&per_page=15`)
    expect(fetchSpy.mock.calls[1][1].method).toBe('GET')

    await cancelPurchaseRequest(501)
    expect(fetchSpy.mock.calls[2][0]).toBe(`${BASE}/purchase-requests/501/cancel`)
    expect(fetchSpy.mock.calls[2][1].method).toBe('POST')

    await markPurchaseRequestViewed(501)
    expect(fetchSpy.mock.calls[3][0]).toBe(`${BASE}/purchase-requests/501/view`)
    expect(fetchSpy.mock.calls[3][1].method).toBe('POST')

    await respondPurchaseRequest(501, '  Tôm còn tươi sống  ')
    expect(fetchSpy.mock.calls[4][0]).toBe(`${BASE}/purchase-requests/501/respond`)
    expect(fetchSpy.mock.calls[4][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[4][1].body)).toEqual({ response_note: 'Tôm còn tươi sống' })

    await closePurchaseRequest(501, '  Hoàn tất  ')
    expect(fetchSpy.mock.calls[5][0]).toBe(`${BASE}/purchase-requests/501/close`)
    expect(fetchSpy.mock.calls[5][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[5][1].body)).toEqual({ response_note: 'Hoàn tất' })
  })
})
