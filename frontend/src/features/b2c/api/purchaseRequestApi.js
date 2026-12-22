import { httpClient } from '../../../lib/httpClient'

export async function createPurchaseRequest(payload) {
  return httpClient.post('/purchase-requests', payload)
}

export async function fetchPurchaseRequests({ status = '', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (status) {
    params.set('status', status)
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))
  return httpClient.get(`/purchase-requests?${params.toString()}`)
}

export async function cancelPurchaseRequest(id) {
  return httpClient.post(`/purchase-requests/${encodeURIComponent(String(id))}/cancel`, {})
}

export async function markPurchaseRequestViewed(id) {
  return httpClient.post(`/purchase-requests/${encodeURIComponent(String(id))}/view`, {})
}

export async function respondPurchaseRequest(id, responseNote) {
  return httpClient.post(`/purchase-requests/${encodeURIComponent(String(id))}/respond`, {
    response_note: responseNote.trim(),
  })
}

export async function closePurchaseRequest(id, responseNote = null) {
  const trimmed = typeof responseNote === 'string' ? responseNote.trim() : ''
  return httpClient.post(`/purchase-requests/${encodeURIComponent(String(id))}/close`, {
    response_note: trimmed !== '' ? trimmed : null,
  })
}
