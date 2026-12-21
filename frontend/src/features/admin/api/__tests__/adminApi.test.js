import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import {
  approveAdminVerificationRequest,
  createAdminCatalogItem,
  downloadPrivateVerificationDocument,
  fetchAdminCatalog,
  fetchAdminOrderDetail,
  fetchAdminOrders,
  fetchAdminRfqDetail,
  fetchAdminRfqs,
  fetchAdminStats,
  fetchAdminSupplyListingDetail,
  fetchAdminSupplyListings,
  fetchAdminUsers,
  fetchAdminVerificationRequestDetail,
  fetchAdminVerificationRequests,
  lockAdminUser,
  moderateAdminSupplyListing,
  rejectAdminVerificationRequest,
  unlockAdminUser,
  updateAdminCatalogItem,
} from '../adminApi'

const BASE = 'http://localhost:8000/api/v1'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

describe('adminApi URL & contract tests (real httpClient + fetch mock, all 19 functions)', () => {
  let fetchSpy

  beforeEach(() => {
    setToken('admin-contract-token')
    fetchSpy = vi.spyOn(globalThis, 'fetch')
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('calls exact single-/api/v1 URLs for verification request queue, detail, approve, reject, and private Blob download', async () => {
    fetchSpy
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 1 }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 15, status: 'pending' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 15, status: 'approved' }, message: 'OK' }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 15, status: 'rejected' }, message: 'OK' }))
      .mockResolvedValueOnce(
        new Response(new Blob(['png-data'], { type: 'image/png' }), {
          status: 200,
          headers: { 'Content-Type': 'image/png' },
        }),
      )

    const listRes = await fetchAdminVerificationRequests({ status: 'pending', page: 2, perPage: 10 })
    expect(listRes.data).toEqual([{ id: 1 }])
    expect(fetchSpy.mock.calls[0][0]).toBe(`${BASE}/admin/verification-requests?status=pending&page=2&per_page=10`)
    expect(fetchSpy.mock.calls[0][1].method).toBe('GET')

    const detailRes = await fetchAdminVerificationRequestDetail(15)
    expect(detailRes).toEqual({ id: 15, status: 'pending' })
    expect(fetchSpy.mock.calls[1][0]).toBe(`${BASE}/admin/verification-requests/15`)
    expect(fetchSpy.mock.calls[1][1].method).toBe('GET')

    await approveAdminVerificationRequest(15, '  Hợp lệ  ')
    expect(fetchSpy.mock.calls[2][0]).toBe(`${BASE}/admin/verification-requests/15/approve`)
    expect(fetchSpy.mock.calls[2][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[2][1].body)).toEqual({ review_note: 'Hợp lệ' })

    await rejectAdminVerificationRequest(15, '  Thiếu giấy tờ rõ nét  ')
    expect(fetchSpy.mock.calls[3][0]).toBe(`${BASE}/admin/verification-requests/15/reject`)
    expect(fetchSpy.mock.calls[3][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[3][1].body)).toEqual({ review_note: 'Thiếu giấy tờ rõ nét' })

    const blob = await downloadPrivateVerificationDocument(41)
    expect(blob).toBeInstanceOf(Blob)
    expect(fetchSpy.mock.calls[4][0]).toBe(`${BASE}/verification-documents/41/download`)
    expect(fetchSpy.mock.calls[4][1].method).toBe('GET')
  })

  it('calls exact single-/api/v1 URLs for supply listing moderation (list, detail, moderate)', async () => {
    fetchSpy
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 31 }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 31, status: 'pending_review' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 31, status: 'hidden' }, message: 'OK' }))

    const listRes = await fetchAdminSupplyListings({ status: 'pending_review', page: 1, perPage: 20 })
    expect(listRes.data).toEqual([{ id: 31 }])
    expect(fetchSpy.mock.calls[0][0]).toBe(`${BASE}/admin/supply-listings?status=pending_review&page=1&per_page=20`)
    expect(fetchSpy.mock.calls[0][1].method).toBe('GET')

    const detailRes = await fetchAdminSupplyListingDetail(31)
    expect(detailRes).toEqual({ id: 31, status: 'pending_review' })
    expect(fetchSpy.mock.calls[1][0]).toBe(`${BASE}/admin/supply-listings/31`)
    expect(fetchSpy.mock.calls[1][1].method).toBe('GET')

    await moderateAdminSupplyListing(31, 'hide', '  Ảnh chưa rõ nguồn gốc  ')
    expect(fetchSpy.mock.calls[2][0]).toBe(`${BASE}/admin/supply-listings/31/hide`)
    expect(fetchSpy.mock.calls[2][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[2][1].body)).toEqual({ reason: 'Ảnh chưa rõ nguồn gốc' })
  })

  it('calls exact single-/api/v1 URLs for RFQ monitoring, stats, users, catalog, and order monitoring', async () => {
    fetchSpy
      .mockResolvedValueOnce(jsonResponse({ data: [], meta: { total: 0 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 55 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { users: { total: 5 } } }))
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 2 }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 2, status: 'locked' } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 2, status: 'active' } }))
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 1, code: 'XUAN_DAI' }] }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 9, code: 'NEW_AREA' } }, 201))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 9, is_active: false } }))
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 88 }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 88, code: 'ORD-1' } }))

    await fetchAdminRfqs({ status: 'sent', code: 'RFQ-1', dateFrom: '2026-12-01', dateTo: '2026-12-21', page: 1, perPage: 20 })
    expect(fetchSpy.mock.calls[0][0]).toBe(`${BASE}/admin/rfqs?status=sent&code=RFQ-1&date_from=2026-12-01&date_to=2026-12-21&page=1&per_page=20`)
    expect(fetchSpy.mock.calls[0][1].method).toBe('GET')

    const rfqDetail = await fetchAdminRfqDetail(55)
    expect(rfqDetail).toEqual({ id: 55 })
    expect(fetchSpy.mock.calls[1][0]).toBe(`${BASE}/admin/rfqs/55`)

    const stats = await fetchAdminStats()
    expect(stats).toEqual({ users: { total: 5 } })
    expect(fetchSpy.mock.calls[2][0]).toBe(`${BASE}/admin/stats`)

    await fetchAdminUsers({ q: 'an', role: 'FARMER', status: 'active', page: 1, perPage: 20 })
    expect(fetchSpy.mock.calls[3][0]).toBe(`${BASE}/admin/users?q=an&role=FARMER&status=active&page=1&per_page=20`)

    await lockAdminUser(2, '  Vi phạm điều khoản  ')
    expect(fetchSpy.mock.calls[4][0]).toBe(`${BASE}/admin/users/2/lock`)
    expect(fetchSpy.mock.calls[4][1].method).toBe('POST')
    expect(JSON.parse(fetchSpy.mock.calls[4][1].body)).toEqual({ locked_reason: 'Vi phạm điều khoản' })

    await unlockAdminUser(2)
    expect(fetchSpy.mock.calls[5][0]).toBe(`${BASE}/admin/users/2/unlock`)
    expect(fetchSpy.mock.calls[5][1].method).toBe('POST')

    const areas = await fetchAdminCatalog('areas')
    expect(areas).toEqual([{ id: 1, code: 'XUAN_DAI' }])
    expect(fetchSpy.mock.calls[6][0]).toBe(`${BASE}/admin/areas`)

    await createAdminCatalogItem('areas', { code: 'NEW_AREA', name: 'Khu mới', level: 'ward' })
    expect(fetchSpy.mock.calls[7][0]).toBe(`${BASE}/admin/areas`)
    expect(fetchSpy.mock.calls[7][1].method).toBe('POST')

    await updateAdminCatalogItem('areas', 9, { is_active: false })
    expect(fetchSpy.mock.calls[8][0]).toBe(`${BASE}/admin/areas/9`)
    expect(fetchSpy.mock.calls[8][1].method).toBe('PATCH')
    expect(JSON.parse(fetchSpy.mock.calls[8][1].body)).toEqual({ is_active: false })

    await fetchAdminOrders({
      orderStatus: 'in_progress',
      paymentStatus: 'partial',
      settlementStatus: 'pending_confirmation',
      code: 'ORD-1',
      page: 1,
      perPage: 20,
    })
    expect(fetchSpy.mock.calls[9][0]).toBe(
      `${BASE}/admin/orders?order_status=in_progress&payment_status=partial&settlement_status=pending_confirmation&code=ORD-1&page=1&per_page=20`,
    )

    const orderDetail = await fetchAdminOrderDetail(88)
    expect(orderDetail).toEqual({ id: 88, code: 'ORD-1' })
    expect(fetchSpy.mock.calls[10][0]).toBe(`${BASE}/admin/orders/88`)
  })
})
